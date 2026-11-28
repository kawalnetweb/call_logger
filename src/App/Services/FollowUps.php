<?php

namespace Netweb\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
    /**
     * Follow-ups that are $user's: by the follow-up's user column, or (owner
     * 'lead') by the enquiry's assigned counsellor, for CRMs whose follow-up user
     * column is whoever wrote it.
     */
    public static function forUser(Model $user): Builder
    {
        $config = config('call-logger.follow_ups');
        $query = $config['model']::query();
        if (($config['owner'] ?? 'user_column') !== 'lead') {
            return $query->where($config['user_column'], $user->getKey());
        }
        $lead = config('call-logger.lead');
        return $query->whereIn($config['lead_column'], $lead['model']::query()
            ->select((new $lead['model'])->getKeyName())
            ->where($lead['assigned_column'], $user->getKey())
            ->when(ClientScope::enabled(), fn($q) => $q->where($lead['client_column'], ClientScope::id($user))));
    }

    /** The user a follow-up belongs to (see forUser), from the follow-up and its lead. */
    public static function ownerId(Model $followUp, ?Model $lead)
    {
        $config = config('call-logger.follow_ups');
        return ($config['owner'] ?? 'user_column') === 'lead'
            ? $lead?->getAttribute(config('call-logger.lead.assigned_column'))
            : $followUp->getAttribute($config['user_column']);
    }

    /**
     * SQL for the due time: due_column, or due_fallback_column when it is empty
     * (e.g. acsaas saves a registration's follow-up date in tentative_date).
     */
    public static function dueSql(): string
    {
        $config = config('call-logger.follow_ups');
        return empty($config['due_fallback_column'])
            ? $config['due_column']
            : "COALESCE({$config['due_column']}, {$config['due_fallback_column']})";
    }

    /** A follow-up's due time as stored (see dueSql), or null. */
    public static function dueOf(Model $followUp)
    {
        $config = config('call-logger.follow_ups');
        return $followUp->getAttribute($config['due_column'])
            ?? (empty($config['due_fallback_column']) ? null : $followUp->getAttribute($config['due_fallback_column']));
    }

    /** The lead's latest pending follow-up (anyone's), or null. */
    public static function pendingOf(Model $lead): ?Model
    {
        $config = config('call-logger.follow_ups');
        return static::pending($config['model']::query()->where($config['lead_column'], $lead->getKey()))
            ->orderByRaw(static::dueSql() . ' DESC')
            ->orderByDesc((new $config['model'])->getKeyName())
            ->first();
    }

    /**
     * With follow_ups.single_pending, what adding a follow-up to $lead means for $user:
     * ['type' => 'add'] (none pending), ['type' => 'complete', 'follow_up' => ...]
     * (theirs is pending: the new one completes it) or ['type' => 'blocked',
     * 'message' => ...] (someone else's is pending).
     */
    public static function nextAction(Model $user, Model $lead): array
    {
        $pending = config('call-logger.follow_ups.single_pending', true) ? static::pendingOf($lead) : null;
        if (!$pending) {
            return ['type' => 'add'];
        }
        if (static::forUser($user)->whereKey($pending->getKey())->exists()) {
            return ['type' => 'complete', 'follow_up' => static::toArray($pending, null)];
        }
        $owner = config('call-logger.user_model')::query()->find(static::ownerId($pending, $lead));
        $due = static::dueOf($pending);
        return [
            'type'    => 'blocked',
            'message' => 'A follow-up is pending with ' . ($owner?->name ?? 'another counsellor')
                . ($due ? ' (due ' . Carbon::parse($due)->format('d M Y, h:i A') . ')' : '')
                . '. It must be completed first.',
        ];
    }

    public static function pending(Builder $query): Builder
    {
        $config = config('call-logger.follow_ups');
        return $query
            ->when($config['done_column'] ?? null, fn($q, $done) => $q->whereNull($done))
            ->when($config['pending_where'] ?? [], fn($q, $where) => $q->where($where))
            // e.g. status is not 'close' (an empty status counts as pending).
            ->when($config['pending_where_not'] ?? [], function ($q, $not) {
                foreach ($not as $column => $values) {
                    $q->where(fn($w) => $w->whereNotIn($column, (array) $values)->orWhereNull($column));
                }
            });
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
        $due = static::dueSql();
        $today = [now()->startOfDay(), now()->endOfDay()];
        $isToday = fn($q) => $q->whereRaw("{$due} BETWEEN ? AND ?", $today);
        $query = static::forUser($user);

        $query = match ($filter) {
            'today'     => $isToday(static::pending($query))->orderByRaw($due),
            'pending'   => static::pending($query)->orderByRaw("{$due} IS NULL")->orderByRaw($due),
            'completed' => static::completed($query)->orderByDesc($config['completed_at_column'] ?? $config['due_column'])->orderByDesc($query->getModel()->getKeyName()),
        };

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $items = collect($paginator->items());
        $leads = static::leadsFor($items);

        return [
            'follow_ups' => $items->map(fn(Model $f) => static::toArray($f, $leads->get($f->getAttribute($config['lead_column'])), $filter === 'completed'))->values(),
            'page'       => $paginator->currentPage(),
            'has_more'   => $paginator->hasMorePages(),
            'counts'     => [
                'today'   => $isToday(static::pending(static::forUser($user)))->count(),
                'overdue' => static::pending(static::forUser($user))->whereRaw("{$due} < ?", [$today[0]])->count(),
                'pending' => static::pending(static::forUser($user))->count(),
            ],
        ];
    }

    public static function toArray(Model $followUp, ?Model $lead, bool $completed = false): array
    {
        $config = config('call-logger.follow_ups');
        $due = static::dueOf($followUp);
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

    /**
     * A lead for the app. phone is the number to dial; phone_display is what to show,
     * masked (+9198XXXXXX10) for users without lead.phone_visible (e.g. a permission),
     * as the CRM masks it on its own pages.
     */
    public static function leadArray(Model $lead): array
    {
        $config = config('call-logger.lead');
        $phone = PhoneNormalizer::normalize((string) $lead->getAttribute($config['phone_column']));
        $dial = strlen($phone['last10']) === 10 ? '+' . $phone['phone'] : '';
        $shown = $dial === '' || static::phoneVisible() ? $dial : static::mask($dial);
        return [
            'id'            => $lead->getKey(),
            'name'          => ucwords((string) $lead->getAttribute($config['name_column'])),
            'phone'         => $dial,
            'phone_display' => $shown,
        ];
    }

    /** +916545252222 -> +9165XXXXXX22 (first 5 and last 2 characters kept). */
    protected static function mask(string $phone): string
    {
        return strlen($phone) <= 7 ? str_repeat('X', strlen($phone)) : substr($phone, 0, 5) . str_repeat('X', strlen($phone) - 7) . substr($phone, -2);
    }

    /** lead.phone_visible: null = always; [method, ...args] called on the request's user. */
    protected static function phoneVisible(): bool
    {
        $check = config('call-logger.lead.phone_visible');
        if (!$check) {
            return true;
        }
        $user = request()->user();
        $method = array_shift($check);
        return $user && method_exists($user, $method) && (bool) $user->{$method}(...$check);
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
    /** Whether a detail_fields path reads the assigned counsellor (e.g. assignedTo.name). */
    protected static function isAssigneePath(Model $lead, string $path): bool
    {
        $relation = explode('.', $path)[0];
        if (!str_contains($path, '.') || !method_exists($lead, $relation)) {
            return false;
        }
        $belongsTo = rescue(fn() => $lead->{$relation}(), null, false);
        return $belongsTo instanceof BelongsTo
            && $belongsTo->getForeignKeyName() === config('call-logger.lead.assigned_column');
    }

    public static function detail(Model $user, Model $lead): array
    {
        $fields = [];
        $list = config('call-logger.lead.detail_fields', []);
        // Optional [class, method] that drops fields for this lead (e.g. the client's column settings).
        if ($filter = config('call-logger.lead.detail_fields_filter')) {
            $list = app($filter[0])->{$filter[1]}($lead, $list);
        }
        foreach ($list as $label => $path) {
            $value = rescue(fn() => data_get($lead, $path), null, false);
            if ($value instanceof \DateTimeInterface) {
                $value = Carbon::instance($value)->format(str_contains($path, 'created') ? 'd M Y, h:i A' : 'd M Y');
            }
            if (is_scalar($value) && trim((string) $value) !== '') {
                $value = trim((string) $value);
                // Other numbers of the lead (alternate, WhatsApp, ...) follow lead.phone_visible too.
                if (in_array($path, (array) config('call-logger.lead.phone_detail_fields', []), true) && !static::phoneVisible()) {
                    $value = static::mask($value);
                }
                $fields[] = ['label' => $label, 'value' => $value]
                    // The counsellor field: the app puts Assign / Reassign on it.
                    + (static::isAssigneePath($lead, $path) ? ['assignee' => true] : []);
            }
        }

        $followUps = [];
        if (FollowUpReminders::enabled()) {
            $config = config('call-logger.follow_ups');
            $rows = $config['model']::query()
                ->where($config['lead_column'], $lead->getKey())
                ->orderByRaw(static::dueSql() . ' DESC')
                ->orderByDesc((new $config['model'])->getKeyName())
                ->limit(30)
                ->get();
            $pendingIds = static::pending($config['model']::query()->whereKey($rows->modelKeys()))->pluck((new $config['model'])->getKeyName())->flip();
            $userModel = config('call-logger.user_model');
            $users = $userModel::query()->whereKey($rows->pluck($config['user_column'])->filter()->unique()->all())->get()->keyBy(fn($u) => $u->getKey());
            $followUps = $rows->map(fn(Model $f) => static::toArray($f, null, !$pendingIds->has($f->getKey())) + [
                'by'   => $users->get($f->getAttribute($config['user_column']))?->name,
                // When it was taken (written), for "Followed by X · date".
                'added_at' => $f->usesTimestamps() && $f->getAttribute($f->getCreatedAtColumn())
                    ? Carbon::parse($f->getAttribute($f->getCreatedAtColumn()))->toIso8601String() : null,
                // Whose it is (follow_ups.owner): only they complete it here.
                'mine' => (int) static::ownerId($f, $lead) === (int) $user->getKey(),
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

        return ['lead' => static::leadArray($lead), 'fields' => $fields, 'follow_ups' => $followUps, 'calls' => $calls]
            + (FollowUpReminders::enabled() ? ['follow_up_action' => static::nextAction($user, $lead)] : []);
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
