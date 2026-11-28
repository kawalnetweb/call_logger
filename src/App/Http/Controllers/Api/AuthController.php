<?php

namespace Lefroy\CallLogger\App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Lefroy\CallLogger\App\Models\CallDevice;
use Lefroy\CallLogger\App\Services\ClientAccess;
use Lefroy\CallLogger\App\Services\ClientScope;

class AuthController extends Controller
{
    /**
     * Log a counsellor in from the app and register the phone.
     * One active token per phone: logging in again replaces the old token.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'                  => 'required|email',
            'password'               => 'required|string',
            'device.install_id'      => 'required|string|max:64',
            'device.brand'           => 'nullable|string|max:50',
            'device.model'           => 'nullable|string|max:100',
            'device.android_version' => 'nullable|string|max:20',
            'device.app_version'     => 'nullable|string|max:20',
        ]);

        // Emails are unique per client only, and the app has no client context:
        // take the active account whose password matches.
        $userModel = config('call-logger.user_model');
        $activeScope = config('call-logger.user_active_scope');
        $user = $userModel::where('email', trim($data['email']))
            ->when($activeScope, fn($q) => $q->{$activeScope}())
            ->get()
            ->first(fn($candidate) => Hash::check($data['password'], $candidate->password));
        if (!$user) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }
        if (!ClientAccess::allowed($user)) {
            return response()->json(['message' => 'Call tracking is not enabled for your organisation'], 403);
        }

        $device = CallDevice::where('install_id', $data['device']['install_id'])->first();
        if ($device && !$device->is_active) {
            return response()->json(['message' => 'Device blocked'], 403);
        }

        [$device, $plainToken] = DB::transaction(function () use ($user, $device, $data) {
            // Revoke the phone's previous token, whoever it belonged to.
            if ($device?->token_id) {
                DB::table('personal_access_tokens')->where('id', $device->token_id)->delete();
            }

            // A phone moving to another client starts a new device row. The old row and its
            // calls stay with the old client; re-using it would let the new user reach those
            // calls (calls are looked up per device).
            if ($device && (int) $device->client_id !== (int) ClientScope::id($user)) {
                $device->update([
                    'install_id' => substr($device->install_id, 0, 40) . '#moved-' . $device->id,
                    'token_id'   => null,
                ]);
                $device = null;
            }

            $token = $user->createToken('call-logger:' . $data['device']['install_id'], [config('call-logger.token_ability')]);

            $device = CallDevice::updateOrCreate(
                ['install_id' => $data['device']['install_id']],
                [
                    'employee_id'     => $user->id,
                    'client_id'       => ClientScope::id($user),
                    'branch_id'       => $user->branch_id,
                    'token_id'        => $token->accessToken->id,
                    'brand'           => $data['device']['brand'] ?? null,
                    'model'           => $data['device']['model'] ?? null,
                    'android_version' => $data['device']['android_version'] ?? null,
                    'app_version'     => $data['device']['app_version'] ?? null,
                    'last_seen_at'    => now(),
                ]
            );

            return [$device, $token->plainTextToken];
        });

        return response()->json([
            'token'     => $plainToken,
            'employee'  => $this->employeePayload($user),
            'device_id' => $device->id,
        ]);
    }

    public function logout(Request $request)
    {
        $request->attributes->get('callDevice')->update(['token_id' => null]);
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request)
    {
        return response()->json([
            'employee'  => $this->employeePayload($request->user()),
            'device_id' => $request->attributes->get('callDevice')->id,
        ]);
    }

    protected function employeePayload($user): array
    {
        return [
            'id'     => $user->id,
            'name'   => $user->name,
            'email'  => $user->email,
            'branch' => $user->branch?->name,
        ];
    }
}
