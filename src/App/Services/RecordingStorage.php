<?php

namespace Netweb\CallLogger\App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Netweb\CallLogger\App\Models\CallLog;

class RecordingStorage
{
    public static function disk()
    {
        return Storage::disk(config('call-logger.recording_disk') ?: config('filesystems.default'));
    }

    /**
     * Store a recording privately as call-recordings/{tenant or client}/{Y/m}/{call}_{random}.{ext}
     * and return its path.
     */
    public static function store(CallLog $call, UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'm4a');
        $dir = trim(config('call-logger.recording_path'), '/') . '/'
            . (Tenancy::current() ?? ($call->client_id ?: 0)) . '/' . $call->started_at->format('Y/m');
        $name = $call->id . '_' . Str::random(16) . '.' . $ext;

        $path = static::disk()->putFileAs($dir, $file, $name, ['visibility' => 'private']);
        if (!$path) {
            throw new \RuntimeException('Recording could not be stored');
        }
        return $path;
    }
}
