<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Support;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Support\ActivityLog\ActivityValue;
use App\Support\ActivityLog\LabelledChangeLog;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\ImportWizard\Models\Import;

/**
 * The words and icons of the audit trail.
 */
final readonly class AuditLabels
{
    /**
     * @return array<string, string>
     */
    public static function events(): array
    {
        return [
            'created' => __('workspaces.activity.events.created'),
            'updated' => __('workspaces.activity.events.updated'),
            'deleted' => __('workspaces.activity.events.deleted'),
            'restored' => __('workspaces.activity.events.restored'),
            ExecuteImportJob::IMPORTED_EVENT => __('workspaces.activity.events.imported'),
            ExecuteImportJob::FAILED_EVENT => __('workspaces.activity.events.import_failed'),
        ];
    }

    /**
     * Keyed by morph alias, which is what `subject_type` holds.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        $types = [...array_map(static fn (CrmEntity $entity): string => $entity->value, CrmEntity::cases()), ...self::attributeTypes(), self::importType()];

        return array_combine($types, array_map(static fn (string $type): string => __("workspaces.activity.types.{$type}"), $types));
    }

    public static function event(?string $event): string
    {
        return match ($event) {
            null => ActivityValue::EMPTY,
            LabelledChangeLog::EVENT => __('workspaces.activity.events.updated'),
            default => self::events()[$event] ?? Str::headline(str_replace('.', ' ', $event)),
        };
    }

    public static function type(?string $type): string
    {
        return $type === null ? ActivityValue::EMPTY : (self::types()[$type] ?? Str::headline($type));
    }

    public static function eventIcon(?string $event): string
    {
        return match ($event) {
            'created' => 'lucide-circle-plus',
            'deleted' => 'lucide-trash',
            'restored' => 'lucide-undo-2',
            ExecuteImportJob::IMPORTED_EVENT => 'lucide-upload',
            ExecuteImportJob::FAILED_EVENT => 'lucide-triangle-exclamation-point',
            default => 'lucide-square-pen',
        };
    }

    /**
     * @return 'success'|'danger'|'warning'|'gray'
     */
    public static function eventTone(?string $event): string
    {
        return match ($event) {
            'created', ExecuteImportJob::IMPORTED_EVENT => 'success',
            'deleted', ExecuteImportJob::FAILED_EVENT => 'danger',
            'restored' => 'warning',
            default => 'gray',
        };
    }

    public static function typeIcon(?string $type): ?string
    {
        if (in_array($type, self::attributeTypes(), true)) {
            return 'lucide-sliders-horizontal';
        }

        if ($type === self::importType()) {
            return 'lucide-upload';
        }

        return match (CrmEntity::tryFrom((string) $type)) {
            CrmEntity::Company => 'lucide-building',
            CrmEntity::People => 'lucide-user',
            CrmEntity::Opportunity => 'lucide-circle-dollar-sign',
            CrmEntity::Task => 'lucide-clipboard-check',
            CrmEntity::Note => 'lucide-file-text',
            null => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function attributeTypes(): array
    {
        return [
            (string) Relation::getMorphAlias(CustomAttribute::class),
            (string) Relation::getMorphAlias(CustomAttributeOption::class),
        ];
    }

    public static function importType(): string
    {
        return (string) Relation::getMorphAlias(Import::class);
    }
}
