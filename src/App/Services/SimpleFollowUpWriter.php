<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Netweb\CallLogger\Contracts\FollowUpWriter;
use RuntimeException;

/**
 * Default writer: inserts the mapped columns plus follow_ups.create_defaults, and
 * marks the answered follow-up completed with follow_ups.complete_set (and
 * done_column = now, call_attended_column = the answer). It cannot close
 * enquiries; hosts with more rules name their own writer.
 */
class SimpleFollowUpWriter implements FollowUpWriter
{
    public function create(Model $user, Model $lead, FollowUpInput $input, ?Model $completes): Model
    {
        $config = config('call-logger.follow_ups');
        if ($input->closeEnquiry || !$input->due) {
            throw new RuntimeException('Closing enquiries from the app is not set up on this CRM.');
        }

        return DB::transaction(function () use ($config, $user, $lead, $input, $completes) {
            if ($completes) {
                $done = !empty($config['done_column']) ? [$config['done_column'] => now()] : [];
                if (!empty($config['call_attended_column']) && $input->callAttended !== null) {
                    $done[$config['call_attended_column']] = $input->callAttended ? 1 : 0;
                }
                $completes->forceFill($done + ($config['complete_set'] ?? []))->save();
            }

            $model = new $config['model'];
            $model->forceFill(($config['create_defaults'] ?? []) + [
                $config['lead_column'] => $lead->getKey(),
                $config['user_column'] => $user->getKey(),
                $config['due_column']  => $input->due,
                $config['note_column'] => $input->note,
            ])->save();
            return $model;
        });
    }

    public function canClose(Model $lead): bool
    {
        return false;
    }
}
