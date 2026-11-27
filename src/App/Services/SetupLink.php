<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Http\Request;

/**
 * The setup link encoded in the "Connect phone" QR code. Must match
 * lib/core/setup_link.dart in the app:
 * lefroycalltracker://setup?server=https%3A%2F%2Fcrm.example.com&org=Lefroy
 * plus th/tv (tenant header name/value) for hosts with one database per tenant.
 */
class SetupLink
{
    public const SCHEME = 'lefroycalltracker';

    /**
     * $header: ['name' => ..., 'value' => ...] the app must send on every request so
     * the host picks the tenant's database (acsaas: subdomain), from Tenancy::requestHeader().
     */
    public static function make(string $server, ?string $organisation, ?array $header = null): string
    {
        return self::SCHEME . '://setup?' . http_build_query(array_filter([
            'server' => $server,
            'org'    => $organisation,
            'th'     => $header['name'] ?? null,
            'tv'     => $header['value'] ?? null,
        ]), '', '&', PHP_QUERY_RFC3986);
    }

    /** Address phones use for this CRM, without a trailing slash. */
    public static function serverUrl(?Request $request = null): string
    {
        $url = config('call-logger.public_url') ?: ($request ?? request())->root();
        return rtrim($url, '/');
    }

    public static function organisationName($user = null): string
    {
        return config('call-logger.organisation_name')
            ?: ($user?->client?->name ?? config('app.name'));
    }
}
