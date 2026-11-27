<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Keeps call_logger_lead_phones (lead id → last 10 digits) in step with the host's
 * leads, so EnquiryMatcher can use an index. Updated on lead save/delete/restore;
 * changes made without model events (bulk updates, imports) are picked up by the
 * daily call-logger:index-leads run.
 */
class LeadPhoneIndex
{
    public const TABLE = 'call_logger_lead_phones';

    public static function sync(Model $lead): void
    {
        // Saving a lead must never fail because of the index (e.g. table not migrated yet).
        rescue(fn() => static::write($lead), report: true);
    }

    protected static function write(Model $lead): void
    {
        $config = config('call-logger.lead');
        $last10 = PhoneNormalizer::normalize((string) $lead->getAttribute($config['phone_column']))['last10'];

        $trashed = method_exists($lead, 'trashed') && $lead->trashed();
        if (strlen($last10) < 10 || $trashed) {
            DB::table(static::TABLE)->where('lead_id', $lead->getKey())->delete();
            return;
        }

        DB::table(static::TABLE)->upsert(
            [['lead_id' => $lead->getKey(), 'client_id' => ClientScope::leadId($lead), 'last10' => $last10]],
            ['lead_id'],
            ['client_id', 'last10'],
        );
    }

    public static function forget(Model $lead): void
    {
        rescue(fn() => DB::table(static::TABLE)->where('lead_id', $lead->getKey())->delete(), report: true);
    }

    /** Rebuilds the whole index from the leads table. Returns the number of leads indexed. */
    public static function rebuild(?callable $progress = null): int
    {
        $config = config('call-logger.lead');
        $model = $config['model'];
        $count = 0;

        DB::table(static::TABLE)->truncate();
        $model::query()
            ->select(array_filter([(new $model)->getKeyName(), $config['phone_column'], ClientScope::enabled() ? $config['client_column'] : null]))
            ->chunkById(1000, function ($leads) use ($config, &$count, $progress) {
                $rows = [];
                foreach ($leads as $lead) {
                    $last10 = PhoneNormalizer::normalize((string) $lead->getAttribute($config['phone_column']))['last10'];
                    if (strlen($last10) === 10) {
                        $rows[] = ['lead_id' => $lead->getKey(), 'client_id' => ClientScope::leadId($lead), 'last10' => $last10];
                    }
                }
                DB::table(static::TABLE)->insert($rows);
                $count += count($rows);
                if ($progress) {
                    $progress($count);
                }
            });

        return $count;
    }

    /** True once the index has been built at least once (false if not migrated yet). */
    public static function ready(): bool
    {
        return rescue(fn() => DB::table(static::TABLE)->exists(), false, report: false);
    }
}
