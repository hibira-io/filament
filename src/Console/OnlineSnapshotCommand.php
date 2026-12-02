<?php

namespace Hibira\Filament\Console;

use Filament\Facades\Filament;
use Hibira\Filament\HibiraPlugin;
use Hibira\Filament\OnlineHistory;
use Illuminate\Console\Command;
use Throwable;

/** Records how many people have each panel open. Scheduled every five minutes. */
class OnlineSnapshotCommand extends Command
{
    protected $signature = 'hibira:online-snapshot';

    protected $description = 'Record how many people have each Filament panel open, for the online history chart';

    public function handle(): int
    {
        $panels = array_filter(
            Filament::getPanels(),
            fn ($panel): bool => $panel->hasPlugin('hibira') && $panel->getPlugin('hibira') instanceof HibiraPlugin && $panel->getPlugin('hibira')->hasOnlineHistory(),
        );

        if ($panels === []) {
            return self::SUCCESS;
        }

        if (! OnlineHistory::tableExists()) {
            $this->warn('The hibira_online_samples table is missing. Run php artisan migrate.');

            return self::FAILURE;
        }

        foreach ($panels as $panel) {
            try {
                $count = OnlineHistory::currentCount($panel->getId());
            } catch (Throwable $e) {
                $this->warn("{$panel->getId()}: couldn't reach Hibira ({$e->getMessage()})");

                continue;
            }

            OnlineHistory::record($panel->getId(), $count);
            OnlineHistory::prune($panel->getId(), $panel->getPlugin('hibira')->getOnlineHistoryDays());
            $this->line("{$panel->getId()}: {$count} online");
        }

        return self::SUCCESS;
    }
}
