<?php

namespace Netweb\CallLogger\App\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Netweb\CallLogger\App\Services\ClickToCall;
use Netweb\CallLogger\App\Services\FollowUpReminders;
use Netweb\CallLogger\App\Services\FollowUps;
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

        return response()->json(FollowUps::list($request->user(), $data['filter'] ?? 'today', (int) ($data['page'] ?? 1)));
    }

    /** GET /leads?q=…: the counsellor's leads (every lead for admins) matching id, name or phone. */
    public function leads(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:1|max:100']);

        return response()->json(['leads' => FollowUps::searchLeads($request->user(), trim($data['q']))]);
    }

    /** GET /leads/{id}: one enquiry the counsellor may call (any for admins), with its follow-ups and calls. */
    public function show(Request $request, $id)
    {
        $lead = config('call-logger.lead.model')::query()->find($id);
        if (!$lead || !ClickToCall::canCall($request->user(), $lead)) {
            return response()->json(['message' => 'Enquiry not found, or not assigned to you.'], 404);
        }
        return response()->json(FollowUps::detail($request->user(), $lead));
    }

    /**
     * POST /follow-ups {lead_id, due_at, note, completes_id?}: a new follow-up for a lead
     * the counsellor may call; completes_id marks their pending follow-up it answers as done.
     */
    public function store(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $data = $request->validate([
            'lead_id'      => 'required|integer',
            'due_at'       => 'required|date',
            'note'         => 'required|string|max:1000',
            'completes_id' => 'nullable|integer',
        ]);
        $user = $request->user();
        $config = config('call-logger.follow_ups');

        $lead = config('call-logger.lead.model')::query()->find($data['lead_id']);
        if (!$lead || !ClickToCall::canCall($user, $lead)) {
            return response()->json(['message' => 'You can only add follow-ups to your own enquiries.'], 403);
        }

        $completes = null;
        if (!empty($data['completes_id'])) {
            $completes = FollowUps::pending(FollowUps::forUser($user))->find($data['completes_id']);
            if (!$completes || (int) $completes->getAttribute($config['lead_column']) !== (int) $lead->getKey()) {
                return response()->json(['message' => 'That follow-up is already completed or not yours.'], 409);
            }
        }

        $due = Carbon::parse($data['due_at'])->setTimezone(config('app.timezone'));
        try {
            $followUp = FollowUps::writer()->create($user, $lead, $due, trim($data['note']), $completes);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['follow_up' => FollowUps::toArray($followUp->refresh(), $lead)], 201);
    }
}
