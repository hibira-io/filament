<?php

namespace Hibira\Filament\Tables;

use Filament\Tables\Columns\ViewColumn;
use Hibira\Filament\HibiraPlugin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A dot that turns green while the row's user has the panel open, live.
 * Offline users show when they were last seen, if the plugin stores it.
 */
class OnlineColumn extends ViewColumn
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->view('hibira-filament::online-column');
        $this->label(__('hibira-filament::online.column'));
        $this->alignCenter();
    }

    public function getUserId(): string
    {
        $record = $this->getRecord();

        return $record instanceof Model ? (string) $record->getKey() : '';
    }

    public function getLastSeen(): ?string
    {
        $record = $this->getRecord();
        $column = HibiraPlugin::get()->getLastSeenColumn();

        if (! $record instanceof Model || $column === null || blank($record->getAttribute($column))) {
            return null;
        }

        return __('hibira-filament::online.last_seen', [
            'time' => Carbon::parse($record->getAttribute($column))->diffForHumans(),
        ]);
    }
}
