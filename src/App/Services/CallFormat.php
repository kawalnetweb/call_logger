<?php

namespace Lefroy\CallLogger\App\Services;

/**
 * Display helpers shared by the call logs page and the lead's call history tab.
 */
class CallFormat
{
    /** 252 → "4m 12s". */
    public static function duration($seconds): string
    {
        $s = (int) $seconds;
        if ($s < 60) {
            return $s . 's';
        }
        $m = intdiv($s, 60);
        return $m < 60
            ? $m . 'm ' . str_pad($s % 60, 2, '0', STR_PAD_LEFT) . 's'
            : intdiv($m, 60) . 'h ' . str_pad($m % 60, 2, '0', STR_PAD_LEFT) . 'm';
    }

    /**
     * Normalised number (919876543210) → "+91 98765 43210", so the same number
     * always reads the same whatever the dialer wrote. Short codes stay as dialled.
     */
    public static function phone(?string $normalised, ?string $raw = null): string
    {
        $digits = preg_replace('/\D/', '', (string) $normalised);
        if ($digits === '') {
            return trim((string) $raw) !== '' ? trim($raw) : 'Private number';
        }
        if (strlen($digits) > 10) {
            $local = substr($digits, -10);
            return '+' . substr($digits, 0, -10) . ' ' . substr($local, 0, 5) . ' ' . substr($local, 5);
        }
        return strlen($digits) === 10 ? substr($digits, 0, 5) . ' ' . substr($digits, 5) : $digits;
    }

    /**
     * [label, Bootstrap colour] for a recording status other than "uploaded".
     * Pass the call (with its device loaded) to tell "the phone cannot record"
     * apart from "a recording was expected but not found".
     */
    public static function recordingBadge(string $status, $call = null): array
    {
        if ($status === 'not_found' && $call && static::phoneCannotRecord($call->device)) {
            return ["Phone can't record", 'secondary'];
        }
        return [
            'pending'        => ['Waiting', 'warning'],
            'not_found'      => ['No recording', 'secondary'],
            'not_applicable' => ['—', 'light'],
        ][$status] ?? [$status, 'light'];
    }

    /**
     * From the phone's last heartbeat: its dialer keeps recordings private and the
     * app has no recorder of its own on it (Play build, or recorder not set up).
     */
    public static function phoneCannotRecord($device): bool
    {
        $p = $device?->permissions ?? [];
        return ($p['recording_supported'] ?? true) === false && ($p['recording_mode'] ?? null) !== 'app';
    }

    /** How a phone records, for the Devices screen: [label, colour, help text]. */
    public static function recordingCapability($device): array
    {
        $p = $device?->permissions ?? [];
        if (!array_key_exists('recording_supported', $p)) {
            return ['Unknown', 'secondary', 'Waiting for the first report from this phone.'];
        }
        return match (true) {
            ($p['recording_mode'] ?? null) === 'app' => ['Recorded by app', 'info', 'The dialer cannot record; the app records calls itself.'],
            $p['recording_supported'] === true       => ['Records calls', 'success', 'The dialer saves recordings; check auto-record is on.'],
            default                                  => ["Can't record", 'warning', 'Dialer keeps recordings private (e.g. Google Phone). Calls are tracked without recordings.'],
        };
    }

    /** [Font Awesome icon, CSS modifier] per call type. */
    public static function typeIcon(string $type): array
    {
        return [
            // Plain arrows, tilted in CSS (.clc-type-out / -in) to read as call direction.
            'outgoing' => ['fa-arrow-up', 'out'],
            'incoming' => ['fa-arrow-down', 'in'],
            'missed'   => ['fa-phone-slash', 'missed'],
            'rejected' => ['fa-ban', 'missed'],
        ][$type] ?? ['fa-phone', 'out'];
    }
}
