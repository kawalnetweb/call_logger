<?php

namespace Netweb\CallLogger\App\Console;

use Illuminate\Console\Command;
use Netweb\CallLogger\App\Models\CallLog;
use Netweb\CallLogger\App\Models\CallLoggerSetting;
use Netweb\CallLogger\App\Services\RecordingStorage;
use Netweb\CallLogger\App\Services\Tenancy;

/**
 * Plan C10: delete recordings older than the retention period (setting
 * retention_months, 0 = keep forever). Call details are kept; only the audio
 * file goes, and the call shows "Recording deleted" in the CRM.
 */
class PurgeRecordingsCommand extends Command
{
    protected $signature = 'call-logger:purge-recordings {--dry-run : List what would be deleted}';

    protected $description = 'Delete call recordings older than the retention period (also runs daily)';

    public function handle(): int
    {
        Tenancy::each(fn(?string $tenant) => $this->purge($tenant === null ? '' : "[{$tenant}] "));
        return self::SUCCESS;
    }

    /** One database: each tenant has its own retention setting. */
    protected function purge(string $prefix): void
    {
        $months = (int) (CallLoggerSetting::allSettings()['retention_months'] ?? 0);
        if ($months <= 0) {
            $this->info("{$prefix}Retention is off (retention_months = 0); nothing deleted.");
            return;
        }

        $cutoff = now()->subMonths($months);
        $disk = RecordingStorage::disk();
        $deleted = 0;

        CallLog::query()
            ->where('recording_status', 'uploaded')
            ->whereNotNull('recording_path')
            ->where('started_at', '<', $cutoff)
            ->chunkById(500, function ($calls) use ($disk, &$deleted) {
                foreach ($calls as $call) {
                    if ($this->option('dry-run')) {
                        $this->line("Would delete {$call->recording_path}");
                        continue;
                    }
                    $disk->delete($call->recording_path);
                    $call->update(['recording_path' => null]);
                    $deleted++;
                }
            });

        $this->info($prefix . ($this->option('dry-run')
            ? "Dry run: recordings before {$cutoff->toDateString()} listed above."
            : "Deleted {$deleted} recordings from before {$cutoff->toDateString()}."));
    }
}
