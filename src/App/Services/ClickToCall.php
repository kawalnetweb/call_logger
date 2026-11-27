<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Netweb\CallLogger\App\Models\CallDevice;
use Netweb\CallLogger\App\Models\CallLog;
use Netweb\CallLogger\App\Models\CallRequest;
use RuntimeException;

/**
 * "Call" button in the CRM: rings the user's own phone through the app, and links
 * the call that follows to the lead it was started from.
 */
class ClickToCall
{
    /**
     * Counsellors may call leads assigned to them; admins may call any lead of
     * their client. The call is always placed from the clicking user's own phone.
     */
    public static function canCall($user, Model $lead): bool
    {
        $config = config('call-logger.lead');
        if (!$user || !ClientAccess::allowed($user)
            || ClientScope::leadId($lead) !== (int) ClientScope::id($user)) {
            return false;
        }
        if (CallVisibility::seesAll($user)) {
            return true;
        }
        $assigned = array_filter([$config['assigned_column'], $config['secondary_assigned_column'] ?? null]);
        foreach ($assigned as $column) {
            if ((int) $lead->getAttribute($column) === (int) $user->getKey()) {
                return true;
            }
        }
        return false;
    }

    /** The user's phone to ring: active, able to receive pushes, most recently seen. */
    public static function phoneFor($user): ?CallDevice
    {
        return CallDevice::where('employee_id', $user->getKey())
            ->where('client_id', ClientScope::id($user))
            ->where('is_active', true)
            ->whereNotNull('token_id')
            ->whereNotNull('push_token')
            ->orderByDesc('last_seen_at')
            ->first();
    }

    /**
     * Creates the request and pushes it to the user's phone.
     * Returns [CallRequest, message for the user]; throws when it cannot be sent.
     */
    public static function request($user, Model $lead): array
    {
        $config = config('call-logger.lead');
        $phone = PhoneNormalizer::normalize((string) $lead->getAttribute($config['phone_column']));
        if (strlen($phone['last10']) < 10) {
            throw new RuntimeException('This enquiry has no valid phone number.');
        }
        $device = static::phoneFor($user);
        if (!$device) {
            throw new RuntimeException('No phone is connected for you. Install the Call Tracker app and log in on your phone first.');
        }
        if (!PushSender::configured()) {
            throw new RuntimeException('Click-to-call is not set up on this CRM yet (push messages).');
        }

        // One outstanding request per user: a new click replaces an unanswered one.
        CallRequest::where('employee_id', $user->getKey())->open()->update(['status' => 'expired']);

        $request = CallRequest::create([
            'client_id'      => ClientScope::id($user),
            'employee_id'    => $user->getKey(),
            'enquiry_id'     => $lead->getKey(),
            'call_device_id' => $device->id,
            'phone'          => '+' . $phone['phone'],
            'phone_last10'   => $phone['last10'],
            'status'         => 'pending',
            'expires_at'     => now()->addMinutes(config('call-logger.click_to_call.expires_minutes', 10)),
        ]);

        $name = ucwords((string) $lead->getAttribute($config['name_column']));
        try {
            // Data only: the app posts the notification itself, with a Call button.
            PushSender::send($device->push_token, "Call {$name}", CallFormat::phone($phone['phone']), [
                'type'            => 'call_request',
                'request_id'      => $request->id,
                'phone'           => $request->phone,
                'name'            => $name,
                'expires_minutes' => config('call-logger.click_to_call.expires_minutes', 10),
            ], ['data_only' => true]);
        } catch (RuntimeException $e) {
            $request->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 250)]);
            if (str_contains($e->getMessage(), 'UNREGISTERED')) {
                // App reinstalled or uninstalled: forget the dead token.
                $device->update(['push_token' => null]);
                throw new RuntimeException('Your phone could not be reached. Open the Call Tracker app on it once, then try again.');
            }
            Log::warning('call-logger: click-to-call push failed', ['request' => $request->id, 'error' => $e->getMessage()]);
            throw new RuntimeException('Could not reach your phone. Try again in a moment.');
        }

        $request->update(['status' => 'sent']);
        $model = trim(ucfirst((string) $device->brand) . ' ' . $device->model);
        return [$request, "Calling on your phone ({$model}). Tap Call on the notification to start the call."];
    }

    /**
     * Links a newly received call to the click-to-call request it came from:
     * same user and number, made after the click and before the request expired.
     * Returns the lead id, or null when the call did not come from a request.
     */
    public static function link(CallLog $call): ?int
    {
        $request = CallRequest::where('employee_id', $call->employee_id)
            ->where('phone_last10', $call->phone_last10)
            ->whereIn('status', ['pending', 'sent', 'dialed'])
            ->where('created_at', '<=', $call->started_at->copy()->addMinute())
            ->where('expires_at', '>=', $call->started_at)
            ->latest('id')
            ->first();
        if (!$request) {
            return null;
        }
        $request->update(['status' => 'linked', 'call_log_id' => $call->id]);
        return $request->enquiry_id;
    }
}
