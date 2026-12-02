<?php

namespace Hibira\Filament\Tests;

use Asignua\FilamentKanban\Support\Realtime;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Hibira\Filament\LiveKanban;
use Hibira\Filament\LiveTables;
use Hibira\Filament\Presence;
use Hibira\Filament\Tests\Fixtures\Comment;
use Hibira\Filament\Tests\Fixtures\Kanban\AsignBoard;
use Hibira\Filament\Tests\Fixtures\Kanban\FlowforgeBoard;
use Hibira\Filament\Tests\Fixtures\Kanban\MokhoshBoard;
use Hibira\Filament\Tests\Fixtures\Kanban\NotABoard;
use Hibira\Filament\Tests\Fixtures\Post;
use Hibira\Filament\Tests\Fixtures\TaskBoard;
use Hibira\Filament\Tests\Fixtures\User;
use Livewire\Livewire;

require_once __DIR__.'/Fixtures/kanban-stubs.php';

class LiveKanbanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->addNamespace('hibira-test', __DIR__.'/Fixtures/views');
        Realtime::$on = false;
    }

    public function test_boards_of_each_kanban_plugin_are_found()
    {
        $this->assertTrue(LiveKanban::isBoard(new MokhoshBoard));
        $this->assertTrue(LiveKanban::isBoard(new AsignBoard));
        $this->assertTrue(LiveKanban::isBoard(new FlowforgeBoard));
        $this->assertTrue(LiveKanban::isBoard(new TaskBoard));
        $this->assertFalse(LiveKanban::isBoard(new NotABoard));
        $this->assertFalse(LiveKanban::isBoard(null));
    }

    public function test_the_model_of_each_board_is_found()
    {
        $this->assertSame(Post::class, LiveKanban::modelFor(new MokhoshBoard));
        $this->assertSame(Comment::class, LiveKanban::modelFor(new AsignBoard));
        $this->assertSame(Post::class, LiveKanban::modelFor(new FlowforgeBoard));
        $this->assertSame(Post::class, LiveKanban::modelFor(new TaskBoard));
    }

    public function test_boards_that_refresh_themselves_are_left_to_it()
    {
        $this->assertFalse(LiveKanban::refreshesItself(new AsignBoard));

        Realtime::$on = true;

        $this->assertTrue(LiveKanban::refreshesItself(new AsignBoard));
        $this->assertFalse(LiveKanban::refreshesItself(new MokhoshBoard));
    }

    public function test_board_models_are_watched()
    {
        $this->assertContains(Post::class, app(LiveTables::class)->models());
    }

    public function test_a_board_page_gets_live_cards()
    {
        $this->actingAs(User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        Livewire::test(TaskBoard::class)
            ->assertSee('data-hibira-live-kanban', false)
            ->assertSee(Presence::tableChannel('admin', Post::class), false)
            ->assertSee('hibira.admin.page.k', false)
            ->assertSee('Ada', false);
    }

    public function test_other_pages_do_not()
    {
        $this->actingAs(User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'x']));

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        Livewire::test(Dashboard::class)->assertDontSee('data-hibira-live-kanban', false);
    }
}
