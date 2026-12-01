<?php

namespace Hibira\Filament\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Hibira\Filament\Presence;
use Illuminate\Contracts\View\View;

/**
 * Everyone who has the panel open right now and the page they are on,
 * kept up to date by the panel's online channel.
 */
class OnlineUsersWidget extends Widget
{
    protected int | string | array $columnSpan = 'full';

    // Filament 3 keeps the widget's view in a static property and 4 and 5
    // in an instance one, so the view is rendered here instead.
    public function render(): View
    {
        return view('hibira-filament::online-users-widget', $this->getViewData());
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
