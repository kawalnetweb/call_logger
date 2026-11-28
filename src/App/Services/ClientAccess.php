<?php

namespace Lefroy\CallLogger\App\Services;

/**
 * Whether a user's client has call tracking: the host's module check is called
 * with the configured module and the user's client. Users without a client never
 * pass while a module is required, since calls are matched to a client's leads.
 */
class ClientAccess
{
    public static function allowed($user): bool
    {
        $module = config('call-logger.client_access.module');
        $check = config('call-logger.client_access.check');
        if (!$module || !$check) {
            return true;
        }

        $client = $user?->client;

        return $client && (bool) call_user_func($check, $module, $client);
    }
}
