<?php

namespace Lefroy\CallLogger\App\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Lefroy\CallLogger\App\Services\Tenancy;

/**
 * Runs the package's migrations in every tenant database (config
 * call-logger.tenancy.resolver), or once with a single database. Hosts with one
 * database per tenant set load_migrations false, so a plain `migrate` does not
 * create these tables in the central database.
 */
class MigrateCommand extends Command
{
    protected $signature = 'call-logger:migrate
        {--rollback : Roll back the last batch of package migrations instead}
        {--tenant= : Only this tenant}';

    protected $description = 'Run the call-logger migrations in every tenant database';

    public function handle(): int
    {
        $only = $this->option('tenant');
        Tenancy::each(function (?string $tenant) {
            $this->info($tenant === null ? 'Database: ' . DB::getDefaultConnection() : "Tenant: {$tenant}");
            // `migrate --force` creates a missing MySQL database; a tenant without one is skipped instead.
            try {
                DB::connection()->getPdo();
            } catch (\Throwable $e) {
                $this->warn('  Skipped: database ' . DB::connection()->getDatabaseName() . ' is not reachable (' . $e->getMessage() . ')');
                return;
            }
            $this->call($this->option('rollback') ? 'migrate:rollback' : 'migrate', [
                '--path'     => realpath(__DIR__ . '/../../database/migrations'),
                '--realpath' => true,
                '--database' => DB::getDefaultConnection(),
                '--force'    => true,
            ]);
        }, $only === null ? null : [$only]);
        return self::SUCCESS;
    }
}
