<?php

namespace Netweb\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Netweb\CallLogger\App\Models\FollowUpReminder;
use RuntimeException;

/**
 * Pushes "Follow-up: <lead>" to the assigned user's phone when a follow-up in the
 * host's table (config call-logger.follow_ups) is due. Tapping it in the app offers
 * to call the lead. Run every minute by call-logger:follow-up-reminders.
 */
class FollowUpReminders
{
    public static function enabled(): bool
    {
        $model = config('call-logger.follow_ups.model');
        return $model && class_exists($model);
    }

    /** Sends the reminders due at $now. Returns counts by status (sent, no_phone, failed). */
    public static function sendDue(?Carbon $now = null): array
    {
        $now ??= now();
        $config = config('call-logger.follow_ups');
        $oldest = $now->copy()->subHours((int) $config['skip_older_than_hours']);

        // All-day follow-ups (00:00) are reminded later that day, so start from the oldest day.
        $candidates = FollowUps::pending($config['model']::query())
            ->when(($config['owner'] ?? 'user_column') !== 'lead', fn($q) => $q->whereNotNull($config['user_column']))
            ->whereBetween($config['due_column'], [
                $oldest->copy()->startOfDay(),
                $now->copy()->addMinutes(max(static::offsets())),
            ])
            ->get()
            ->filter(fn(Model $f) => static::dueAt($f)->gte($oldest));
        if ($candidates->isEmpty()) {
            return [];
        }

        // Reminders already sent, per due time and offset. Moving a follow-up to a new time reminds again.
        $done = FollowUpReminder::whereIn('follow_up_id', $candidates->modelKeys())->get()
            ->map(fn($r) => static::key($r->follow_up_id, $r->due_at, (int) $r->minutes_before))
            ->flip();
        // Per follow-up: the reminder times that have passed and were not sent yet.
        $passed = $candidates->mapWithKeys(fn(Model $f) => [$f->getKey() => array_values(array_filter(
            static::offsetsFor($f),
            fn(int $before) => static::dueAt($f)->subMinutes($before)->lte($now)
                && !$done->has(static::key($f->getKey(), static::rawDue($f), $before)),
        ))]);
        $pending = $candidates->filter(fn(Model $f) => $passed[$f->getKey()] !== []);

        $leads = config('call-logger.lead.model')::whereKey($pending->pluck($config['lead_column'])->filter()->unique()->all())
            ->get()
            ->keyBy(fn($l) => $l->getKey());
        // The counsellor to remind: the follow-up's user, or the enquiry's assigned counsellor.
        $owners = $pending->mapWithKeys(fn(Model $f) => [
            $f->getKey() => FollowUps::ownerId($f, $leads->get($f->getAttribute($config['lead_column']))),
        ]);
        $userModel = config('call-logger.user_model');
        $activeScope = config('call-logger.user_active_scope');
        $users = $userModel::whereKey($owners->filter()->unique()->values()->all())
            ->when($activeScope, fn($q) => $q->{$activeScope}())
            ->get()
            ->keyBy(fn($u) => $u->getKey());

        $counts = [];
        foreach ($pending as $followUp) {
            $user = $users->get($owners[$followUp->getKey()]);
            $lead = $leads->get($followUp->getAttribute($config['lead_column']));
            if (!$user || !ClientAccess::allowed($user)) {
                continue; // Inactive user or client without call tracking: never reminded.
            }
            // Several passed at once (e.g. added 5 minutes before it is due): one push, the latest.
            $status = static::remind($followUp, $user, $lead, $passed[$followUp->getKey()], $now);
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        return $counts;
    }

    /** $offsets: the passed reminder times (minutes before), all recorded; the push is for the last one. */
    protected static function remind(Model $followUp, Model $user, ?Model $lead, array $offsets, Carbon $now): string
    {
        $config = config('call-logger.follow_ups');
        $record = function (string $status, ?string $error = null) use ($followUp, $user, $lead, $offsets) {
            foreach ($offsets as $before) {
                FollowUpReminder::create([
                    'follow_up_id'   => $followUp->getKey(),
                    'employee_id'    => $user->getKey(),
                    'enquiry_id'     => $lead?->getKey(),
                    'due_at'         => static::rawDue($followUp),
                    'minutes_before' => $before,
                    'status'         => $status,
                    'error'          => $error ? substr($error, 0, 250) : null,
                ]);
            }
        };

        $device = ClickToCall::phoneFor($user);
        if (!$device || !PushSender::configured()) {
            $record('no_phone');
            return 'no_phone';
        }

        $name = ucwords((string) $lead?->getAttribute(config('call-logger.lead.name_column'))) ?: 'Enquiry';
        $rawPhone = (string) $lead?->getAttribute(config('call-logger.lead.phone_column'));
        $phone = $rawPhone !== '' ? PhoneNormalizer::normalize($rawPhone) : null;
        $note = trim((string) $followUp->getAttribute($config['note_column']));
        $when = static::isAllDay($followUp) ? 'Today' : static::dueAt($followUp)->format('g:i A');
        // Ahead of time: "Follow-up in 10 min"; at (or after) the time: "Follow-up".
        $minutesLeft = (int) ceil($now->diffInSeconds(static::dueAt($followUp), false) / 60);
        $title = min($offsets) > 0 && $minutesLeft > 0 ? "Follow-up in {$minutesLeft} min: {$name}" : "Follow-up: {$name}";

        try {
            PushSender::send($device->push_token, $title, $note === '' ? $when : "{$when} · {$note}", [
                'type'         => 'follow_up',
                'follow_up_id' => $followUp->getKey(),
                'enquiry_id'   => $lead?->getKey() ?? '',
                'name'         => $name,
                'phone'        => $phone && strlen($phone['last10']) === 10 ? '+' . $phone['phone'] : '',
                'note'         => $note,
                'due'          => $when,
                'minutes_before' => min($offsets),
            ], [
                'channel'     => 'follow_ups',
                // One notification per follow-up: the one at the time replaces the early one.
                'tag'         => 'follow-up-' . $followUp->getKey(),
                'ttl_minutes' => (int) $config['skip_older_than_hours'] * 60,
            ]);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'UNREGISTERED')) {
                $device->update(['push_token' => null]);
            }
            Log::warning('call-logger: follow-up reminder failed', ['follow_up' => $followUp->getKey(), 'error' => $e->getMessage()]);
            $record('failed', $e->getMessage());
            return 'failed';
        }

