<?php

namespace Lefroy\CallLogger\App\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Services\Assignments;
use Lefroy\CallLogger\App\Services\ClickToCall;
use Lefroy\CallLogger\App\Services\FollowUpReminders;
use Illuminate\Database\Eloquent\Model;
use Lefroy\CallLogger\App\Services\FormSchema;
use Lefroy\CallLogger\App\Services\FollowUps;
use RuntimeException;

/**
 * The app's Follow-ups screen: the counsellor's follow-ups (today / pending /
 * completed), lead search, and adding one (optionally completing the pending
 * follow-up it answers). 404 when the host has no follow-ups mapped.
 */
class FollowUpController extends Controller
{
    /** GET /follow-ups?filter=today|pending|completed&page=1 */
    public function index(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $data = $request->validate([
            'filter' => 'nullable|in:' . implode(',', FollowUps::FILTERS),
            'page'   => 'nullable|integer|min:1',
        ]);

        return response()->json(FollowUps::list($request->user(), $data['filter'] ?? 'today', (int) ($data['page'] ?? 1))
            + ['can_view_all_enquiries' => $this->canViewAllEnquiries($request)]);
    }

    /** GET /leads?q=…: the counsellor's leads (every lead for admins) matching id, name or phone. */
    public function leads(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:1|max:100']);

        return response()->json(['leads' => FollowUps::searchLeads($request->user(), trim($data['q']))]);
    }

    /** GET /leads/assigned-today: enquiries assigned to the counsellor today (config assignments). */
    public function assignedToday(Request $request)
    {
        abort_unless(Assignments::enabled(), 404, 'Assignments are not set up on this CRM.');
        return response()->json(Assignments::today($request->user()));
    }

    /** GET /leads/{id}: one enquiry the counsellor may call (any for admins), with its follow-ups and calls. */
    /** Whether the user may open every date's enquiries (the app's "View all enquiries" link). */
    protected function canViewAllEnquiries(Request $request): bool
    {
        $class = config('call-logger.enquiries.manager');
        return $class && class_exists($class) && app($class)->canViewAll($request->user());
    }

    public function show(Request $request, $id)
    {
        $lead = config('call-logger.lead.model')::query()->find($id);
        if (!$lead || !EnquiryController::canOpen($request->user(), $lead)) {
            return response()->json(['message' => 'Enquiry not found, or not assigned to you.'], 404);
        }
        // Assign / Reassign button, when the CRM allows it for this user.
        $assignment = EnquiryController::assigner()?->assignment($request->user(), $lead);
        return response()->json(FollowUps::detail($request->user(), $lead) + [
            'assignment'   => $assignment,
            // Register button, when the CRM allows it for this user.
            'registration' => EnquiryController::registrar()?->registration($request->user(), $lead),
        ]);
    }

    /**
     * GET /follow-ups/options?lead_id=&completes_id=: the CRM's follow-up form for
     * this lead, as fields (FormSchema) the app draws.
     */
    public function options(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $lead = $this->ownLead($request, (int) $request->query('lead_id'));
        if (!$lead) {
            return response()->json(['message' => 'You can only add follow-ups to your own enquiries.'], 403);
        }
        $completes = $this->completes($request, $lead, $request->query('completes_id'));
        if ($completes === null && ($blocked = $this->singlePending($request, $lead, $completes))) {
            return $blocked;
        }
        return response()->json([
            'fields'    => array_values(FollowUps::writer()->form($lead, $completes ?: null)),
            // The pending follow-up this one completes (single_pending), for the app to show.
            'completes' => $completes ? FollowUps::toArray($completes, null) : null,
        ]);
    }

    /**
     * POST /follow-ups {lead_id, completes_id?, ...form fields}: validated against the
     * CRM's form (FormSchema) and saved by its writer. completes_id marks the
     * counsellor's pending follow-up it answers as done.
     */
    public function store(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $request->validate(['lead_id' => 'required|integer', 'completes_id' => 'nullable|integer']);
        $lead = $this->ownLead($request, (int) $request->input('lead_id'));
        if (!$lead) {
            return response()->json(['message' => 'You can only add follow-ups to your own enquiries.'], 403);
        }
        $completes = $this->completes($request, $lead, $request->input('completes_id'));
        if ($completes === false) {
            return response()->json(['message' => 'That follow-up is already completed or not yours.'], 409);
        }
        if ($completes === null && ($blocked = $this->singlePending($request, $lead, $completes))) {
            return $blocked;
        }

        $writer = FollowUps::writer();
        $values = FormSchema::validate($writer->form($lead, $completes), $request->except(['lead_id', 'completes_id']));
        try {
            $followUp = $writer->create($request->user(), $lead, $values, $completes);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['follow_up' => FollowUps::toArray($followUp->refresh(), $lead)], 201);
    }

    /**
     * single_pending: with a follow-up pending on the lead, a new one completes it
     * ($completes is set to it) when it is the user's; otherwise the 409 to return.
     */
    protected function singlePending(Request $request, Model $lead, &$completes)
    {
        $action = FollowUps::nextAction($request->user(), $lead);
        if ($action['type'] === 'blocked') {
            return response()->json(['message' => $action['message']], 409);
        }
        if ($action['type'] === 'complete') {
            $completes = FollowUps::pendingOf($lead);
        }
        return null;
    }

    /** The user's pending follow-up of this lead with that id; null when none asked, false when not theirs / done. */
    protected function completes(Request $request, Model $lead, $id): Model|false|null
    {
        if (empty($id)) {
            return null;
        }
        $followUp = FollowUps::pending(FollowUps::forUser($request->user()))->find((int) $id);
        $leadColumn = config('call-logger.follow_ups.lead_column');
        return $followUp && (int) $followUp->getAttribute($leadColumn) === (int) $lead->getKey() ? $followUp : false;
    }

    /** A lead the counsellor may call (any lead for admins), else null. */
    protected function ownLead(Request $request, int $id): ?Model
    {
        $lead = config('call-logger.lead.model')::query()->find($id);
        return $lead && ClickToCall::canCall($request->user(), $lead) ? $lead : null;
    }
}
