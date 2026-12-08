<?php

namespace Lefroy\CallLogger\App\Services;

use Illuminate\Support\Facades\Route;

/**
 * "Call Tracking" sidebar entry in the host's menu format. The host spreads it
 * into its menu array, so removing the package removes the menu:
 *   ...(class_exists(HostMenu::class) ? HostMenu::client() : []),
 */
class HostMenu
{
    public static function client(): array
    {
        $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
        if (!$user || !Route::has('call-logger.calls') || !ClientAccess::allowed($user)) {
            return [];
        }

        $currentRoute = Route::currentRouteName();

        return [[
            'name' => 'Call Tracking',
            'url' => '#',
            'icon' => 'fa-solid fa-phone-volume',
            'image' => 'icon-2.svg',
            'active' => in_array($currentRoute, ['call-logger.connect', 'call-logger.calls', 'call-logger.devices']),
            // Counsellors see their own calls; Connect Phone stays admin-only.
            'permission' => true,
            'submenu' => [
                [
                    'name' => 'Call Logs',
                    'url' => route('call-logger.calls'),
                    'icon' => 'fa-solid fa-list',
                    'image' => 'icon-2.svg',
                    'active' => $currentRoute === 'call-logger.calls',
                    'permission' => true,
                ],
                [
                    'name' => 'Devices',
                    'url' => route('call-logger.devices'),
                    'icon' => 'fa-solid fa-mobile-screen',
                    'image' => 'icon-2.svg',
                    'active' => in_array($currentRoute, ['call-logger.devices', 'call-logger.devices.sync']),
                    'permission' => CallVisibility::seesAll($user) || SyncSettings::canChange($user),
                ],
                [
                    'name' => 'Connect Phone',
                    'url' => route('call-logger.connect'),
                    'icon' => 'fa-solid fa-qrcode',
                    'image' => 'icon-2.svg',
                    'active' => $currentRoute === 'call-logger.connect',
                    'permission' => CallVisibility::seesAll($user),
                ],
            ],
        ]];
    }
}
