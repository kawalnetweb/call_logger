<?php

namespace Lefroy\CallLogger\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Lefroy\CallLogger\App\Models\CallDevice;
use Lefroy\CallLogger\App\Services\CallVisibility;
use Lefroy\CallLogger\App\Services\ClientAccess;
use Lefroy\CallLogger\App\Services\ClientScope;
use Lefroy\CallLogger\App\Services\PushSender;
use Lefroy\CallLogger\App\Services\SyncSettings;

/**
 * Devices screen (plan C8): every phone of the admin's client, how it records,
 * when it last reported in, block / unblock (admins), and each phone's sync
 * settings (admins and users config sync_settings allows).
 */
class DeviceListController extends Controller
{
    public function index()
    {
        $user = $this->viewer();
        $layout = config('call-logger.connect_page.layout');

        $devices = $this->scoped($user)
            ->with('employee')
            ->withCount('calls')
            ->orderByDesc('last_seen_at')
            ->get();

        return view('call-logger::devices', [
            'devices' => $devices,
            'layout'  => $layout ?: 'call-logger::layouts.standalone',
            'section' => $layout ? config('call-logger.connect_page.section', 'content') : 'content',
            'canBlock' => CallVisibility::seesAll($user),
            'canSetSync' => SyncSettings::canChange($user),
        ]);
    }

    /** Sync settings of one phone: send recordings, and per SIM what it sends. */
    public function editSync($id)
    {
        $user = $this->syncEditor();
        $device = $this->scoped($user)->with('employee')->findOrFail($id);
        $layout = config('call-logger.connect_page.layout');

        return view('call-logger::device-sync', [
            'device'   => $device,
            'settings' => SyncSettings::forDevice($device),
            'sims'     => SyncSettings::reportedSims($device),
            'modes'    => SyncSettings::MODES,
            'callModes' => SyncSettings::CALLS,
            'layout'   => $layout ?: 'call-logger::layouts.standalone',
            'section'  => $layout ? config('call-logger.connect_page.section', 'content') : 'content',
        ]);
    }

    public function updateSync(Request $request, $id)
    {
        $user = $this->syncEditor();
        $device = $this->scoped($user)->findOrFail($id);
        $data = $request->validate([
            'upload_recordings' => 'required|boolean',
            'calls'             => 'required|in:' . implode(',', array_keys(SyncSettings::CALLS)),
            'sims'              => 'array',
            'sims.*'            => 'in:' . implode(',', array_keys(SyncSettings::MODES)),
        ]);
        $device->update(['sync_settings' => [
            'upload_recordings' => (bool) $data['upload_recordings'],
            'calls'             => $data['calls'],
            'sims'              => array_filter($data['sims'] ?? [], fn($mode) => $mode !== 'all'),
            'updated_by'        => $user->getKey(),
            'updated_at'        => now()->toIso8601String(),
        ]]);

        // Silent push: the phone fetches the new settings now rather than at its next sync.
        if ($device->push_token && PushSender::configured()) {
            try {
                PushSender::send($device->push_token, '', '', ['type' => 'sync_settings'], ['data_only' => true, 'ttl_minutes' => 24 * 60]);
            } catch (\RuntimeException $e) {
                Log::info('call-logger: sync settings push failed; the phone gets them at its next sync', ['device' => $device->id, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('call-logger.devices')
            ->with('status', 'Sync settings saved. The phone uses them from its next sync (within a few minutes, sooner if it is online).');
    }

    /** Block or unblock a phone. A blocked phone gets 403 and pauses syncing. */
    public function toggle(Request $request, $id)
    {
        $device = $this->scoped($this->admin())->findOrFail($id);
        $device->update(['is_active' => !$device->is_active]);

        return back()->with('status', $device->is_active ? 'Phone unblocked.' : 'Phone blocked.');
    }

    protected function admin()
    {
        $user = $this->viewer();
        abort_unless(CallVisibility::seesAll($user), 403);
        return $user;
    }

    /** Admins, and users who may set sync settings. */
    protected function viewer()
    {
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        abort_unless($user && ClientAccess::allowed($user) && (CallVisibility::seesAll($user) || SyncSettings::canChange($user)), 403);
        return $user;
    }

    protected function syncEditor()
    {
        $user = $this->viewer();
        abort_unless(SyncSettings::canChange($user), 403);
        return $user;
    }

    /** The admin's client, and their selected branch if any (devices without a branch show everywhere). */
    protected function scoped($user)
    {
        $branchKey = config('call-logger.branch_session_key');
        $branchId = $branchKey ? session($branchKey) : null;

        return CallDevice::query()
            ->where('client_id', ClientScope::id($user))
            ->where('install_id', 'not like', '%#moved-%')
            ->when($branchId, fn($q) => $q->where(fn($b) => $b->where('branch_id', $branchId)->orWhereNull('branch_id')));
    }
}
