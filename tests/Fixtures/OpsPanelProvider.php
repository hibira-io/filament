<?php

namespace Hibira\Filament\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Hibira\Filament\HibiraPlugin;
use Illuminate\Session\Middleware\StartSession;

/** A second panel with the calendar, comment, job and impersonation features. */
class OpsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ops')
            ->path('ops')
            ->pages([Dashboard::class])
            ->plugin(HibiraPlugin::make()
                ->databaseNotifications()
                ->liveCalendar(models: [Post::class])
                ->liveComments()
                ->liveJobs(notify: fn () => User::where('email', 'ops@example.com')->get())
                ->impersonationApprovals(approvers: ['lee@example.com'], expiresInMinutes: 20))
            ->middleware([StartSession::class])
            ->authMiddleware([Authenticate::class]);
    }
}
