<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Support;

use App\Models\ActivityLog\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Number;
use Relaticle\CustomAttributes\Models\Scopes\ActivableScope;

/**
 * The records a page of the audit trail is about, as far as they still exist.
 */
final readonly class AuditedRecords
{
    /**
     * @param  array<string, Model>  $live
     */
    private function __construct(private array $live) {}

    /**
     * Read at once and not through `subject`: a row can name a model that a retired feature took with it, and loading that
     * relation throws. Such a row has no live record and still reads from its own payload.
     *
     * @param  iterable<Activity>  $rows
     */
    public static function of(iterable $rows): self
    {
        $ids = [];

        foreach ($rows as $row) {
            $ids[(string) $row->subject_type][] = $row->subject_id;
        }

        $live = [];

        foreach (array_intersect_key(Relation::morphMap(), $ids) as $type => $model) {
            $records = $model::query()
                ->withoutGlobalScopes([SoftDeletingScope::class, ActivableScope::class])
                ->whereKey(array_values(array_unique($ids[$type])))
                ->get();

            foreach ($records as $record) {
                $live["{$type}:{$record->getKey()}"] = $record;
            }
        }

        return new self($live);
    }

    public function exists(Activity $row): bool
    {
        return isset($this->live["{$row->subject_type}:{$row->subject_id}"]);
    }

    /**
     * The name the record had at the time of the event wins, or every rename would rewrite history.
     */
    public function nameIn(Activity $row): string
    {
        if ($row->subject_type === AuditLabels::importType()) {
            return $this->importSummary($row);
        }

        $changes = $row->attribute_changes?->toArray() ?? [];
        $live = $this->live["{$row->subject_type}:{$row->subject_id}"] ?? null;

        foreach ([$changes['attributes'] ?? null, $changes['old'] ?? null, $live?->getAttributes()] as $values) {
            $name = is_array($values) ? ($values['name'] ?? $values['title'] ?? null) : null;

            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return "#{$row->subject_id}";
    }

    private function importSummary(Activity $row): string
    {
        $properties = $row->properties?->toArray() ?? [];

        $counts = collect(['created', 'updated', 'skipped', 'failed'])
            ->filter(static fn (string $outcome): bool => (int) ($properties[$outcome] ?? 0) > 0)
            ->map(static fn (string $outcome): string => __("workspaces.activity.import_counts.{$outcome}", ['count' => Number::format((int) $properties[$outcome])]))
            ->implode(', ');

        $file = (string) ($properties['import_file'] ?? '');

        return $counts === '' ? $file : "{$file} ({$counts})";
    }
}
