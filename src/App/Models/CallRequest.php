<?php

namespace Lefroy\CallLogger\App\Models;

use Illuminate\Database\Eloquent\Model;

/** One "Call" click in the CRM (click-to-call). */
class CallRequest extends Model
{
    protected $fillable = [
        'client_id',
        'employee_id',
        'enquiry_id',
        'call_device_id',
        'phone',
        'phone_last10',
        'status',
        'call_log_id',
        'error',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function device()
    {
        return $this->belongsTo(CallDevice::class, 'call_device_id');
    }

    public function enquiry()
    {
        return $this->belongsTo(config('call-logger.lead.model'), 'enquiry_id');
    }

    /** Requests a new call from the phone can still be linked to. */
    public function scopeOpen($query)
    {
        return $query->whereIn('status', ['pending', 'sent', 'dialed'])->where('expires_at', '>', now());
    }
}
