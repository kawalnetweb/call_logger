<?php

namespace Netweb\CallLogger\App\Console;

use Illuminate\Console\Command;
use Netweb\CallLogger\App\Services\LeadPhoneIndex;
use Netweb\CallLogger\App\Services\Tenancy;

class IndexLeadsCommand extends Command
{
    protected $signature = 'call-logger:index-leads';

    protected $description = 'Rebuild the phone index used to match calls to leads (also runs daily)';

    public function handle(): int
    {
        Tenancy::each(function (?string $tenant) {
            $prefix = $tenant === null ? '' : "[{$tenant}] ";
            $count = LeadPhoneIndex::rebuild(fn($n) => $this->output->write("\r{$prefix}Indexed {$n} leads"));
            $this->newLine();
            $this->info("{$prefix}Done: {$count} leads with a usable phone number.");
        });
        return self::SUCCESS;
    }
}
