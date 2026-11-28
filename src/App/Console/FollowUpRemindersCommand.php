<?php

namespace Lefroy\CallLogger\App\Console;

use Illuminate\Console\Command;
use Lefroy\CallLogger\App\Services\FollowUpReminders;
use Lefroy\CallLogger\App\Services\Tenancy;

/** Pushes due follow-up reminders to phones (runs every minute; see FollowUpReminders). */
class FollowUpRemindersCommand extends Command
{
    protected $signature = 'call-logger:follow-up-reminders';

    protected $description = 'Send due follow-up reminders to counsellors\' phones (also runs every minute)';

    public function handle(): int
    {
        if (!FollowUpReminders::enabled()) {
            $this->info('Follow-up reminders are off (call-logger.follow_ups.model is not set).');
            return self::SUCCESS;
        }

        Tenancy::each(function (?string $tenant) {
            $counts = FollowUpReminders::sendDue();
            $this->info(($tenant === null ? '' : "[{$tenant}] ") . ($counts
                ? collect($counts)->map(fn($n, $status) => "{$status}: {$n}")->implode(', ')
                : 'No reminders due.'));
        });
        return self::SUCCESS;
    }
}
