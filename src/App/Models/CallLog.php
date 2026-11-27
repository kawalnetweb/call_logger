<?php

namespace Netweb\CallLogger\App\Models;

use Illuminate\Database\Eloquent\Model;

class CallLog extends Model
{
    protected $fillable = [
        'call_device_id',
        'employee_id',
        'client_id',
        'branch_id',
        'device_call_id',
        'phone_raw',
        'phone',
        'phone_last10',
        'type',
        'started_at',
        'duration',
        'sim_slot',
        'enquiry_id',
        'match_type',
        'recording_status',
        'recording_path',
        'recording_name',
        'recording_size',
        'recording_duration',
        'recording_match_score',
        'note',
    ];

    protected $casts = [
        'started_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(CallDevice::class, 'call_device_id');
    }

    public function employee()
    {
        return $this->belongsTo(config('call-logger.user_model'), 'employee_id');
    }

    public function enquiry()
    {
        return $this->belongsTo(config('call-logger.lead.model'), 'enquiry_id');
    }
}
