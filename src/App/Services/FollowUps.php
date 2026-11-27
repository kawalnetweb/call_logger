<?php

namespace Netweb\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Netweb\CallLogger\Contracts\FollowUpWriter;

/**
 * The app's Follow-ups screen: the user's own follow-ups from the host's table
 * (config call-logger.follow_ups), lead search for adding one, and saving
 * through the host's FollowUpWriter.
 */
class FollowUps
{
    public const FILTERS = ['today', 'pending', 'completed'];

    /** Follow-ups assigned to $user. */
    public static function forUser(Model $user): Builder
    {
        $config = config('call-logger.follow_ups');
        return $config['model']::query()->where($config['user_column'], $user->getKey());
    }

    public static function pending(Builder $query): Builder
    {
        $config = config('call-logger.follow_ups');
        return $query
            ->when($config['done_column'] ?? null, fn($q, $done) => $q->whereNull($done))
            ->when($config['pending_where'] ?? [], fn($q, $where) => $q->where($where));
    }

    public static function completed(Builder $query): Builder
    {
        $config = config('call-logger.follow_ups');
        if (!empty($config['completed_where'])) {
            return $query->where($config['completed_where']);
        }
        return $query->whereNotNull($config['done_column'] ?? $config['completed_at_column']);
    }

    /**
     * today: pending, due today (overdue ones are under pending, where old
     * leftovers do not bury today's work); pending: every pending one, oldest due
     * first, no due date last; completed: newest completed first.
     */
    public static function list(Model $user, string $filter, int $page = 1, int $perPage = 30): array
    {
        $config = config('call-logger.follow_ups');
        $due = $config['due_column'];
        $today = [now()->startOfDay(), now()->endOfDay()];
        $query = static::forUser($user);

        $query = match ($filter) {
            'today'     => static::pending($query)->whereBetween($due, $today)->orderBy($due),
            'pending'   => static::pending($query)->orderByRaw("{$due} IS NULL")->orderBy($due),
            'completed' => static::completed($query)->orderByDesc($config['completed_at_column'] ?? $due)->orderByDesc($query->getModel()->getKeyName()),
        };

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $items = collect($paginator->items());
        $leads = static::leadsFor($items);

        return [
            'follow_ups' => $items->map(fn(Model $f) => static::toArray($f, $leads->get($f->getAttribute($config['lead_column'])), $filter === 'completed'))->values(),
            'page'       => $paginator->currentPage(),
            'has_more'   => $paginator->hasMorePages(),
            'counts'     => [
                'today'   => static::pending(static::forUser($user))->whereBetween($due, $today)->count(),
                'overdue' => static::pending(static::forUser($user))->where($due, '<', $today[0])->count(),
                'pending' => static::pending(static::forUser($user))->count(),
            ],
        ];
    }

    public static function toArray(Model $followUp, ?Model $lead, bool $completed = false): array
    {
        $config = config('call-logger.follow_ups');
        $due = $followUp->getAttribute($config['due_column']);
        $due = $due ? Carbon::parse($due) : null;
        $doneAt = $completed ? $followUp->getAttribute($config['completed_at_column'] ?? '') : null;

        return [
            'id'           => $followUp->getKey(),
            'due_at'       => $due?->toIso8601String(),
            // Saved without a time (00:00): due some time that day.
            'all_day'      => $due !== null && $due->format('H:i:s') === '00:00:00',
            'overdue'      => !$completed && $due !== null && $due->lt($due->format('H:i:s') === '00:00:00' ? now()->startOfDay() : now()),
            'note'         => (string) $followUp->getAttribute($config['note_column']),
            'completed'    => $completed,
            'completed_at' => $doneAt ? Carbon::parse($doneAt)->toIso8601String() : null,
            'lead'         => $lead ? static::leadArray($lead) : null,
        ];
    }

    public static function leadArray(Model $lead): array
    {
        $config = config('call-logger.lead');
        $phone = PhoneNormalizer::normalize((string) $lead->getAttribute($config['phone_column']));
        return [
            'id'    => $lead->getKey(),
            'name'  => ucwords((string) $lead->getAttribute($config['name_column'])),
            'phone' => strlen($phone['last10']) === 10 ? '+' . $phone['phone'] : '',
        ];
    }

