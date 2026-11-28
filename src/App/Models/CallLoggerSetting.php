<?php

namespace Lefroy\CallLogger\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Lefroy\CallLogger\App\Services\Tenancy;

class CallLoggerSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected $casts = [
        'value' => 'array',
    ];

    protected const CACHE_KEY = 'call-logger.settings';

    protected static function booted(): void
    {
        static::saved(fn() => Cache::forget(Tenancy::cacheKey(static::CACHE_KEY)));
        static::deleted(fn() => Cache::forget(Tenancy::cacheKey(static::CACHE_KEY)));
    }

    /**
     * Config defaults with admin overrides from this table applied.
     * Read on every app request, so overrides are cached; saving a setting clears it.
     */
    public static function allSettings(): array
    {
        $overrides = Cache::remember(Tenancy::cacheKey(static::CACHE_KEY), now()->addMinutes(10),
            fn() => static::query()->pluck('value', 'key')->all());

        return array_replace(config('call-logger.defaults', []), $overrides);
    }
}
