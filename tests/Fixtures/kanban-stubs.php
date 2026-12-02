<?php

// Stand-ins for the classes of the Kanban plugins, which are not installed here.

namespace Mokhosh\FilamentKanban\Pages {
    class KanbanBoard
    {
        protected static string $model;
    }
}

namespace Asignua\FilamentKanban\Concerns {
    trait InteractsWithKanban
    {
        protected static string $model;

        protected static function kanbanModel(): string
        {
            return static::$model;
        }
    }
}

namespace Asignua\FilamentKanban\Support {
    class Realtime
    {
        public static bool $on = false;

        public static function enabled(): bool
        {
            return static::$on;
        }
    }
}

namespace Relaticle\Flowforge\Contracts {
    interface HasBoard
    {
        public function getBoard();
    }
}

namespace Hibira\Filament\Tests\Fixtures\Kanban {
    use Hibira\Filament\Tests\Fixtures\Comment;
    use Hibira\Filament\Tests\Fixtures\Post;

    class MokhoshBoard extends \Mokhosh\FilamentKanban\Pages\KanbanBoard
    {
        protected static string $model = Post::class;
    }

    class AsignBoard
    {
        use \Asignua\FilamentKanban\Concerns\InteractsWithKanban;

        protected static function kanbanModel(): string
        {
            return Comment::class;
        }
    }

    class FlowforgeBoard implements \Relaticle\Flowforge\Contracts\HasBoard
    {
        public function getBoard()
        {
            return new class
            {
                public function getQuery()
                {
                    return Post::query();
                }
            };
        }
    }

    class NotABoard
    {
        protected static string $model = Post::class;
    }
}
