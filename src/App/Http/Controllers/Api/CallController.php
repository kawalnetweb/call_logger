<?php

namespace Lefroy\CallLogger\App\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Models\CallLog;
use Lefroy\CallLogger\App\Services\ClickToCall;
use Lefroy\CallLogger\App\Services\EnquiryMatcher;
use Lefroy\CallLogger\App\Services\PhoneNormalizer;
use Lefroy\CallLogger\App\Services\RecordingStorage;
use Lefroy\CallLogger\App\Services\ClientScope;
use Lefroy\CallLogger\App\Services\SyncSettings;

class CallController extends Controller
{
    /**
     * Receive call details, one or a batch of up to 50.
     * Resending a call the server already has is safe: it is reported as a
     * duplicate and left unchanged. With the phone set to "Enquiry calls only"
     * (Devices → Sync settings), a call matching no enquiry is not kept: it is
     * answered as skipped, with id 0 and no recording wanted.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'calls'                  => 'required|array|min:1|max:50',
            'calls.*.device_call_id' => 'required|string|max:64',
            // Private / hidden numbers arrive empty; they are kept, just never matched.
            'calls.*.phone'          => 'present|nullable|string|max:32',
            'calls.*.type'           => 'required|in:outgoing,incoming,missed,rejected',
            'calls.*.started_at'     => 'required|date',
            'calls.*.duration'       => 'required|integer|min:0|max:86400',
            'calls.*.sim_slot'       => 'nullable|integer|min:0|max:9',
            'calls.*.has_recording'  => 'nullable|boolean',
        ]);

        $device = $request->attributes->get('callDevice');
        $user = $request->user();
        $leadName = config('call-logger.lead.name_column');
        $results = [];
        $matches = []; // last10 → lead, so a batch calling one number many times looks it up once
        $enquiryOnly = SyncSettings::enquiryCallsOnly($device);

        foreach ($data['calls'] as $item) {
            $call = CallLog::firstOrNew([
                'call_device_id' => $device->id,
                'device_call_id' => $item['device_call_id'],
            ]);
            $duplicate = $call->exists;

            if (!$duplicate) {
                $phone = PhoneNormalizer::normalize($item['phone'] ?? '');
                $enquiry = array_key_exists($phone['last10'], $matches)
                    ? $matches[$phone['last10']]
                    : $matches[$phone['last10']] = EnquiryMatcher::match($phone['last10'], ClientScope::id($user), $user->id);
                $wantsRecording = $item['duration'] > 0 && ($item['has_recording'] ?? false);

                $call->fill([
                    'employee_id'      => $user->id,
                    'client_id'        => ClientScope::id($user),
                    'branch_id'        => $user->branch_id,
                    'phone_raw'        => $item['phone'] ?? '',
                    'phone'            => $phone['phone'],
                    'phone_last10'     => $phone['last10'],
                    'type'             => $item['type'],
                    'started_at'       => Carbon::parse($item['started_at'])->setTimezone(config('app.timezone')),
                    'duration'         => $item['duration'],
                    'sim_slot'         => $item['sim_slot'] ?? null,
                    'enquiry_id'       => $enquiry?->id,
                    'match_type'       => $enquiry ? 'auto' : null,
                    'recording_status' => $wantsRecording ? 'pending' : 'not_applicable',
                ]);

                try {
                    $call->save();
                    // Dialled from the CRM's Call button: that lead wins over number matching.
                    if ($leadId = ClickToCall::link($call)) {
                        $call->update(['enquiry_id' => $leadId, 'match_type' => 'click_to_call']);
                    }
                } catch (UniqueConstraintViolationException) {
                    // The same call arrived in a parallel request and won the insert.
                    $call = CallLog::where('call_device_id', $device->id)
                        ->where('device_call_id', $item['device_call_id'])
                        ->firstOrFail();
                    $duplicate = true;
                }

                if ($enquiryOnly && !$duplicate && !$call->enquiry_id) {
                    $call->delete();
                    // id 0: older apps treat it as sent with nothing more to do.
                    $results[] = [
                        'device_call_id'     => $item['device_call_id'],
                        'id'                 => 0,
                        'duplicate'          => false,
                        'skipped'            => true,
                        'enquiry'            => null,
                        'recording_required' => false,
                    ];
                    continue;
                }
            }

            $enquiry = $call->enquiry;
            $results[] = [
                'device_call_id'     => $item['device_call_id'],
                'id'                 => $call->id,
                'duplicate'          => $duplicate,
                'enquiry'            => $enquiry ? ['id' => $enquiry->id, 'name' => $enquiry->{$leadName}] : null,
                'recording_required' => $call->recording_status === 'pending',
            ];
        }

        $latest = collect($data['calls'])->max(fn($c) => Carbon::parse($c['started_at']));
        if (!$device->last_call_at || $latest->gt($device->last_call_at)) {
            $device->update(['last_call_at' => $latest->setTimezone(config('app.timezone'))]);
        }

        return response()->json(['results' => $results]);
    }

    /**
     * Upload the recording of a call already sent with store().
     */
    public function uploadRecording(Request $request, $id)
    {
        $extensions = implode(',', config('call-logger.recording_extensions'));
        $request->validate([
            'recording'          => "required|file|max:" . config('call-logger.recording_max_kb') . "|extensions:{$extensions}",
            'file_name'          => 'nullable|string|max:255',
            'match_score'        => 'nullable|integer|min:0|max:100',
            'recording_duration' => 'nullable|integer|min:0|max:86400',
        ]);

        $call = $this->deviceCall($request, $id);
        if ($call->recording_status === 'uploaded') {
            return response()->json(['message' => 'Recording already uploaded', 'id' => $call->id], 409);
        }

        $path = RecordingStorage::store($call, $request->file('recording'));

        // Conditional update: if a parallel upload of the same call finished first,
        // keep its file and drop this one instead of orphaning either.
        $claimed = CallLog::whereKey($call->id)
            ->where('recording_status', '!=', 'uploaded')
            ->update([
                'recording_status'      => 'uploaded',
                'recording_path'        => $path,
                'recording_name'        => $request->file_name ?: $request->file('recording')->getClientOriginalName(),
                'recording_size'        => $request->file('recording')->getSize(),
                'recording_duration'    => $request->recording_duration,
                'recording_match_score' => $request->match_score,
                'updated_at'            => now(),
            ]);
        if (!$claimed) {
            RecordingStorage::disk()->delete($path);
            return response()->json(['message' => 'Recording already uploaded', 'id' => $call->id], 409);
        }

        return response()->json(['id' => $call->id, 'recording_status' => 'uploaded']);
    }

    /**
     * The app reports that no recording could be found for a call.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'recording_status' => 'required|in:not_found',
        ]);

        $call = $this->deviceCall($request, $id);
        if ($call->recording_status !== 'uploaded') {
            $call->update(['recording_status' => $request->recording_status]);
        }

        return response()->json(['id' => $call->id, 'recording_status' => $call->recording_status]);
    }

    /**
     * A call sent from the requesting phone by the logged-in user; anything else is 404.
     * A phone handed to a colleague keeps its device row, so the device alone is not enough.
     */
    protected function deviceCall(Request $request, $id): CallLog
    {
        return CallLog::where('call_device_id', $request->attributes->get('callDevice')->id)
            ->where('employee_id', $request->user()->getKey())
            ->where('client_id', ClientScope::id($request->user()))
            ->findOrFail($id);
    }
}
