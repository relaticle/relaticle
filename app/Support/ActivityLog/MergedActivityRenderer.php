<?php

declare(strict_types=1);

namespace App\Support\ActivityLog;

use App\Enums\CreationSource;
use App\Models\ActivityLog\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Relaticle\ActivityLog\Contracts\TimelineRenderer;
use Relaticle\ActivityLog\Support\ActivityLogOperation;
use Relaticle\ActivityLog\Support\ActivityLogSummary;
use Relaticle\ActivityLog\Timeline\TimelineEntry;

/**
 * Renders one same-save group (native column changes and custom-attribute changes
 * that shared a `batch_uuid`) as a single timeline entry. The package's
 * batch-merge unions every grouped row's payload into `$entry->properties`, so
 * both the native `attributes`/`old` maps and the `custom_attribute_changes` list
 * arrive here together.
 */
final readonly class MergedActivityRenderer implements TimelineRenderer
{
    public function render(TimelineEntry $entry): View
    {
        $summary = ActivityLogSummary::from($entry);

        $importFile = $entry->properties['import_file'] ?? null;
        $source = Activity::sourceFrom($entry->properties);

        return view('activity-log.merged-activity', [
            'entry' => $entry,
            'summary' => $summary,
            'actor' => in_array($source, [CreationSource::ENRICHMENT, CreationSource::AI], true) ? $source->getLabel() : $summary->causerName,
            'outcome' => $this->outcome($summary, $entry),
            'rows' => $this->rows($entry, $summary),
            'importFile' => is_string($importFile) ? $importFile : null,
            'viaSource' => $this->viaSource($source),
        ]);
    }

    private function outcome(ActivityLogSummary $summary, TimelineEntry $entry): ?string
    {
        if (! $summary->operation instanceof ActivityLogOperation) {
            return __('workspaces.activity.outcome.other', ['subject' => $this->subjectName($entry)]);
        }

        if (in_array($summary->operation, [ActivityLogOperation::Created, ActivityLogOperation::Deleted, ActivityLogOperation::Restored], true)) {
            return __("workspaces.activity.outcome.{$summary->operation->value}", ['subject' => $this->subjectName($entry)]);
        }

        return null;
    }

    private function subjectName(TimelineEntry $entry): string
    {
        $subject = $entry->subject;
        $name = $subject?->getAttribute('name');

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $noun = $subject instanceof Model ? 'workspaces.activity.subjects.'.Str::snake(class_basename($subject)) : null;

        return $noun !== null && Lang::has($noun) ? __($noun) : __('activity-log::messages.summary.this_record');
    }

    private function viaSource(?CreationSource $source): ?string
    {
        if (! $source instanceof CreationSource) {
            return null;
        }

        if (in_array($source, [CreationSource::WEB, CreationSource::IMPORT, CreationSource::ENRICHMENT, CreationSource::AI], true)) {
            return null;
        }

        return __('workspaces.activity.via_source', ['source' => $source->getLabel()]);
    }

    /**
     * Flatten native diff rows and custom-attribute changes into one ordered list of
     * label / old / new triples for the diff table.
     *
     * @return list<array{label: string, old: string, new: string, full: array{old: string, new: string}|null}>
     */
    private function rows(TimelineEntry $entry, ActivityLogSummary $summary): array
    {
        $rows = [];

        foreach ($summary->diffRows as $row) {
            $rows[] = ActivityValue::row($row->label, $row->formattedOld(), $row->formattedNew());
        }

        /** @var list<array<string, mixed>> $changes */
        $changes = $entry->properties['custom_attribute_changes'] ?? [];

        foreach ($this->mergeLinkMoves($changes) as $change) {
            $label = $change['label'] ?? $change['code'] ?? '';
            $rows[] = ActivityValue::row(is_string($label) ? $label : '', $change['old'] ?? null, $change['new'] ?? null);
        }

        return $rows;
    }

    // A moved link logs one close and one open under the same code, so the pair reads as one row
    // from the unlinked records to the linked ones.
    /**
     * @param  list<array<string, mixed>>  $changes
     * @return list<array<string, mixed>>
     */
    private function mergeLinkMoves(array $changes): array
    {
        $merged = [];
        $sides = [];

        foreach ($changes as $index => $change) {
            $code = $change['code'] ?? null;
            $old = $this->linkLabel($change['old'] ?? null);
            $new = $this->linkLabel($change['new'] ?? null);

            if (! is_string($code) || ($old === null) === ($new === null)) {
                $merged[$index] = $change;

                continue;
            }

            $merged['link:'.$code] ??= $change;
            $sides['link:'.$code][] = ['old' => $old, 'new' => $new];
        }

        foreach ($sides as $key => $pairs) {
            if (count($pairs) > 1) {
                $merged[$key]['old'] = $this->joinedSide(array_column($pairs, 'old'));
                $merged[$key]['new'] = $this->joinedSide(array_column($pairs, 'new'));
            }
        }

        return array_values($merged);
    }

    private function linkLabel(mixed $side): ?string
    {
        if (! is_array($side) || ($side['value'] ?? null) === null) {
            return null;
        }

        return is_string($side['label'] ?? null) ? $side['label'] : null;
    }

    /**
     * @param  array<int, string|null>  $labels
     * @return array{value: string|null, label: string}
     */
    private function joinedSide(array $labels): array
    {
        $labels = array_values(array_filter($labels, is_string(...)));

        return $labels === []
            ? ['value' => null, 'label' => ActivityValue::EMPTY]
            : ['value' => implode(', ', $labels), 'label' => implode(', ', $labels)];
    }
}
