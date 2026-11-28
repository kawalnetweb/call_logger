<?php

namespace Lefroy\CallLogger\App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Lefroy\CallLogger\App\Models\CallDevice;
use Lefroy\CallLogger\App\Services\CallVisibility;
use Lefroy\CallLogger\App\Services\ClientAccess;
use Lefroy\CallLogger\App\Services\ClientScope;

/**
 * Devices screen (plan C8): every phone of the admin's client, how it records,
 * when it last reported in, and block / unblock.
 */
class DeviceListController extends Controller
{
    public function index()
    {
        $user = $this->admin();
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
        ]);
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
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        abort_unless($user && ClientAccess::allowed($user) && CallVisibility::seesAll($user), 403);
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
