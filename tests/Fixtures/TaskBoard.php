<?php

namespace Hibira\Filament\Tests\Fixtures;

use Filament\Pages\Page;

/** A board page of the app's own, named to the plugin by getHibiraKanbanModel(). */
class TaskBoard extends Page
{
    public function getView(): string
    {
        return 'hibira-test::task-board';
    }

    public function getHibiraKanbanModel(): string
    {
        return Post::class;
    }
}
