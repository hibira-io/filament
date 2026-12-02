<?php

// Stand-ins for the classes of the calendar, comment, job monitor and
// impersonation plugins, which are not installed here.

namespace Saade\FilamentFullCalendar\Widgets {
    use Livewire\Component;

    class FullCalendarWidget extends Component
    {
        public $model = null;

        public function getModel(): ?string
        {
            return $this->model;
        }

        public function refreshRecords(): void
        {
            $this->dispatch('filament-fullcalendar--refresh');
        }

        public function render()
        {
            return '<div class="filament-fullcalendar"><div wire:ignore></div></div>';
        }
    }
}

namespace Guava\Calendar\Contracts {
    interface HasCalendar {}
}

namespace Kirschbaum\Commentions {
    use Illuminate\Database\Eloquent\Model;

    class Comment extends Model
    {
        protected $table = 'commentions';

        protected $guarded = [];
    }

    class CommentReaction extends Model
    {
        protected $table = 'commentions_reactions';

        protected $guarded = [];

        public function comment()
        {
            return $this->belongsTo(Comment::class);
        }
    }
}

namespace Kirschbaum\Commentions\Livewire {
    use Illuminate\Database\Eloquent\Model;
    use Livewire\Component;

    class Comments extends Component
    {
        public Model $record;

        public function save(): void {}

        public function render()
        {
            return '<div class="comments"><div role="form"><div contenteditable="true"></div></div></div>';
        }
    }
}

namespace Croustibat\FilamentJobsMonitor\Models {
    use Illuminate\Database\Eloquent\Model;

    class QueueMonitor extends Model
    {
        protected $table = 'queue_monitors';

        protected $guarded = [];
    }
}

namespace STS\FilamentImpersonate\Actions {
    class Impersonate extends \Filament\Actions\Action
    {
        public static function getDefaultName(): ?string
        {
            return 'impersonate';
        }
    }
}

namespace STS\FilamentImpersonate\Events {
    class EnterImpersonation
    {
        public function __construct(public $impersonator, public $impersonated) {}
    }
}

namespace Hibira\Filament\Tests\Fixtures\Live {
    use Guava\Calendar\Contracts\HasCalendar;
    use Hibira\Filament\Tests\Fixtures\Post;
    use Livewire\Component;

    class EventsCalendar extends \Saade\FilamentFullCalendar\Widgets\FullCalendarWidget
    {
        public $model = Post::class;
    }

    class GuavaCalendar extends Component implements HasCalendar
    {
        public function render()
        {
            return '<div class="ec"></div>';
        }
    }

    class PlainWidget extends Component
    {
        public function render()
        {
            return '<div>Plain</div>';
        }
    }
}
