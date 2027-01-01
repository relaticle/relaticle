<?php

declare(strict_types=1);

namespace App\Web\Boards\Presenters;

use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Views\BoardCardAttributesQuery;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Support\IconPath;

/**
 * What a card says about its record, and what a member can still add to it.
 */
final readonly class CardAttributes
{
    public const string DEADLINE = 'deadline';

    public const string FLAG = 'flag';

    private const array NATIVE_COLUMNS = ['company' => 'company.name', 'contact' => 'contact.name', 'assignees' => 'assignees.name', 'creator' => 'creator.name'];

    private const array NATIVE_ICONS = ['description' => 'lucide-text-align-start', 'checklist' => 'lucide-circle-check'];

    public function __construct(private BoardCardAttributesQuery $attributes, private RecordTable $table) {}

    /**
     * The attributes on the cards, in the order the member gave them.
     *
     * @return array<string, TableColumn>
     */
    public function shown(OpenedBoard $board, User $user, Workspace $workspace): array
    {
        $offered = $this->offered($board, $user, $workspace);
        $chosen = $board->state->cardAttributes ?? $board->entity->defaultCardAttributes($board->field->code, $board->grouping?->value);

        $shown = [];

        foreach ($chosen as $key) {
            if (isset($offered[$key])) {
                $shown[$key] = $offered[$key];
            }
        }

        return $shown;
    }

    /**
     * Every attribute a card can hold. The one that makes the columns is not among them.
     *
     * @return array<string, TableColumn>
     */
    public function offered(OpenedBoard $board, User $user, Workspace $workspace): array
    {
        $catalog = $this->table->catalog($board->entity, $user, $workspace, []);
        $fields = $this->attributes->fields($user, $workspace, $board->entity);
        $offered = [];

        foreach ($this->attributes->get($user, $workspace, $board->entity) as $key) {
            $field = str_starts_with($key, FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX) ? $fields->get(substr($key, strlen(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX))) : null;

            if ($field?->code === $board->field->code) {
                continue;
            }

            $offered[$key] = $field instanceof CustomAttribute ? TableColumn::forAttribute($field) : new TableColumn(
                name: self::NATIVE_COLUMNS[$key] ?? $key,
                label: isset(self::NATIVE_ICONS[$key]) ? __("filament/pages/boards.card_attributes.{$key}") : $catalog[$key]->label ?? $key,
                icon: self::NATIVE_ICONS[$key] ?? $catalog[$key]->icon ?? FilterFieldCatalog::columnIcon('name'),
                kind: self::isLinked($key) ? CellKind::Linked : CellKind::Text,
            );
        }

        return $offered;
    }

    /**
     * @return array{key: string, label: string, icon: string, look: string}
     */
    public function described(string $key, TableColumn $column): array
    {
        return ['key' => $key, 'label' => $column->label, 'icon' => IconPath::for($column->icon), 'look' => $this->look($key, $column)];
    }

    /** How the card draws the attribute. */
    private function look(string $key, TableColumn $column): string
    {
        return match (true) {
            ! $column->attribute instanceof CustomAttribute => self::isLinked($key) || isset(self::NATIVE_ICONS[$key]) ? $key : 'caption',
            self::isDeadline($column->attribute) => self::DEADLINE,
            $column->attribute->code === TaskField::PRIORITY->value => self::FLAG,
            default => $column->kind->value,
        };
    }

    public static function isDeadline(CustomAttribute $attribute): bool
    {
        return in_array($attribute->code, [OpportunityField::CLOSE_DATE->value, TaskField::DUE_DATE->value], true);
    }

    private static function isLinked(string $key): bool
    {
        return in_array($key, ['company', 'contact', 'assignees'], true);
    }
}
