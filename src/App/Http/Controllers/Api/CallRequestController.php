<?php

namespace Netweb\CallLogger\App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Netweb\CallLogger\App\Models\CallRequest;
use Netweb\CallLogger\App\Services\ClientScope;

/**
 * Click-to-call, app side: the phone registers where pushes go, lists requests
 * it may have missed, and reports when the counsellor starts the call.
 */
class CallRequestController extends Controller
{
    /** POST /push-token: the app's Firebase token, sent after login and when it changes. */
    public function pushToken(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|max:512']);
        $request->attributes->get('callDevice')->update(['push_token' => $data['token']]);

        return response()->json(['ok' => true]);
    }

    /** GET /call-requests: requests not yet dialled (offered when the app opens, in case a push was missed). */
    public function index(Request $request)
    {
        $leadName = config('call-logger.lead.name_column');
        $requests = CallRequest::where('employee_id', $request->user()->getKey())
            ->where('client_id', ClientScope::id($request->user()))
            ->open()
            ->whereIn('status', ['pending', 'sent'])
            ->with('enquiry')
            ->latest('id')
            ->limit(5)
            ->get();

        return response()->json(['requests' => $requests->map(fn($r) => [
            'id'         => $r->id,
            'phone'      => $r->phone,
            'name'       => ucwords((string) $r->enquiry?->{$leadName}),
            'created_at' => $r->created_at->toIso8601String(),
        ])]);
    }

    /** POST /call-requests/{id}/dialed: the counsellor tapped it and the call is starting. */
    public function dialed(Request $request, $id)
    {
        $callRequest = CallRequest::where('employee_id', $request->user()->getKey())
            ->where('client_id', ClientScope::id($request->user()))
            ->findOrFail($id);
        if (in_array($callRequest->status, ['pending', 'sent'])) {
            $callRequest->update(['status' => 'dialed']);
        }

        return response()->json(['id' => $callRequest->id, 'status' => $callRequest->status]);
    }
}
