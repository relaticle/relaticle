<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Domain\Workspaces\Support\AuditedRecords;
use App\Domain\Workspaces\Support\AuditLabels;
use App\Enums\CrmEntity;
use App\Models\ActivityLog\Activity;
use App\Models\Workspace;
use App\Support\ActivityLog\ActivityChangeSummary;
use App\Support\CanonicalRecordUrl;
use App\Support\IconPath;
use Illuminate\Support\Str;

/**
 * One line of the audit trail.
 */
final readonly class ActivityRow
{
    /** Characters of each side of a change in the table. The rest is read in the window with all changes. */
    private const int VALUE_LENGTH = 60;

    private const int TITLE_LENGTH = 240;

    public function __construct(private Workspace $workspace, private AuditedRecords $records, private string $zone) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Activity $row): array
    {
        $changes = ActivityChangeSummary::for($row);
        $isImport = $row->subject_type === AuditLabels::importType();
        $icon = AuditLabels::typeIcon($row->subject_type);

        return [
            'id' => $row->getKey(),
            'when' => [
                'text' => $row->created_at?->diffForHumans(),
                'short' => $row->created_at?->diffForHumans(short: true),
                'full' => $row->created_at?->setTimezone($this->zone)->isoFormat('lll'),
            ],
            'who' => $row->causerLabel(),
            'isMember' => $row->causer !== null,
            'source' => $row->source === null ? null : ['label' => $row->source->getLabel(), 'tone' => $row->source->getColor()],
            'event' => ['label' => AuditLabels::event($row->event), 'tone' => AuditLabels::eventTone($row->event), 'icon' => IconPath::for(AuditLabels::eventIcon($row->event))],
            'type' => ['label' => AuditLabels::type($row->subject_type), 'icon' => $icon === null ? null : IconPath::for($icon)],
            'record' => $this->records->nameIn($row),
            'isLive' => $this->records->exists($row),
            'isGone' => ! $isImport && ! $this->records->exists($row),
            'url' => $this->url($row),
            'change' => $this->line($changes),
            'more' => max(0, count($changes) - 1),
            'hasMore' => count($changes) > 1 || ($changes[0]['full'] ?? null) !== null,
        ];
    }

    /**
     * @param  list<array{label: string, old: string, new: string, full: array{old: string, new: string}|null}>  $changes
     * @return array{label: string, old: string, new: string, title: string}|null
     */
    private function line(array $changes): ?array
    {
        if ($changes === []) {
            return null;
        }

        ['label' => $label, 'old' => $old, 'new' => $new] = $changes[0];

        return [
            'label' => $label,
            'old' => Str::limit($old, self::VALUE_LENGTH),
            'new' => Str::limit($new, self::VALUE_LENGTH),
            'title' => Str::limit("{$label}: {$old} → {$new}", self::TITLE_LENGTH),
        ];
    }

    private function url(Activity $row): ?string
    {
        if (in_array($row->subject_type, AuditLabels::attributeTypes(), true)) {
            return route('filament.app.pages.workspace.custom-attributes', $this->workspace);
        }

        if ($row->subject_type === AuditLabels::importType()) {
            return route('filament.app.pages.import-history', $this->workspace);
        }

        $entity = CrmEntity::tryFrom((string) $row->subject_type);

        return $entity instanceof CrmEntity && $this->records->exists($row)
            ? new CanonicalRecordUrl()->build($entity, (string) $row->subject_id, $this->workspace)
            : null;
    }
}
