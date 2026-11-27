<?php

namespace Netweb\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Netweb\CallLogger\Contracts\FollowUpWriter;

/**
 * Default writer: inserts the mapped columns plus follow_ups.create_defaults, and
 * marks the answered follow-up completed with follow_ups.complete_set (and
 * done_column = now). Hosts with more rules name their own writer.
 */
class SimpleFollowUpWriter implements FollowUpWriter
{
    public function create(Model $user, Model $lead, Carbon $due, string $note, ?Model $completes): Model
    {
        $config = config('call-logger.follow_ups');

        return DB::transaction(function () use ($config, $user, $lead, $due, $note, $completes) {
            if ($completes) {
                $done = !empty($config['done_column']) ? [$config['done_column'] => now()] : [];
                $completes->forceFill($done + ($config['complete_set'] ?? []))->save();
            }

            $model = new $config['model'];
            $model->forceFill(($config['create_defaults'] ?? []) + [
                $config['lead_column'] => $lead->getKey(),
                $config['user_column'] => $user->getKey(),
                $config['due_column']  => $due,
                $config['note_column'] => $note,
            ])->save();
            return $model;
        });
    }
}
