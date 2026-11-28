<?php

namespace Lefroy\CallLogger\App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Services\FollowUps;
use Illuminate\Database\Eloquent\Model;
use Lefroy\CallLogger\App\Services\ClickToCall;
use Lefroy\CallLogger\Contracts\EnquiryAssigner;
use Lefroy\CallLogger\Contracts\EnquiryManager;
use Lefroy\CallLogger\Contracts\EnquiryRegistrar;
use RuntimeException;

/**
 * The app's Enquiries section: the counsellor's enquiries in tabs and creating
 * one, both through the host's EnquiryManager (config enquiries.manager).
 */
class EnquiryController extends Controller
{
    /**
     * GET /enquiries?scope=today|all&tab=&q=&page=: tabs, counts and one page of the
     * user's enquiries; today's by default, every date for users who may (canViewAll).
     */
    public function index(Request $request)
    {
        $manager = $this->manager();
        $user = $request->user();
        $scope = $request->query('scope') === 'all' ? 'all' : 'today';
        $canViewAll = $manager->canViewAll($user);
        abort_if($scope === 'all' && !$canViewAll, 403, 'You can see today\'s enquiries only.');
        $tabs = $manager->tabs($user, $scope);
        $data = $request->validate([
            'tab'  => 'nullable|string|max:50',
            'q'    => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $search = trim((string) ($data['q'] ?? ''));
        // A tab this user / scope does not have (e.g. renamed since the app last loaded): the first.
        $tab = in_array($data['tab'] ?? null, array_column($tabs, 'key'), true) ? $data['tab'] : $tabs[0]['key'];

        return response()->json([
            'scope'        => $scope,
            'tabs'         => $tabs,
            'can_create'   => $manager->canCreate($user),
            'can_view_all' => $canViewAll,
        ] + $manager->list($user, $tab, $search === '' ? null : $search, (int) ($data['page'] ?? 1), $scope));
    }

    /** GET /enquiries/form: the create form's fields and options. */
    public function form(Request $request)
    {
        $manager = $this->manager();
        abort_unless($manager->canCreate($request->user()), 403, 'You do not have permission to create enquiries.');
        return response()->json(['fields' => $manager->createForm($request->user())]);
    }

    /**
     * GET /enquiries/lookup?phone=: the enquiry already in the CRM with this number, if any.
     * Only for users who may create enquiries: it reveals whose number it is.
     */
    public function lookup(Request $request)
    {
        $manager = $this->manager();
        abort_unless($manager->canCreate($request->user()), 403, 'You do not have permission to create enquiries.');
        $data = $request->validate(['phone' => 'required|string|max:20']);
        return response()->json(['existing' => $manager->lookup($request->user(), $data['phone'])]);
    }

    /** POST /enquiries: create (or revisit) with the CRM's rules; the lead to open. */
    public function store(Request $request)
    {
        $manager = $this->manager();
        abort_unless($manager->canCreate($request->user()), 403, 'You do not have permission to create enquiries.');
        try {
            $lead = $manager->create($request->user(), $request->except(['_token']));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['lead' => FollowUps::leadArray($lead)], 201);
    }

    /** GET /leads/{id}/assignment: who the enquiry can be (re)assigned to by this user. */
    public function assignment(Request $request, $id)
    {
        $assigner = static::assigner();
        $lead = config('call-logger.lead.model')::query()->find($id);
        abort_unless($assigner && $lead && static::canOpen($request->user(), $lead), 404, 'Enquiry not found.');
        return response()->json(['assignment' => $assigner->assignment($request->user(), $lead)]);
    }

    /** POST /leads/{id}/assignment {user_id}: assigns it with the CRM's own code. */
    public function assign(Request $request, $id)
    {
        $assigner = static::assigner();
        $lead = config('call-logger.lead.model')::query()->find($id);
        abort_unless($assigner && $lead && static::canOpen($request->user(), $lead), 404, 'Enquiry not found.');
        $data = $request->validate(['user_id' => 'required|integer'], ['user_id.required' => 'Choose a counsellor.']);
        try {
            $assigner->assign($request->user(), $lead, (int) $data['user_id']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['assignment' => $assigner->assignment($request->user(), $lead->fresh())]);
    }

    /** GET /leads/{id}/register: the CRM's register form (may mark the visit as being attended). */
    public function registerForm(Request $request, $id)
    {
        [$registrar, $lead] = $this->registrable($request, $id);
        try {
            return response()->json(['fields' => array_values($registrar->registerForm($request->user(), $lead))]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** POST /leads/{id}/register {form fields}: registers it with the CRM's rules and code. */
    public function register(Request $request, $id)
    {
        [$registrar, $lead] = $this->registrable($request, $id);
        try {
            $registrar->register($request->user(), $lead, $request->except(['_token']));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['lead' => FollowUps::leadArray($lead->fresh())]);
    }

    /** The host's EnquiryRegistrar (config enquiries.registrar), or null. */
    public static function registrar(): ?EnquiryRegistrar
    {
        $class = config('call-logger.enquiries.registrar');
        $registrar = $class && class_exists($class) ? app($class) : null;
        return $registrar instanceof EnquiryRegistrar ? $registrar : null;
    }

    /** [registrar, lead] when the user may open and register the lead; 404 / 403 otherwise. */
    protected function registrable(Request $request, $id): array
    {
        $registrar = static::registrar();
        $lead = config('call-logger.lead.model')::query()->find($id);
        abort_unless($registrar && $lead && static::canOpen($request->user(), $lead), 404, 'Enquiry not found.');
        abort_unless($registrar->registration($request->user(), $lead), 403, 'This enquiry can not be registered by you now.');
        return [$registrar, $lead];
    }

    /** The host's EnquiryAssigner (the enquiries manager, when it assigns), or null. */
    public static function assigner(): ?EnquiryAssigner
    {
        $class = config('call-logger.enquiries.manager');
        $manager = $class && class_exists($class) ? app($class) : null;
        return $manager instanceof EnquiryAssigner ? $manager : null;
    }

    /** Assigned to $user (or all for admins), or one $user may (re)assign. */
    public static function canOpen($user, Model $lead): bool
    {
        if (ClickToCall::canCall($user, $lead)) {
            return true;
        }
        $assigner = static::assigner();
        return $assigner !== null && $assigner->assignment($user, $lead) !== null;
    }

    protected function manager(): EnquiryManager
    {
        $class = config('call-logger.enquiries.manager');
        abort_unless($class && class_exists($class), 404, 'Enquiries are not set up on this CRM.');
        return app($class);
    }
}
