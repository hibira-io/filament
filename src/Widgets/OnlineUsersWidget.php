<?php

namespace Hibira\Filament\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Hibira\Filament\Presence;

/**
 * Everyone who has the panel open right now and the page they are on,
 * kept up to date by the panel's online channel.
 */
class OnlineUsersWidget extends Widget
{
    protected int | string | array $columnSpan = 'full';

    public function getView(): string
    {
        return 'hibira-filament::online-users-widget';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'channel' => Presence::onlineChannel(Filament::getCurrentPanel()?->getId() ?? 'admin'),
            'me' => (string) Filament::auth()->id(),
        ];
    }
}
