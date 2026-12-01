<?php

namespace Hibira\Filament\Tables;

use Filament\Facades\Filament;
use Filament\Tables\Filters\Filter;
use Hibira\Filament\Presence;
use Illuminate\Database\Eloquent\Builder;

/** Shows only the users who have the panel open right now. */
class OnlineFilter extends Filter
{
    public static function getDefaultName(): ?string
    {
        return 'hibira_online';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('hibira-filament::online.filter'));
        $this->toggle();
        $this->query(function (Builder $query): Builder {
            $ids = Presence::onlineUserIds(Filament::getCurrentPanel()?->getId() ?? 'admin');

            return $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids);
        });
    }
}
