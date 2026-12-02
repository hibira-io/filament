<?php

namespace Hibira\Filament\Tests;

use Filament\Facades\Filament;
use Hibira\Filament\LiveCalendar;
use Hibira\Filament\Tests\Fixtures\Live\EventsCalendar;
use Hibira\Filament\Tests\Fixtures\Live\GuavaCalendar;
use Hibira\Filament\Tests\Fixtures\Live\PlainWidget;
use Hibira\Filament\Tests\Fixtures\Post;
use Hibira\Filament\Tests\Fixtures\User;
use Livewire\Livewire;
use Mockery;
use Pusher\Pusher;

class LiveCalendarTest extends TestCase
{
    /** @var list<array{0: mixed, 1: string, 2: array}> */
    protected array $triggered = [];

    protected function setUp(): void
    {
        parent::setUp();

        $hibira = Mockery::mock(Pusher::class);
        $hibira->shouldReceive('trigger')->andReturnUsing(function ($channels, $event, $data) {
            $this->triggered[] = [$channels, $event, $data];

            return true;
        });
        $this->app->instance('hibira', $hibira);
    }

    protected function signIn(): User
    {
        $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']);
        $this->actingAs($user);

        Filament::setCurrentPanel(Filament::getPanel('ops'));
        Filament::bootCurrentPanel();

        return $user;
    }

    public function test_calendars_of_each_plugin_are_found()
    {
        $this->assertTrue(LiveCalendar::isCalendar(new EventsCalendar));
        $this->assertTrue(LiveCalendar::isCalendar(new GuavaCalendar));
        $this->assertFalse(LiveCalendar::isCalendar(new PlainWidget));
        $this->assertFalse(LiveCalendar::isCalendar(null));
    }

    public function test_the_models_of_a_calendar_are_found_when_it_names_them()
    {
        $this->assertSame([Post::class], LiveCalendar::modelsFor(new EventsCalendar));
        $this->assertSame([], LiveCalendar::modelsFor(new GuavaCalendar));
        $this->assertSame('refreshRecords', LiveCalendar::refreshMethod(new EventsCalendar));
        $this->assertNull(LiveCalendar::refreshMethod(new GuavaCalendar));
    }

    public function test_a_calendar_widget_gets_live_events()
    {
        $this->signIn();

        Livewire::test(EventsCalendar::class)
            ->assertSee('data-hibira-live-calendar', false)
            ->assertSee(LiveCalendar::channel('ops'), false)
            ->assertSee(LiveCalendar::modelKey(Post::class), false)
            ->assertSee('hibira.ops.page.c', false)
            ->assertSee('refreshRecords', false);

        Livewire::test(PlainWidget::class)->assertDontSee('data-hibira-live-calendar', false);
    }

    public function test_the_markup_goes_inside_the_root_element()
    {
        $this->signIn();

        $html = Livewire::test(GuavaCalendar::class)->html();

        $this->assertMatchesRegularExpression('/data-hibira-live-calendar.*<\/div>\s*$/s', $html);
        $this->assertStringStartsWith('<div', trim($html));
    }

    public function test_changed_events_are_sent_once_with_who_changed_them()
    {
        $this->signIn();
        app(LiveCalendar::class)->flush();
        $this->triggered = [];

        $post = Post::create(['title' => 'Team sync']);
        $post->update(['title' => 'Team sync (moved)']);

        $this->assertSame([], $this->triggered, 'nothing is sent before the request ends');

        app(LiveCalendar::class)->flush();

        $this->assertCount(1, $this->triggered);
        [$channel, $event, $data] = $this->triggered[0];
        $this->assertSame('private-'.LiveCalendar::channel('ops'), $channel);
        $this->assertSame(LiveCalendar::EVENT, $event);
        $this->assertSame([LiveCalendar::modelKey(Post::class)], $data['models']);
        $this->assertSame('Ada', $data['by']['name']);
    }

    public function test_calendar_models_are_watched()
    {
        $this->assertSame([Post::class], app(LiveCalendar::class)->models());
    }
}