    /**
     * Leads $user may add follow-ups to (assigned to them; every lead for admins),
     * matching $search in lead.search_columns or by phone digits.
     */
    public static function searchLeads(Model $user, string $search, int $limit = 20): Collection
    {
        $config = config('call-logger.lead');
        $model = $config['model'];
        $digits = preg_replace('/\D/', '', $search);
        $columns = $config['search_columns'] ?? [$config['name_column']];

        return $model::query()
            ->when(ClientScope::enabled(), fn($q) => $q->where($config['client_column'], ClientScope::id($user)))
            ->when(!CallVisibility::seesAll($user), fn($q) => $q->where(function ($q) use ($config, $user) {
                $q->where($config['assigned_column'], $user->getKey());
                if (!empty($config['secondary_assigned_column'])) {
                    $q->orWhere($config['secondary_assigned_column'], $user->getKey());
                }
            }))
            ->where(function ($q) use ($columns, $config, $search, $digits, $model) {
                // The enquiry id ("57914" or "#57914"), a phone number, or every word in
                // some column ("Kawal Sohi" over first/last name).
                if (preg_match('/^#?\d+$/', trim($search))) {
                    $q->orWhere((new $model)->getKeyName(), (int) ltrim(trim($search), '#'));
                }
                if (strlen($digits) >= 4) {
                    $q->orWhere($config['phone_column'], 'like', '%' . $digits . '%');
                }
                $q->orWhere(function ($all) use ($columns, $search) {
                    foreach (preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                        $all->where(function ($any) use ($columns, $word) {
                            foreach ($columns as $column) {
                                $any->orWhere($column, 'like', '%' . $word . '%');
                            }
                        });
                    }
                });
            })
            // An exact id match first, then the newest.
            ->when(preg_match('/^#?\d+$/', trim($search)), fn($q) => $q->orderByRaw(
                (new $model)->getKeyName() . ' = ? DESC', [(int) ltrim(trim($search), '#')]
            ))
            ->latest($model::make()->getKeyName())
            ->limit($limit)
            ->get()
            ->map(fn(Model $lead) => static::leadArray($lead));
    }

    /**
     * The app's enquiry screen: lead.detail_fields with a value, the lead's
     * follow-ups (anyone's, newest due first) and the calls $user may see.
     */
    public static function detail(Model $user, Model $lead): array
    {
        $fields = [];
        foreach (config('call-logger.lead.detail_fields', []) as $label => $path) {
            $value = rescue(fn() => data_get($lead, $path), null, false);
            if ($value instanceof \DateTimeInterface) {
                $value = Carbon::instance($value)->format(str_contains($path, 'created') ? 'd M Y, h:i A' : 'd M Y');
            }
            if (is_scalar($value) && trim((string) $value) !== '') {
                $fields[] = ['label' => $label, 'value' => trim((string) $value)];
            }
        }

        $followUps = [];
        if (FollowUpReminders::enabled()) {
            $config = config('call-logger.follow_ups');
            $rows = $config['model']::query()
                ->where($config['lead_column'], $lead->getKey())
                ->orderByDesc($config['due_column'])
                ->orderByDesc((new $config['model'])->getKeyName())
                ->limit(30)
                ->get();
            $pendingIds = static::pending($config['model']::query()->whereKey($rows->modelKeys()))->pluck((new $config['model'])->getKeyName())->flip();
            $userModel = config('call-logger.user_model');
            $users = $userModel::query()->whereKey($rows->pluck($config['user_column'])->filter()->unique()->all())->get()->keyBy(fn($u) => $u->getKey());
            $followUps = $rows->map(fn(Model $f) => static::toArray($f, null, !$pendingIds->has($f->getKey())) + [
                'by'   => $users->get($f->getAttribute($config['user_column']))?->name,
                'mine' => (int) $f->getAttribute($config['user_column']) === (int) $user->getKey(),
            ])->values()->all();
        }

        $calls = CallVisibility::query($user)
            ->where('enquiry_id', $lead->getKey())
            ->with('employee')
            ->latest('started_at')
            ->limit(30)
            ->get()
            ->map(fn($c) => [
                'id'            => $c->id,
                'started_at'    => $c->started_at?->toIso8601String(),
                'type'          => $c->type,
                'duration'      => (int) $c->duration,
                'by'            => $c->employee?->name,
                'has_recording' => $c->recording_status === 'uploaded' && (bool) $c->recording_path,
            ])->values()->all();

        return ['lead' => static::leadArray($lead), 'fields' => $fields, 'follow_ups' => $followUps, 'calls' => $calls];
    }

    public static function writer(): FollowUpWriter
    {
        return app(config('call-logger.follow_ups.writer') ?: SimpleFollowUpWriter::class);
    }

    /** Leads of these follow-ups, keyed by id. */
    protected static function leadsFor(Collection $followUps): Collection
    {
        $ids = $followUps->pluck(config('call-logger.follow_ups.lead_column'))->filter()->unique()->all();
        if (!$ids) {
            return collect();
        }
        return config('call-logger.lead.model')::query()->whereKey($ids)->get()->keyBy(fn($l) => $l->getKey());
    }
}
