<?php

namespace Netweb\CallLogger\App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Netweb\CallLogger\App\Services\FollowUps;
use Netweb\CallLogger\Contracts\EnquiryManager;
use RuntimeException;

/**
 * The app's Enquiries section: the counsellor's enquiries in tabs and creating
 * one, both through the host's EnquiryManager (config enquiries.manager).
 */
class EnquiryController extends Controller
{
    /** GET /enquiries?tab=&q=&page=: tabs, counts and one page of the counsellor's enquiries. */
    public function index(Request $request)
    {
        $manager = $this->manager();
        $tabs = $manager->tabs();
        $data = $request->validate([
            'tab'  => 'nullable|in:' . implode(',', array_column($tabs, 'key')),
            'q'    => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $search = trim((string) ($data['q'] ?? ''));

        return response()->json(['tabs' => $tabs, 'can_create' => $manager->canCreate($request->user())]
            + $manager->list($request->user(), $data['tab'] ?? $tabs[0]['key'], $search === '' ? null : $search, (int) ($data['page'] ?? 1)));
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

    protected function manager(): EnquiryManager
    {
        $class = config('call-logger.enquiries.manager');
        abort_unless($class && class_exists($class), 404, 'Enquiries are not set up on this CRM.');
        return app($class);
    }
}
