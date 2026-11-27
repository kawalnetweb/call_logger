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
        $candidates = $config['model']::query()
            ->when($config['done_column'] ?? null, fn($q, $done) => $q->whereNull($done))
            ->when($config['pending_where'] ?? [], fn($q, $where) => $q->where($where))
            ->whereNotNull($config['user_column'])
            ->whereBetween($config['due_column'], [
                $oldest->copy()->startOfDay(),
                $now->copy()->addMinutes((int) $config['remind_before_minutes']),
            ])
            ->get()
            ->filter(fn(Model $f) => static::remindAt($f)->lte($now) && static::dueAt($f)->gte($oldest));
        if ($candidates->isEmpty()) {
            return [];
        }

        // Already reminded for this due time. Moving a follow-up to a new time reminds again.
        $done = FollowUpReminder::whereIn('follow_up_id', $candidates->modelKeys())->get()
            ->map(fn($r) => $r->follow_up_id . '|' . $r->due_at->format('Y-m-d H:i:s'))
            ->flip();
        $pending = $candidates->reject(fn(Model $f) => $done->has($f->getKey() . '|' . static::rawDue($f)->format('Y-m-d H:i:s')));

        $userModel = config('call-logger.user_model');
        $activeScope = config('call-logger.user_active_scope');
        $users = $userModel::whereKey($pending->pluck($config['user_column'])->unique()->all())
            ->when($activeScope, fn($q) => $q->{$activeScope}())
            ->get()
            ->keyBy(fn($u) => $u->getKey());
        $leads = config('call-logger.lead.model')::whereKey($pending->pluck($config['lead_column'])->filter()->unique()->all())
            ->get()
            ->keyBy(fn($l) => $l->getKey());

        $counts = [];
        foreach ($pending as $followUp) {
            $user = $users->get($followUp->getAttribute($config['user_column']));
            $lead = $leads->get($followUp->getAttribute($config['lead_column']));
            if (!$user || !ClientAccess::allowed($user)) {
                continue; // Inactive user or client without call tracking: never reminded.
            }
            $status = static::remind($followUp, $user, $lead);
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }
        return $counts;
    }

    protected static function remind(Model $followUp, Model $user, ?Model $lead): string
    {
        $config = config('call-logger.follow_ups');
        $record = fn(string $status, ?string $error = null) => FollowUpReminder::create([
            'follow_up_id' => $followUp->getKey(),
            'employee_id'  => $user->getKey(),
            'enquiry_id'   => $lead?->getKey(),
            'due_at'       => static::rawDue($followUp),
            'status'       => $status,
            'error'        => $error ? substr($error, 0, 250) : null,
        ]);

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

        try {
            PushSender::send($device->push_token, "Follow-up: {$name}", $note === '' ? $when : "{$when} · {$note}", [
                'type'         => 'follow_up',
                'follow_up_id' => $followUp->getKey(),
                'enquiry_id'   => $lead?->getKey() ?? '',
                'name'         => $name,
                'phone'        => $phone && strlen($phone['last10']) === 10 ? '+' . $phone['phone'] : '',
                'note'         => $note,
                'due'          => $when,
            ], [
                'channel'     => 'follow_ups',
                // One notification per follow-up; a later one for another lead does not replace it.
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

    /** When to push: remind_before_minutes ahead, or all_day_time for date-only ones. */
    protected static function remindAt(Model $followUp): Carbon
    {
        return static::isAllDay($followUp)
            ? static::dueAt($followUp)
            : static::dueAt($followUp)->subMinutes((int) config('call-logger.follow_ups.remind_before_minutes'));
    }
}
