<?php

namespace Lefroy\CallLogger\App\Models;

use Illuminate\Database\Eloquent\Model;

class CallDevice extends Model
{
    protected $fillable = [
        'employee_id',
        'client_id',
        'branch_id',
        'install_id',
        'token_id',
        'push_token',
        'brand',
        'model',
        'android_version',
        'app_version',
        'permissions',
        'sync_settings',
        'pending_count',
        'last_seen_at',
        'last_call_at',
        'is_active',
    ];

    protected $casts = [
        'permissions'  => 'array',
        'sync_settings' => 'array',
        'is_active'    => 'boolean',
        'last_seen_at' => 'datetime',
        'last_call_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(config('call-logger.user_model'), 'employee_id');
    }

    public function calls()
    {
        return $this->hasMany(CallLog::class);
    }
}
