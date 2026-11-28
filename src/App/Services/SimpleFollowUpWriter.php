<?php

namespace Lefroy\CallLogger\App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lefroy\CallLogger\Contracts\FollowUpWriter;

/**
 * Default writer, config only: the form is follow_ups.form.fields; saving
 * inserts a row with the note (field `note`) and due time (field `due_at`) in
 * their mapped columns, other fields through follow_ups.form.columns
 * (field key => column), plus follow_ups.create_defaults. The answered follow-up
 * gets done_column = now plus complete_set. Hosts with more rules name their own writer.
 */
class SimpleFollowUpWriter implements FollowUpWriter
{
    public function form(Model $lead, ?Model $completes): array
    {
        return config('call-logger.follow_ups.form.fields', []);
    }

    public function create(Model $user, Model $lead, array $values, ?Model $completes): Model
    {
        $config = config('call-logger.follow_ups');
        $columns = ['note' => $config['note_column'], 'due_at' => $config['due_column']] + ($config['form']['columns'] ?? []);

        return DB::transaction(function () use ($config, $columns, $user, $lead, $values, $completes) {
            if ($completes) {
                $done = !empty($config['done_column']) ? [$config['done_column'] => now()] : [];
                $completes->forceFill($done + ($config['complete_set'] ?? []))->save();
            }

            $row = [];
            foreach ($values as $key => $value) {
                if (isset($columns[$key])) {
                    $row[$columns[$key]] = $key === 'due_at' ? Carbon::parse($value)->setTimezone(config('app.timezone')) : $value;
                }
            }
            $model = new $config['model'];
            $model->forceFill(($config['create_defaults'] ?? []) + $row + [
                $config['lead_column'] => $lead->getKey(),
                $config['user_column'] => $user->getKey(),
            ])->save();
            return $model;
        });
    }
}