        $record('sent');
        return 'sent';
    }

    /** The due time as stored. */
    protected static function rawDue(Model $followUp): Carbon
    {
        return Carbon::parse($followUp->getAttribute(config('call-logger.follow_ups.due_column')));
    }

    /** Saved with a date only (time 00:00). */
    protected static function isAllDay(Model $followUp): bool
    {
        return static::rawDue($followUp)->format('H:i:s') === '00:00:00';
    }

    /** When the follow-up is due: its time, or all_day_time for date-only ones. */
    protected static function dueAt(Model $followUp): Carbon
    {
        $due = static::rawDue($followUp);
        if (!static::isAllDay($followUp)) {
            return $due;
        }
        [$hour, $minute] = array_map('intval', explode(':', config('call-logger.follow_ups.all_day_time', '10:00')));
        return $due->copy()->setTime($hour, $minute);
    }

    /** Minutes before the due time to push, e.g. [10, 0]: 10 minutes ahead and at the time. */
    protected static function offsets(): array
    {
        $offsets = array_unique(array_map('intval', (array) config('call-logger.follow_ups.remind_before_minutes', 10)));
        rsort($offsets);
        return $offsets ?: [0];
    }

    /** Date-only follow-ups get one reminder, at all_day_time. */
    protected static function offsetsFor(Model $followUp): array
    {
        return static::isAllDay($followUp) ? [0] : static::offsets();
    }

    protected static function key($followUpId, $dueAt, int $before): string
    {
        return $followUpId . '|' . Carbon::parse($dueAt)->format('Y-m-d H:i:s') . '|' . $before;
    }
}
