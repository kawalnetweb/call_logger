<?php

namespace Lefroy\CallLogger\App\Http\Controllers\Api;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Models\CallLoggerSetting;
use Lefroy\CallLogger\App\Services\SetupLink;
use Lefroy\CallLogger\App\Services\SyncSettings;

class DeviceController extends Controller
{
    /**
     * Public. The app calls this after scanning a setup QR code to confirm the
     * address is a call tracking CRM before showing the login screen.
     */
    public function info()
    {
        return response()->json([
            'app'         => 'call-tracker',
            'api_version' => 1,
            'name'        => SetupLink::organisationName(),
        ]);
    }

    /**
     * Remote config the app applies on start and after each heartbeat.
     */
    public function config(Request $request)
    {
        $settings = CallLoggerSetting::allSettings();

        return response()->json([
            'min_app_version'      => $settings['min_app_version'],
            'match_window_minutes' => (int) $settings['match_window_minutes'],
            'min_match_score'      => (int) $settings['min_match_score'],
            'max_recording_mb'     => (int) $settings['max_recording_mb'],
            'wifi_only_default'    => (bool) $settings['wifi_only_default'],
            'heartbeat_hours'      => (int) $settings['heartbeat_hours'],
            'recording_folders'    => $settings['recording_folders'],
            // Set in the CRM (Devices → Sync settings); the app cannot change it.
            'sync'                 => SyncSettings::forDevice($request->attributes->get('callDevice')),
        ]);
    }

    /**
     * Phone is alive: record app version, permissions and queue size.
     */
    public function heartbeat(Request $request)
    {
        $data = $request->validate([
            'app_version'   => 'nullable|string|max:20',
            'pending_count' => 'nullable|integer|min:0',
            'permissions'   => 'nullable|array',
            'last_call_at'  => 'nullable|date',
        ]);

        $device = $request->attributes->get('callDevice');
        $device->update(array_filter([
            'app_version'   => $data['app_version'] ?? null,
            'pending_count' => $data['pending_count'] ?? null,
            'permissions'   => $data['permissions'] ?? null,
            'last_call_at'  => isset($data['last_call_at']) ? Carbon::parse($data['last_call_at'])->setTimezone(config('app.timezone')) : null,
            'last_seen_at'  => now(),
        ], fn($v) => $v !== null));

        $minVersion = CallLoggerSetting::allSettings()['min_app_version'] ?? null;

        return response()->json([
            'ok'           => true,
            'force_update' => $minVersion && $device->app_version && version_compare($device->app_version, $minVersion, '<'),
        ]);
    }
}
