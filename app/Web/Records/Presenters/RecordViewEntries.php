<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Domain\Records\Data\RecordViews;
use App\Enums\CrmEntity;
use App\Models\SavedView;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Illuminate\Support\Facades\Lang;

/**
 * What the view switcher offers.
 */
final readonly class RecordViewEntries
{
    public function __construct(private CanonicalRecordUrl $urls) {}

    /**
     * @return array{active: string, hasBoard: bool, entries: list<array{key: string, label: string, created: ?string, layout: string, url: string}>}
     */
    public function of(CrmEntity $entity, Workspace $workspace, RecordViews $views, string $active, string $zone): array
    {
        return [
            'active' => $active,
            'hasBoard' => $views->hasBoard(),
            'entries' => array_map(function (string $key) use ($entity, $workspace, $views, $zone): array {
                $view = $views->find($key);
                $layout = $views->layout($key);

                return [
                    'key' => $key,
                    'label' => $view->name ?? $this->builtInLabel($entity, $key),
                    'created' => $view instanceof SavedView
                        ? trans()->string('filament/panel.tables.views.created_on', ['date' => $view->created_at?->setTimezone($zone)->isoFormat('ll')])
                        : null,
                    'layout' => $layout,
                    'url' => match ($layout) {
                        RecordViews::BOARD => $this->urls->boardPageUrl($entity, $workspace, array_filter(['view' => $view?->getKey()])),
                        RecordViews::CARDS => $this->urls->recordsUrl($entity, $workspace, ['view' => RecordViews::CARDS]),
                        RecordViews::LIST => $this->urls->listPageUrl($entity, $workspace, ['view' => $view?->getKey() ?? SavedView::BUILT_IN_LIST_LINK]),
                    },
                ];
            }, $views->order),
        ];
    }

    private function builtInLabel(CrmEntity $entity, string $key): string
    {
        $board = "filament/pages/boards.view_switcher.{$entity->value}_board";

        return match (true) {
            $key === RecordViews::LIST => trans()->string('filament/panel.tables.views.standard', ['records' => __("{$entity->words()}.plural_label")]),
            $key === RecordViews::BOARD && Lang::has($board) => __($board),
            default => __("filament/pages/boards.view_switcher.{$key}"),
        };
    }
}
