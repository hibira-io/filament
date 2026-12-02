<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Hibira\Filament\OnlineHistory;
use Hibira\Filament\Tests\Fixtures\User;
use Hibira\Filament\Widgets\OnlineUsersChartWidget;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Mockery;
use Pusher\Pusher;

class OnlineHistoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require __DIR__.'/../database/migrations/2026_12_02_000000_create_hibira_online_samples_table.php')->up();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:10:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_chart_takes_the_peak_of_each_bucket_and_leaves_gaps()
    {
        OnlineHistory::record('admin', 3, now()->subMinutes(5));
        OnlineHistory::record('admin', 7, now()->subMinutes(2));
        OnlineHistory::record('admin', 2, now()->subHours(2));
        OnlineHistory::record('other', 99, now()->subMinutes(2));
        OnlineHistory::record('admin', 50, now()->subDays(2));

        $series = OnlineHistory::series('admin', '24h');

        $this->assertCount(48, $series['data']);
        $this->assertSame(7, $series['data'][47]);
        $this->assertSame('10:00', $series['labels'][47]);
        $this->assertSame(2, $series['data'][43]);
        $this->assertNull($series['data'][44]);
        $this->assertSame(7, $series['peak']);
        $this->assertSame(7, $series['latest']);

        $this->assertSame(50, OnlineHistory::series('admin', '7d')['peak']);
    }

    public function test_the_snapshot_command_records_each_panel_and_prunes_old_samples()
    {
        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('get')
            ->with('/channels/presence-hibira.admin.online', ['info' => 'user_count'], true)
            ->andReturn(['occupied' => true, 'user_count' => 4]);
        $this->app->instance('hibira', $hibira);

        OnlineHistory::record('admin', 1, now()->subDays(91));

        $this->artisan('hibira:online-snapshot')->expectsOutput('admin: 4 online')->assertExitCode(0);

        $this->assertSame([4], DB::table('hibira_online_samples')->where('panel', 'admin')->pluck('count')->map(fn ($c) => (int) $c)->all());
    }

    public function test_an_empty_channel_counts_as_nobody()
    {
        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('get')->andReturn(['occupied' => false]);
        $this->app->instance('hibira', $hibira);

        $this->assertSame(0, OnlineHistory::currentCount('admin'));
    }

    public function test_the_snapshot_runs_every_five_minutes()
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'hibira:online-snapshot'));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
    }

    public function test_the_chart_widget_shows_the_peak()
    {
        OnlineHistory::record('admin', 6, now()->subMinutes(3));
        $this->actingAs(User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->assertContains(OnlineUsersChartWidget::class, Filament::getPanel('admin')->getWidgets());

        Livewire::test(OnlineUsersChartWidget::class)
            ->assertSee('Online over time')
            ->assertSee('Peak: 6 online')
            ->set('filter', '30d')
            ->assertSee('Peak: 6 online');
    }
}
