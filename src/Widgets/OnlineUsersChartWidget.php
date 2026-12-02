<?php

namespace Hibira\Filament\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;
use Hibira\Filament\OnlineHistory;
use Illuminate\Contracts\Support\Htmlable;

/** How many people had the panel open over the last day, week or month. */
class OnlineUsersChartWidget extends ChartWidget
{
    public ?string $filter = '24h';

    protected int | string | array $columnSpan = 'full';

    /** @var array{labels: list<string>, data: list<int|null>, peak: int, latest: int|null}|null */
    protected ?array $series = null;

    public function getHeading(): string | Htmlable | null
    {
        return __('hibira-filament::online.history');
    }

    public function getDescription(): string | Htmlable | null
    {
        if (! OnlineHistory::tableExists()) {
            return __('hibira-filament::online.history_missing');
        }

        $series = $this->series();

        if ($series['latest'] === null) {
            return __('hibira-filament::online.history_empty');
        }

        return __('hibira-filament::online.history_peak', ['peak' => $series['peak']]);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getPollingInterval(): ?string
    {
        return '60s';
    }

    protected function getMaxHeight(): ?string
    {
        return '16rem';
    }

    /** @return array<string, string> */
    protected function getFilters(): ?array
    {
        return [
            '24h' => __('hibira-filament::online.range_24h'),
            '7d' => __('hibira-filament::online.range_7d'),
            '30d' => __('hibira-filament::online.range_30d'),
        ];
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $series = $this->series();

        return [
            'datasets' => [[
                'label' => __('hibira-filament::online.history_label'),
                'data' => $series['data'],
                'fill' => true,
                'tension' => 0.3,
                'pointRadius' => 0,
                'spanGaps' => false,
            ]],
            'labels' => $series['labels'],
        ];
    }

    /** @return array<string, mixed> */
    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]],
                'x' => ['ticks' => ['maxTicksLimit' => 8, 'autoSkip' => true]],
            ],
        ];
    }

    public function getColor(): string
    {
        return 'success';
    }

    /** @return array{labels: list<string>, data: list<int|null>, peak: int, latest: int|null} */
    protected function series(): array
    {
        if (! OnlineHistory::tableExists()) {
            return ['labels' => [], 'data' => [], 'peak' => 0, 'latest' => null];
        }

        return $this->series ??= OnlineHistory::series(
            Filament::getCurrentPanel()?->getId() ?? 'admin',
            (string) $this->filter,
        );
    }
}
