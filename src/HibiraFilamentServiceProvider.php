<?php

namespace Hibira\Filament;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class HibiraFilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/hibira-filament.php', 'hibira-filament');

        $this->app->singleton(LiveTables::class);
        $this->app->singleton(JobProgress::class);
        $this->app->singleton(LiveRecords::class);
        $this->app->singleton(LiveNotifications::class);
        $this->app->singleton(LiveCalendar::class);
        $this->app->singleton(LiveComments::class);
        $this->app->singleton(LiveJobs::class);
        $this->app->singleton(ComponentHooks::class);
        $this->app->singleton(ImpersonationApprovals::class);
    }

    public function boot(): void
    {
        LiveRecords::handleRefreshCalls();

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hibira-filament');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'hibira-filament');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // The command does nothing unless a panel turns the history on.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('hibira:online-snapshot')->everyFiveMinutes()->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([Console\FilamentCommand::class, Console\OnlineSnapshotCommand::class]);

            $this->publishes([
                __DIR__.'/../config/hibira-filament.php' => $this->app->configPath('hibira-filament.php'),
            ], 'hibira-filament-config');

            $this->publishes([
                __DIR__.'/../resources/lang' => $this->app->langPath('vendor/hibira-filament'),
            ], 'hibira-filament-translations');
        }
    }
}
