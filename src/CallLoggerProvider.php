<?php

namespace Netweb\CallLogger;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Netweb\CallLogger\App\Console\FollowUpRemindersCommand;
use Netweb\CallLogger\App\Console\IndexLeadsCommand;
use Netweb\CallLogger\App\Console\MigrateCommand;
use Netweb\CallLogger\App\Console\PurgeRecordingsCommand;
use Netweb\CallLogger\App\Http\Middleware\CallLoggerAuth;
use Netweb\CallLogger\App\Models\CallLog;
use Netweb\CallLogger\App\Services\CallVisibility;
use Netweb\CallLogger\App\Services\ClientAccess;
use Netweb\CallLogger\App\Services\FollowUpReminders;
use Netweb\CallLogger\App\Services\LeadPhoneIndex;

class CallLoggerProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . "/config/call-logger.php", 'call-logger');

        // One resolver per process, so the tenant it switched to is remembered.
        if ($resolver = config('call-logger.tenancy.resolver')) {
            $this->app->singleton($resolver);
        }
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::aliasMiddleware('call-logger.auth', CallLoggerAuth::class);

        RateLimiter::for('call-logger-login', fn(Request $request) => Limit::perMinute(config('call-logger.rate_limits.login', 5))
            ->by(strtolower(trim((string) $request->input('email'))) . '|' . $request->ip()));

        // Throttle runs before auth, so key by the bearer token rather than the (not yet resolved) user.
        // The per-IP cap stops made-up tokens each getting a fresh bucket; it is high enough for
        // a whole office of phones on one connection.
        RateLimiter::for('call-logger-api', fn(Request $request) => [
            Limit::perMinute(config('call-logger.rate_limits.api', 120))
                ->by($request->bearerToken() ? 'token:' . sha1($request->bearerToken()) : 'ip:' . $request->ip()),
            Limit::perMinute(config('call-logger.rate_limits.api_per_ip', 1200))->by('ip-total:' . $request->ip()),
        ]);

        $this->loadRoutesFrom(__DIR__ . "/routes/api.php");
        $this->loadRoutesFrom(__DIR__ . "/routes/web.php");
        $this->loadViewsFrom(__DIR__ . "/views", 'call-logger');

        // One database per tenant: tables go into each tenant database through
        // call-logger:migrate, not into the central database with a plain `migrate`.
        if (config('call-logger.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__ . "/database/migrations");
        }

        $leadModel = config('call-logger.lead.model');
        if ($leadModel && class_exists($leadModel)) {
            // $lead->callLogs on the host's lead model, without editing it.
            $leadModel::resolveRelationUsing('callLogs', fn($lead) => $lead->hasMany(CallLog::class, 'enquiry_id'));

            // Phone index for matching calls to leads (LeadPhoneIndex).
            $leadModel::saved(fn($lead) => LeadPhoneIndex::sync($lead));
            $leadModel::deleted(fn($lead) => LeadPhoneIndex::forget($lead));
            if (method_exists($leadModel, 'restored')) {
                $leadModel::restored(fn($lead) => LeadPhoneIndex::sync($lead));
            }
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                IndexLeadsCommand::class,
                PurgeRecordingsCommand::class,
                FollowUpRemindersCommand::class,
                MigrateCommand::class,
            ]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // Catches lead phone changes made without model events (bulk updates, imports).
            $schedule->command('call-logger:index-leads')->dailyAt('02:30')->withoutOverlapping();
            $schedule->command('call-logger:purge-recordings')->dailyAt('03:00')->withoutOverlapping();
            if (FollowUpReminders::enabled()) {
                $schedule->command('call-logger:follow-up-reminders')->everyMinute()->withoutOverlapping();
            }
        });

        // Data for the lead page's Call History tab. Nav and pane both need it, so it
        // is loaded once per lead per request. The cache lives on the request, not in
        // this closure: under Octane the closure outlives requests and users.
        View::composer(['call-logger::partials.lead-tab-nav', 'call-logger::partials.lead-tab-pane'], function ($view) {
            $user = auth()->guard(config('call-logger.connect_page.guard'))->user();
            $leadId = ($view->getData()['lead'] ?? null)?->getKey();
            $enabled = $user && $leadId && Route::has('call-logger.calls') && ClientAccess::allowed($user);

            $calls = collect();
            if ($enabled) {
                $attributes = request()->attributes;
                $cache = $attributes->get('call-logger.lead-calls', []);
                $key = $user->getKey() . ':' . $leadId;
                if (!array_key_exists($key, $cache)) {
                    $cache[$key] = CallVisibility::forLead($user, $leadId);
                    $attributes->set('call-logger.lead-calls', $cache);
                }
                $calls = $cache[$key];
            }

            $view->with([
                'callTracking' => $enabled,
                'leadCalls'    => $calls,
                'seesAll'      => $enabled && CallVisibility::seesAll($user),
            ]);
        });

        $this->publishes([
            __DIR__ . "/config/call-logger.php" => config_path('call-logger.php'),
        ], 'call-logger-config');
    }
}
