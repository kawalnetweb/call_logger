<?php

namespace Lefroy\CallLogger\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Lefroy\CallLogger\App\Models\CallDevice;
use Lefroy\CallLogger\App\Models\CallLoggerSetting;
use Lefroy\CallLogger\App\Services\ClientAccess;

/**
 * Runs after auth:sanctum. Accepts only Call Logger tokens of the configured
 * user model, resolves the phone the token was issued to and blocks old app
 * versions. The device is shared with controllers as the `callDevice` attribute.
 */
class CallLoggerAuth
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();
        $userModel = config('call-logger.user_model');

        // A real personal access token only: a session login reaching Sanctum would
        // carry a TransientToken, which passes every can() check and has no id.
        if (!$user instanceof $userModel || !$token instanceof Sanctum::$personalAccessTokenModel
            || !$token->can(config('call-logger.token_ability'))) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $activeScope = config('call-logger.user_active_scope');
        if ($activeScope && !$userModel::whereKey($user->getKey())->{$activeScope}()->exists()) {
            return response()->json(['message' => 'Account inactive'], 403);
        }

        // Re-checked per request so removing the module stops phones already connected.
        if (!ClientAccess::allowed($user)) {
            return response()->json(['message' => 'Call tracking is not enabled for your organisation'], 403);
        }

        $device = CallDevice::where('token_id', $token->id)->first();
        if (!$device) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }
        if (!$device->is_active) {
            return response()->json(['message' => 'Device blocked'], 403);
        }

        $appVersion = $request->header('X-App-Version');
        $minVersion = CallLoggerSetting::allSettings()['min_app_version'] ?? null;
        if ($appVersion && $minVersion && version_compare($appVersion, $minVersion, '<')) {
            return response()->json(['message' => 'Please update the app', 'min_app_version' => $minVersion], 426);
        }

        $request->attributes->set('callDevice', $device);

        return $next($request);
    }
}
