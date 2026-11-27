<?php

namespace Netweb\CallLogger\App\Http\Controllers;

use Illuminate\Routing\Controller;
use Netweb\CallLogger\App\Services\ClickToCall;
use RuntimeException;

/** POST from the CRM's "Call" button: rings the user's own phone for that lead. */
class ClickToCallController extends Controller
{
    public function store($leadId)
    {
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        $model = config('call-logger.lead.model');
        $lead = $model::query()->findOrFail($leadId);

        if (!ClickToCall::canCall($user, $lead)) {
            return response()->json(['ok' => false, 'message' => 'You can only call enquiries assigned to you.'], 403);
        }

        try {
            [$request, $message] = ClickToCall::request($user, $lead);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => $message, 'request_id' => $request->id]);
    }
}
