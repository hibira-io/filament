<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Hibira\Filament\Presence;
use Hibira\Filament\Tables\OnlineColumn;
use Hibira\Filament\Tables\OnlineFilter;
use Hibira\Filament\Tests\Fixtures\User;
use Hibira\Filament\Widgets\OnlineUsersWidget;
use Hibira\Laravel\Events\WebhookReceived;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Livewire\Livewire;
use Mockery;
use Pusher\Pusher;

class OnlineUsersTest extends TestCase
{
    protected User $ada;

    protected User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ada = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']);
        $this->bob = User::create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);
    }

    protected function hibiraLists(array $ids): void
    {
        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('get')
            ->with('/channels/presence-hibira.admin.online/users', [], true)
            ->andReturn(['users' => array_map(fn ($id) => ['id' => (string) $id], $ids)]);
        $this->app->instance('hibira', $hibira);
    }

    public function test_the_top_bar_shows_who_is_online()
    {
        $this->actingAs($this->ada);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('data-hibira-online-users', false)
            ->assertSee("'hibira.admin.online'", false)
            ->assertSee("Who's online");
    }

    public function test_the_widget_is_on_the_dashboard()
    {
        $this->assertContains(OnlineUsersWidget::class, Filament::getPanel('admin')->getWidgets());

        $this->actingAs($this->ada);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(OnlineUsersWidget::class)
            ->assertSee('data-hibira-online-widget', false)
            ->assertSee("'hibira.admin.online'", false);
    }

    public function test_panel_users_may_join_the_online_channel()
    {
        $this->assertTrue(Broadcast::driver()->getChannels()->has('hibira.{panel}.online'));
        $this->assertSame(
            ['id' => $this->ada->getKey(), 'name' => 'Ada'],
            array_intersect_key(Presence::member('admin', $this->ada), ['id' => 1, 'name' => 1]),
        );
        $this->assertSame('hibira.admin.online', Presence::onlineChannel('admin'));
    }

    public function test_leaving_stores_when_the_user_was_last_seen()
    {
        $at = Carbon::parse('2026-12-01 09:30:00');

        event(new WebhookReceived('member_removed', 'presence-hibira.admin.online', [
            'channel' => 'presence-hibira.admin.online',
            'user_id' => (string) $this->ada->getKey(),
        ], $at->getTimestamp() * 1000));

        $this->assertSame($at->getTimestamp(), Carbon::parse($this->ada->fresh()->last_seen_at)->getTimestamp());
        $this->assertNull($this->bob->fresh()->last_seen_at);
    }

    public function test_other_channels_and_events_leave_last_seen_alone()
    {
        event(new WebhookReceived('member_removed', 'presence-hibira.admin.page.abc', ['user_id' => (string) $this->ada->getKey()], 1000));
        event(new WebhookReceived('member_added', 'presence-hibira.admin.online', ['user_id' => (string) $this->ada->getKey()], 1000));

        $this->assertNull($this->ada->fresh()->last_seen_at);
    }

    public function test_the_filter_keeps_only_online_users()
    {
        $this->hibiraLists([$this->bob->getKey()]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $filter = OnlineFilter::make();
        $query = User::query();
        $filter->apply($query, ['isActive' => true]);

        $this->assertSame('hibira_online', $filter->getName());
        $this->assertSame(['Bob'], $query->pluck('name')->all());
    }

    public function test_the_filter_shows_nobody_when_hibira_cannot_be_reached()
    {
        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('get')->andThrow(new \RuntimeException('down'));
        $this->app->instance('hibira', $hibira);

        $this->assertSame([], Presence::onlineUserIds('admin'));
    }

    public function test_the_column_knows_the_user_and_when_they_were_last_seen()
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->bob->forceFill(['last_seen_at' => now()->subMinutes(5)])->save();

        $column = OnlineColumn::make('online')->record($this->bob);

        $this->assertSame((string) $this->bob->getKey(), $column->getUserId());
        $this->assertSame('Last seen 5 minutes ago', $column->getLastSeen());
        $this->assertNull(OnlineColumn::make('online')->record($this->ada)->getLastSeen());
    }
}
