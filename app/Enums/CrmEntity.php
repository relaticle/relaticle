<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\CustomAttributes\CompanyField;
use App\Enums\CustomAttributes\NoteField;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\PeopleField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Queries\Companies\CompaniesQuery;
use App\Queries\Contracts\EntityQuery;
use App\Queries\Notes\NotesQuery;
use App\Queries\Opportunities\OpportunitiesQuery;
use App\Queries\People\PeopleQuery;
use App\Queries\Tasks\TasksQuery;
use App\Support\IconPath;
use Illuminate\Database\Eloquent\Model;

/**
 * The five CRM record types, keyed by their polymorphic morph alias.
 *
 * The alias is the storage vocabulary: `activity_log.subject_type` and
 * `custom_attribute_values.entity_type` hold it, so a case value cannot be renamed
 * without migrating data. `urlType()` is the separate citation vocabulary that the
 * search and fetch tools publish, where People is spelled `person` because that is
 * what reads correctly in a chat client's citation. Both are public contracts; this
 * enum exists to hold them together rather than have each call site re-derive one
 * from the other.
 */
enum CrmEntity: string
{
    case Company = 'company';
    case People = 'people';
    case Opportunity = 'opportunity';
    case Task = 'task';
    case Note = 'note';

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Company => Company::class,
            self::People => People::class,
            self::Opportunity => Opportunity::class,
            self::Task => Task::class,
            self::Note => Note::class,
        };
    }

    /** @return class-string<EntityQuery> */
    public function query(): string
    {
        return match ($this) {
            self::Company => CompaniesQuery::class,
            self::People => PeopleQuery::class,
            self::Opportunity => OpportunitiesQuery::class,
            self::Task => TasksQuery::class,
            self::Note => NotesQuery::class,
        };
    }

    public function table(): string
    {
        $model = $this->model();

        return (new $model)->getTable();
    }

    /** The column holding the record's human-readable name. */
    public function titleColumn(): string
    {
        return match ($this) {
            self::Task, self::Note => 'title',
            self::Company, self::People, self::Opportunity => 'name',
        };
    }

    /** The many-to-many relation a task or a note reaches this record type through. */
    public function relationName(): string
    {
        return match ($this) {
            self::Company => 'companies',
            self::People => 'people',
            self::Opportunity => 'opportunities',
            self::Task => 'tasks',
            self::Note => 'notes',
        };
    }

    /** The language file of the record type. */
    public function words(): string
    {
        return match ($this) {
            self::People => 'filament/resources/person',
            self::Company, self::Opportunity, self::Task, self::Note => "filament/resources/{$this->value}",
        };
    }

    public function label(): string
    {
        return __('workspaces.activity.types.'.$this->value);
    }

    /** The singular English noun that tool errors and proposal cards use for the record. */
    public function singularName(): string
    {
        return match ($this) {
            self::Company => 'Company',
            self::People => 'Person',
            self::Opportunity => 'Opportunity',
            self::Task => 'Task',
            self::Note => 'Note',
        };
    }

    /**
     * The icon name for the record type: the app panel's navigation icon,
     * the chat chip glyph and every avatar-less record tile read this, so a
     * company looks like a company on every surface.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Company => 'lucide-building',
            self::People => 'lucide-user',
            self::Opportunity => 'lucide-circle-dollar-sign',
            self::Task => 'lucide-clipboard-check',
            self::Note => 'lucide-file-text',
        };
    }

    /**
     * The icon's raw `d` attribute, for the two surfaces that cannot render a
     * Blade component: chat's server-side Markdown renderer and its client-side
     * mirror in chat.js.
     */
    public function iconPath(): string
    {
        return IconPath::for($this->icon());
    }

    /**
     * The built-in views a member can order, in the order a member who never ordered them sees.
     *
     * @return list<string>
     */
    public function builtInViews(): array
    {
        return match ($this) {
            self::Opportunity => ['board', 'list'],
            self::Task => ['list', 'board'],
            self::Note => ['cards', 'list'],
            self::Company, self::People => ['list'],
        };
    }

    /** @return class-string<CompanyField|PeopleField|OpportunityField|TaskField|NoteField> */
    public function customAttributeFields(): string
    {
        return match ($this) {
            self::Company => CompanyField::class,
            self::People => PeopleField::class,
            self::Opportunity => OpportunityField::class,
            self::Task => TaskField::class,
            self::Note => NoteField::class,
        };
    }

    /**
     * The custom attributes a list of the record type can be grouped by.
     *
     * @return list<string>
     */
    public function groupedBy(): array
    {
        return match ($this) {
            self::Task => [TaskField::STATUS->value, TaskField::PRIORITY->value],
            self::Company, self::People, self::Opportunity, self::Note => [],
        };
    }

    public function boardFieldCode(): ?string
    {
        return match ($this) {
            self::Opportunity => OpportunityField::STAGE->value,
            self::Task => TaskField::STATUS->value,
            self::Company, self::People, self::Note => null,
        };
    }

    public function boardStageNounKey(): ?string
    {
        return match ($this) {
            self::Opportunity => 'stage',
            self::Task => 'status',
            self::Company, self::People, self::Note => null,
        };
    }

    /** @return list<string> */
    public function nativeCardAttributes(): array
    {
        return match ($this) {
            self::Opportunity => ['company', 'contact', 'creator', 'created_at', 'updated_at'],
            self::Task => ['description', 'checklist', 'assignees', 'creator', 'created_at', 'updated_at'],
            self::Company, self::People, self::Note => [],
        };
    }

    /** @return list<string> */
    public function defaultCardAttributes(?string $columnField = null, ?string $grouping = null): array
    {
        $progress = $columnField !== null && $columnField !== $this->boardFieldCode()
            ? ['custom_attributes.'.$this->boardFieldCode()]
            : [];

        return match ($this) {
            self::Opportunity => [...($grouping === 'company' ? [] : ['company']), ...$progress, 'custom_attributes.amount', 'custom_attributes.close_date'],
            self::Task => ['description', 'checklist', ...$progress, 'custom_attributes.priority', 'custom_attributes.due_date', 'assignees'],
            self::Company, self::People, self::Note => [],
        };
    }

    /** @return list<self> */
    public static function linkable(): array
    {
        return [self::Company, self::People, self::Opportunity];
    }

    public static function tryFromModel(Model $record): ?self
    {
        foreach (self::cases() as $case) {
            if ($record instanceof ($case->model())) {
                return $case;
            }
        }

        return null;
    }

    public function urlType(): string
    {
        return match ($this) {
            self::People => 'person',
            self::Company, self::Opportunity, self::Task, self::Note => $this->value,
        };
    }

    /** @return array<string, class-string<Model>> */
    public static function morphMap(): array
    {
        $map = [];

        foreach (self::cases() as $case) {
            $map[$case->value] = $case->model();
        }

        return $map;
    }

    /** @return list<string> */
    public static function morphAliases(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
