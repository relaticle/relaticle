<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\CustomAttributes\CompanyField as CompanyCustomAttribute;
use App\Enums\CustomAttributes\NoteField as NoteCustomAttribute;
use App\Enums\CustomAttributes\OpportunityField as OpportunityCustomAttribute;
use App\Enums\CustomAttributes\PeopleField as PeopleCustomAttribute;
use App\Enums\CustomAttributes\TaskField as TaskCustomAttribute;
use App\Events\WorkspaceCreated;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Onboarding\FieldOptionRows;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Facades\Entities;

final readonly class CreateWorkspaceCustomAttributes
{
    /** @var array<class-string, class-string> */
    private const array MODEL_ENUM_MAP = [
        Company::class => CompanyCustomAttribute::class,
        Opportunity::class => OpportunityCustomAttribute::class,
        Note::class => NoteCustomAttribute::class,
        People::class => PeopleCustomAttribute::class,
        Task::class => TaskCustomAttribute::class,
    ];

    public function handle(WorkspaceCreated $event): void
    {
        $owner = $event->workspace->owner()->first();
        $locale = $owner instanceof User ? $owner->effectiveLocale() : (string) config('app.default_locale');

        Locales::within($locale, fn () => $this->seedDefaultFields($event->workspace));
    }

    private function seedDefaultFields(Workspace $workspace): void
    {
        $now = now();
        $fields = [];
        $options = [];

        foreach (self::MODEL_ENUM_MAP as $modelClass => $enumClass) {
            $entityType = Entities::getEntity($modelClass)?->getAlias() ?? $modelClass;

            foreach ($enumClass::cases() as $enum) {
                $field = $this->fieldRow($workspace, $entityType, $enum, $now);
                $fields[] = $field;

                array_push($options, ...FieldOptionRows::build(
                    (string) $workspace->getKey(),
                    $field['id'],
                    (string) $field['type'],
                    $enum->getOptions() ?? [],
                    $enum->getOptionColors() ?? [],
                    $enum->getOptionCategories() ?? [],
                    $now,
                ));
            }
        }

        // insert() fires no model events: the defaults every workspace starts with are
        // not an edit anyone made, so seeding them writes nothing to the audit log.
        DB::transaction(function () use ($fields, $options): void {
            CustomAttribute::query()->insert($fields);
            CustomAttributeOption::query()->insert($options);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldRow(
        Workspace $workspace,
        string $entityType,
        CompanyCustomAttribute|OpportunityCustomAttribute|PeopleCustomAttribute|TaskCustomAttribute|NoteCustomAttribute $enum,
        CarbonImmutable $now,
    ): array {
        $field = new CustomAttribute;

        return $field->forceFill([
            'id' => $field->newUniqueId(),
            'tenant_id' => $workspace->getKey(),
            'entity_type' => $entityType,
            'code' => $enum->value,
            'name' => $enum->getDisplayName(),
            'type' => $enum->getFieldType(),
            'active' => true,
            'system_defined' => $enum->isSystemDefined(),
            'settings' => new CustomAttributeSettingsData(
                enable_option_colors: $enum->hasColorOptions(),
                allow_multiple: $enum->allowsMultipleValues(),
                max_values: $enum->getMaxValues(),
                unique_per_entity_type: $enum->isUniquePerEntityType(),
            ),
            'created_at' => $now,
            'updated_at' => $now,
        ])->getAttributes();
    }
}
