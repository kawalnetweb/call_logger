<?php

namespace Lefroy\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Enquiries assigned to the counsellor today, from the host's assignment table
 * (config call-logger.assignments: e.g. enquiry visits or an assign log). Null
 * config = not set up, the app hides it.
 */
class Assignments
{
    public static function enabled(): bool
    {
        $model = config('call-logger.assignments.model');
        return $model && class_exists($model);
    }

    /** Today's assignments of $user, newest first, one per lead: [count, leads[]]. */
    public static function today(Model $user, int $limit = 100): array
    {
        $config = config('call-logger.assignments');
        $rows = $config['model']::query()
            ->where($config['user_column'], $user->getKey())
            ->whereBetween($config['date_column'], [now()->startOfDay(), now()->endOfDay()])
            ->when($config['where'] ?? [], fn($q, $where) => $q->where($where))
            ->when($config['where_null'] ?? [], function ($q, $columns) {
                foreach ($columns as $column) {
                    $q->whereNull($column);
                }
            })
            ->orderByDesc($config['date_column'])
            ->limit($limit)
            ->get(array_unique([$config['lead_column'], $config['date_column']]))
            ->unique($config['lead_column']);

        $leads = config('call-logger.lead.model')::query()
            ->whereKey($rows->pluck($config['lead_column'])->all())
            ->get()
            ->keyBy(fn($l) => $l->getKey());

        $items = $rows
            ->filter(fn($r) => $leads->has($r->getAttribute($config['lead_column'])))
            ->map(fn($r) => FollowUps::leadArray($leads[$r->getAttribute($config['lead_column'])]) + [
                'assigned_at' => Carbon::parse($r->getAttribute($config['date_column']))->toIso8601String(),
            ])
            ->values();

        return ['count' => $items->count(), 'leads' => $items];
    }
}
