<?php

namespace Lefroy\CallLogger\App\Services;

use Lefroy\CallLogger\App\Models\CallLog;

/**
 * Which calls a CRM user may see (plan C11). Admins see every call of their
 * client, limited to the branch they switched to if one is selected; everyone
 * else sees only the calls made from their own phone.
 */
class CallVisibility
{
    /** Admins: any of the user model's config call-logger.admin_methods returns true. */
    public static function seesAll($user): bool
    {
        foreach ((array) config('call-logger.admin_methods', ['isAdmin']) as $method) {
            if ($user && method_exists($user, $method) && $user->{$method}()) {
                return true;
            }
        }
        return false;
    }

    public static function query($user)
    {
        $branchKey = config('call-logger.branch_session_key');
        $branchId = $branchKey ? session($branchKey) : null;
        $seesAll = static::seesAll($user);

        return CallLog::query()
            ->where('client_id', ClientScope::id($user))
            ->when(!$seesAll, fn($q) => $q->where('employee_id', $user->getKey()))
            // Calls of users without a branch (e.g. the client owner) belong to every branch.
            ->when($seesAll && $branchId, fn($q) => $q->where(fn($b) => $b->where('branch_id', $branchId)->orWhereNull('branch_id')));
    }

    /**
     * Calls to one lead that $user may see, newest first, for the lead page's
     * "Call history" tab. Empty when call tracking is off for the user's client.
     */
    public static function forLead($user, $leadId, int $limit = 200)
    {
        if (!$user || !ClientAccess::allowed($user)) {
            return collect();
        }
        return static::query($user)
            ->where('enquiry_id', $leadId)
            ->with(['employee', 'device'])
            ->latest('started_at')
            ->limit($limit)
            ->get();
    }

    /** Link to a lead's page, or null when no lead route is configured. */
    public static function leadUrl($leadId): ?string
    {
        $route = config('call-logger.lead.show_route');
        if (!$route || !\Illuminate\Support\Facades\Route::has($route)) {
            return null;
        }
        return route($route, config('call-logger.lead.show_route_encrypt') ? encrypt($leadId) : $leadId);
    }
}
