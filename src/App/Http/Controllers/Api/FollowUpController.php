<?php

namespace Netweb\CallLogger\App\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Netweb\CallLogger\App\Services\Assignments;
use Netweb\CallLogger\App\Services\ClickToCall;
use Netweb\CallLogger\App\Services\FollowUpReminders;
use Illuminate\Database\Eloquent\Model;
use Netweb\CallLogger\App\Services\FollowUpInput;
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

    /** GET /leads/assigned-today: enquiries assigned to the counsellor today (config assignments). */
    public function assignedToday(Request $request)
    {
        abort_unless(Assignments::enabled(), 404, 'Assignments are not set up on this CRM.');
        return response()->json(Assignments::today($request->user()));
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
     * GET /follow-ups/options?lead_id=…: what the follow-up form offers on this CRM
     * (follow_ups.form) and whether this lead can still be closed.
     */
    public function options(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $lead = $this->ownLead($request, (int) $request->query('lead_id'));
        if (!$lead) {
            return response()->json(['message' => 'You can only add follow-ups to your own enquiries.'], 403);
        }
        $form = static::form();
        return response()->json($form + ['close_enquiry' => $form['close_enquiry'] && FollowUps::writer()->canClose($lead)]);
    }

    /**
     * POST /follow-ups {lead_id, note, call_attended?, close_enquiry?, due_at?, completes_id?}.
     * Same rules as the CRM's own form: closing the enquiry needs no call answer
     * or next date; otherwise the call answer and the next follow-up are required.
     * completes_id marks the counsellor's pending follow-up it answers as done.
     */
    public function store(Request $request)
    {
        abort_unless(FollowUpReminders::enabled(), 404, 'Follow-ups are not set up on this CRM.');
        $form = static::form();
        $data = $request->validate([
            'lead_id'       => 'required|integer',
            'close_enquiry' => 'nullable|boolean',
            'call_attended' => ($form['call_attended'] ? 'required_unless:close_enquiry,1,true' : 'nullable') . '|nullable|boolean',
            'due_at'        => 'required_unless:close_enquiry,1,true|nullable|date',
            'note'          => "required|string|min:{$form['note_min']}|max:{$form['note_max']}",
            'completes_id'  => 'nullable|integer',
        ], [
            'due_at.required_unless'        => 'Choose the next follow-up date and time, or close the enquiry.',
            'call_attended.required_unless' => 'Choose whether the call was attended.',
        ]);
        $user = $request->user();
        $config = config('call-logger.follow_ups');
        $close = (bool) ($data['close_enquiry'] ?? false);
        if ($close && !$form['close_enquiry']) {
            return response()->json(['message' => 'Closing enquiries from the app is not set up on this CRM.'], 422);
        }

        $lead = $this->ownLead($request, (int) $data['lead_id']);
        if (!$lead) {
            return response()->json(['message' => 'You can only add follow-ups to your own enquiries.'], 403);
        }

        $completes = null;
        if (!empty($data['completes_id'])) {
            $completes = FollowUps::pending(FollowUps::forUser($user))->find($data['completes_id']);
            if (!$completes || (int) $completes->getAttribute($config['lead_column']) !== (int) $lead->getKey()) {
                return response()->json(['message' => 'That follow-up is already completed or not yours.'], 409);
            }
        }

        $input = new FollowUpInput(
            note: trim($data['note']),
            due: $close || empty($data['due_at']) ? null : Carbon::parse($data['due_at'])->setTimezone(config('app.timezone')),
            callAttended: $close || !isset($data['call_attended']) ? null : (bool) $data['call_attended'],
            closeEnquiry: $close,
        );
        try {
            $followUp = FollowUps::writer()->create($user, $lead, $input, $completes);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['follow_up' => FollowUps::toArray($followUp->refresh(), $lead)], 201);
    }

    /** config follow_ups.form with defaults. */
    protected static function form(): array
    {
        return (config('call-logger.follow_ups.form') ?? []) + [
            'quick_notes'       => [],
            'note_min'          => 1,
            'note_max'          => 1000,
            'call_attended'     => false,
            'not_attended_note' => null,
            'close_enquiry'     => false,
        ];
    }

    /** A lead the counsellor may call (any lead for admins), else null. */
    protected function ownLead(Request $request, int $id): ?Model
    {
        $lead = config('call-logger.lead.model')::query()->find($id);
        return $lead && ClickToCall::canCall($request->user(), $lead) ? $lead : null;
    }
}
