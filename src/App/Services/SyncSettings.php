<?php

namespace Lefroy\CallLogger\App\Services;

use Lefroy\CallLogger\App\Models\CallDevice;

/**
 * What each phone sends to the CRM (send recordings, which SIMs sync). Set in the
 * CRM on the Devices page, never in the app, so a counsellor cannot switch
 * recording off; the app reads it from GET /config.
 */
class SyncSettings
{
    /** Per SIM: call history and recordings, call history only, nothing. */
    public const MODES = ['all' => 'Calls and recordings', 'historyOnly' => 'Calls only', 'off' => 'Not synced'];

    /** Which calls the CRM keeps: every call, or only those with a number that is an enquiry. */
    public const CALLS = ['all' => 'All calls', 'enquiry' => 'Enquiry calls only'];

    /** Who may change them in the CRM: admins, and the users config sync_settings allows. */
    public static function canChange($user): bool
    {
        if (!$user) {
            return false;
        }
        if (CallVisibility::seesAll($user)) {
            return true;
        }
        $config = config('call-logger.sync_settings', []);
        if (!empty($config['allowed'])) {
            return (bool) call_user_func($config['allowed'], $user);
        }
        return !empty($config['permission']) && $user->can($config['permission']);
    }

    /**
     * ['upload_recordings' => bool, 'calls' => all|enquiry, 'sims' => [sim id => mode]];
     * SIMs not listed sync everything.
     */
    public static function forDevice(CallDevice $device): array
    {
        $saved = $device->sync_settings ?? [];
        return [
            'upload_recordings' => (bool) ($saved['upload_recordings'] ?? true),
            'calls'             => isset(self::CALLS[$saved['calls'] ?? null]) ? $saved['calls'] : 'all',
            'sims'              => (object) array_filter(
                (array) ($saved['sims'] ?? []),
                fn($mode) => isset(self::MODES[$mode]) && $mode !== 'all',
            ),
        ];
    }

    /**
     * "Enquiry calls only": calls with a number that is no enquiry are not kept, e.g. on
     * a phone shared by two clients' apps on one SIM, each CRM keeps only its own enquiries.
     */
    public static function enquiryCallsOnly(CallDevice $device): bool
    {
        return static::forDevice($device)['calls'] === 'enquiry';
    }

    /** SIMs the phone reported in its last heartbeat (id, slot, name). */
    public static function reportedSims(CallDevice $device): array
    {
        return array_values(array_filter((array) ($device->permissions['sims'] ?? []), fn($s) => !empty($s['id'])));
    }
}
