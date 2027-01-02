<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Widgets;

use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Reactive;

final class WeeklyStartsChart extends ChartWidget
{
    // The canvas reads no stylesheet, so these are --color-primary-500 and a gray that shows on a light and a dark card.
    private const string REPLIED_COLOR = '#6f6ff1';

    private const string STARTED_COLOR = '#a1a1aa99';

    /** @var list<array{week: string, started: int, replied: int|null}> the weeks of SequenceReportQuery */
    #[Reactive]
    public array $weeks = [];

    protected ?string $pollingInterval = null;

    public function getHeading(): string
    {
        return __('sequences::insights.chart');
    }

    public function getChartAssistiveContent(): View
    {
        return view('sequences::components.weekly-table', ['weeks' => $this->weeks]);
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return array{datasets: list<array<string, mixed>>, labels: list<string>} */
    protected function getData(): array
    {
        $bars = static fn (string $label, array $counts, string $color): array => [
            'label' => $label, 'data' => $counts, 'backgroundColor' => $color, 'hoverBackgroundColor' => $color, 'borderWidth' => 0, 'borderRadius' => 3, 'maxBarThickness' => 28, 'grouped' => false,
        ];
        $replied = array_column($this->weeks, 'replied');

        return [
            // The first bar is drawn on top, so the people who replied fill part of the bar of everyone who started.
            'datasets' => [
                ...(in_array(null, $replied, true) ? [] : [$bars(__('sequences::insights.chart_replied'), $replied, self::REPLIED_COLOR)]),
                $bars(__('sequences::insights.chart_started'), array_column($this->weeks, 'started'), self::STARTED_COLOR),
            ],
            'labels' => array_map(static fn (array $week): string => Date::parse($week['week'])->translatedFormat(__('formats.php.short_date')), $this->weeks),
        ];
    }

    protected function getOptions(): RawJs
    {
        // Filament sets its text color and the font of the page on the chart, but an axis, the legend and the tooltip read their own.
        return RawJs::make(<<<'JS'
            {
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { reverse: true, labels: { font: ({ chart }) => chart.options.font } },
                    tooltip: {
                        boxPadding: 4,
                        itemSort: (first, second) => second.datasetIndex - first.datasetIndex,
                        titleFont: ({ chart }) => ({ family: chart.options.font.family, weight: 600 }),
                        bodyFont: ({ chart }) => chart.options.font,
                    },
                },
                scales: {
                    x: { ticks: { maxRotation: 0, autoSkipPadding: 8, color: ({ chart }) => chart.options.color, font: ({ chart }) => chart.options.font } },
                    y: { beginAtZero: true, ticks: { precision: 0, maxTicksLimit: 5, color: ({ chart }) => chart.options.color, font: ({ chart }) => chart.options.font } },
                },
            }
            JS);
    }
}
