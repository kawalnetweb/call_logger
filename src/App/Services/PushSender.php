<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Firebase Cloud Messaging (HTTP v1) for click-to-call. Authenticates with the
 * Firebase service-account JSON (config call-logger.fcm.credentials), signing the
 * OAuth token request with PHP's OpenSSL, so no extra Composer package is needed.
 */
class PushSender
{
    public static function configured(): bool
    {
        $path = static::credentialsPath();
        return $path && is_readable($path);
    }

    /** Config path, with relative paths resolved against the project root (web requests run from public/). */
    protected static function credentialsPath(): ?string
    {
        $path = config('call-logger.fcm.credentials');
        if (!$path || preg_match('#^([/\\\\]|[A-Za-z]:[/\\\\])#', $path)) {
            return $path ?: null;
        }
        return base_path($path);
    }

    /**
     * Sends a high-priority message that shows a notification even when the app is
     * closed; tapping it opens the app with $data. Throws on failure; an
     * UNREGISTERED error means the token is dead (app uninstalled or reinstalled).
     *
     * $options: channel (Android notification channel the app created), tag (a newer
     * message with the same tag replaces the shown one) and ttl_minutes. Defaults
     * are click-to-call's. data_only: send no notification; the app builds its own
     * (click-to-call, for its Call button), so $title and $body are not used.
     */
    public static function send(string $token, string $title, string $body, array $data, array $options = []): void
    {
        $options += [
            'channel'     => 'call_requests',
            'tag'         => 'call-request',
            'ttl_minutes' => config('call-logger.click_to_call.expires_minutes', 10),
            'data_only'   => false,
        ];
        $message = [
            'token'   => $token,
            // FCM data values must be strings.
            'data'    => array_map('strval', $data),
            'android' => [
                'priority' => 'HIGH',
                'ttl'      => $options['ttl_minutes'] * 60 . 's',
            ],
        ];
        if (!$options['data_only']) {
            $message['notification'] = ['title' => $title, 'body' => $body];
            $message['android']['notification'] = [
                // No click_action: the tap opens the app's launcher activity, where
                // firebase_messaging reports it. A custom action needs a matching intent filter.
                'channel_id' => $options['channel'],
                'tag'        => $options['tag'],
            ];
        }

        $credentials = static::credentials();
        $response = Http::withToken(static::accessToken($credentials))
            ->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", ['message' => $message]);

        if ($response->failed()) {
            $status = $response->json('error.details.0.errorCode') ?? $response->json('error.status') ?? $response->status();
            throw new RuntimeException("FCM: {$status} " . $response->json('error.message'));
        }
    }

    protected static function credentials(): array
    {
        if (!static::configured()) {
            throw new RuntimeException('Push messages are not set up (CALL_LOGGER_FCM_CREDENTIALS)');
        }
        $json = json_decode(file_get_contents(static::credentialsPath()), true);
        if (!isset($json['project_id'], $json['client_email'], $json['private_key'])) {
            throw new RuntimeException('Firebase service-account file is not valid');
        }
        return $json;
    }

    /** OAuth2 access token for the service account, cached for 50 minutes. */
    protected static function accessToken(array $credentials): string
    {
        return Cache::remember('call-logger.fcm-token.' . md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
                'iss'   => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => 'https://oauth2.googleapis.com/token',
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));
            if (!openssl_sign($unsigned, $signature, $credentials['private_key'], 'sha256WithRSAEncryption')) {
                throw new RuntimeException('Could not sign the Firebase token request');
            }

            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $unsigned . '.' . $b64($signature),
            ]);
            if ($response->failed() || !$response->json('access_token')) {
                throw new RuntimeException('Firebase login failed: ' . $response->body());
            }
            return $response->json('access_token');
        });
    }
}
