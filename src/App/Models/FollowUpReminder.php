<?php

namespace Lefroy\CallLogger\App\Models;

use Illuminate\Database\Eloquent\Model;

/** A follow-up reminder pushed to a user's phone (FollowUpReminders). */
class FollowUpReminder extends Model
{
    protected $table = 'call_follow_up_reminders';

    protected $fillable = [
        'follow_up_id',
        'employee_id',
        'enquiry_id',
        'due_at',
        'minutes_before',
        'status',
        'error',
    ];

    protected $casts = [
        'due_at' => 'datetime',
    ];
}
