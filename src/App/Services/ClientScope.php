<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Database\Eloquent\Model;

/**
 * Hosts that keep several clients in one database (config
 * call-logger.client_column, e.g. Lefroy's client_id) scope every row to the
 * user's client. With one database per client (column null) scoping is off and
 * rows carry client_id 0.
 */
class ClientScope
{
    public static function enabled(): bool
    {
        return (bool) config('call-logger.client_column');
    }

    /** The user's client id: their client column, or 0 when scoping is off. */
    public static function id($user): ?int
    {
        if (!static::enabled()) {
            return 0;
        }
        $id = $user?->getAttribute(config('call-logger.client_column'));
        return $id === null ? null : (int) $id;
    }

    /** The lead's client id, or 0 when scoping is off. */
    public static function leadId(Model $lead): int
    {
        $column = config('call-logger.lead.client_column');
        return static::enabled() && $column ? (int) $lead->getAttribute($column) : 0;
    }
}
