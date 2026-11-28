<?php

namespace Lefroy\CallLogger\App\Services;

use Illuminate\Support\Facades\Log;
use Lefroy\CallLogger\Contracts\TenantResolver;

/**
 * One database (resolver null) or one database per tenant (config
 * call-logger.tenancy.resolver). Requests arrive already switched by the host's
 * middleware; scheduled jobs and migrations use each() to visit every tenant.
 */
class Tenancy
{
    public static function resolver(): ?TenantResolver
    {
        $class = config('call-logger.tenancy.resolver');
        return $class ? app($class) : null;
    }

    public static function enabled(): bool
    {
        return static::resolver() !== null;
    }

    /** Current tenant key, or null with one database. */
    public static function current(): ?string
    {
        return static::resolver()?->current();
    }

    /**
     * Runs $callback once per tenant with its database selected (once, with null,
     * for a single database). A tenant that fails is logged and skipped, so one
     * broken database does not stop the others. $only: just these tenants.
     */
    public static function each(callable $callback, ?array $only = null): void
    {
        $resolver = static::resolver();
        if (!$resolver) {
            $callback(null);
            return;
        }
        $tenants = $resolver->all();
        foreach ($only === null ? $tenants : array_intersect($tenants, $only) as $tenant) {
            try {
                if (!$resolver->switchTo($tenant)) {
                    Log::warning('call-logger: could not switch to tenant', ['tenant' => $tenant]);
                    continue;
                }
                $callback($tenant);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Cache key that never collides between tenants sharing one cache store. */
    public static function cacheKey(string $key): string
    {
        $tenant = static::current();
        return $tenant === null ? $key : "{$key}.tenant.{$tenant}";
    }

    /** Header the app must send so the host's middleware picks the tenant (null = none). */
    public static function requestHeader(): ?array
    {
        $name = config('call-logger.tenancy.request_header');
        $tenant = static::current();
        return $name && $tenant !== null ? ['name' => $name, 'value' => $tenant] : null;
    }
}
