<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Enums\CellKind;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\PhoneValue;
use App\Support\IconPath;
use App\Support\Media\RichContentAttachments;
use App\Support\PlainText;
use Carbon\CarbonInterface;
use Filament\Models\Contracts\HasAvatar;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\BadgeComponent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupMultiValueResolver;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupSingleValueResolver;
use WeakMap;

final readonly class RecordCells
{
    private const int SHOWN_BADGES = 3;

    private const int SHOWN_TEXT = 100;

    private const int TOOLTIP_TEXT = 500;

    private const string LINE_SEPARATOR = ' · ';

    /**
     * @param  WeakMap<Model, list<array<string, mixed>>>  $drawn  the chip of each linked record, which many rows can share
     */
    public function __construct(
        private RecordChips $chips,
        private CountryPhoneService $phones,
        private LookupSingleValueResolver $choice,
        private LookupMultiValueResolver $choices,
        private CanonicalRecordUrl $urls,
        private WeakMap $drawn,
    ) {}

    /**
     * @template TRecord of Model&HasCustomAttributes
     *
     * @param  Collection<int, TRecord>  $rows
     * @param  list<TableColumn>  $columns
     * @return list<array<string, mixed>>
     */
    public function rows(CrmEntity $entity, Workspace $workspace, Collection $rows, array $columns, string $zone): array
    {
        $values = $this->values($rows, $columns, $zone);
        $pending = $this->pending($rows, $columns);

        return array_values($rows->map(fn (Model&HasCustomAttributes $record): array => [
            'id' => $record->getKey(),
            'url' => $this->urls->buildOrFail($entity, (string) $record->getKey(), $workspace),
            'deleted' => $record->getAttribute('deleted_at') !== null,
            'cells' => array_column(array_map(fn (TableColumn $column): array => [
                'name' => $column->name,
                'cell' => $this->cell($record, $column, $zone, $values[$record->getKey()][$column->name], $pending),
            ], $columns), 'cell', 'name'),
        ])->all());
    }

    /**
     * What each record holds in each column, by the record's id and the column's name.
     *
     * @template TRecord of Model&HasCustomAttributes
     *
     * @param  Collection<int, TRecord>  $rows
     * @param  list<TableColumn>  $columns
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function values(Collection $rows, array $columns, string $zone): array
    {
        $records = [];

        foreach ($columns as $column) {
            if ($column->kind === CellKind::Records && $column->attribute instanceof CustomAttribute) {
                $records[$column->name] = $this->records($rows, $column->attribute);
            }
        }

        return $rows->mapWithKeys(fn (Model&HasCustomAttributes $record): array => [
            $record->getKey() => array_column(array_map(fn (TableColumn $column): array => [
                'name' => $column->name,
                'value' => $this->filled($column->attribute instanceof CustomAttribute
                    ? $this->attribute($record, $column, $column->attribute, $zone) + ($records[$column->name][$record->getKey()] ?? [])
                    : $this->builtIn($record, $column, $zone)),
            ], $columns), 'value', 'name'),
        ])->all();
    }

    /**
     * @param  list<TableColumn>  $columns
     * @return array<string, array<string, string>>
     */
    public function palettes(array $columns): array
    {
        $colors = collect($columns)
            ->filter(static fn (TableColumn $column): bool => $column->kind === CellKind::Badges && (bool) $column->attribute?->settings->enable_option_colors)
            ->flatMap(static fn (TableColumn $column): array => array_filter($column->attribute?->options->map(static fn (CustomAttributeOption $option): ?string => $option->settings->color)->all() ?? [], is_string(...)))
            ->unique();

        return $colors->mapWithKeys(static fn (string $color): array => [
            $color => collect(FilamentColor::getComponentCustomStyles(BadgeComponent::class, Color::hex($color)))
                ->mapWithKeys(static fn (string $style): array => [Str::before($style, ':') => trim(Str::after($style, ':'))])
                ->all(),
        ])->all();
    }

    /** The heading over the rows that share a value. */
    public function group(Model&HasCustomAttributes $record, TableColumn $column): string
    {
        $value = $column->attribute instanceof CustomAttribute ? $this->choice->resolve($record, $column->attribute) : null;

        return "{$column->label}: ".(is_string($value) && $value !== '' ? $value : __('filament/pages/boards.view_settings.no_value_column', ['attribute' => $column->label]));
    }

    /**
     * @return array{kind: CellKind, cell: array<string, mixed>}
     */
    public function detail(Model&HasCustomAttributes $record, TableColumn $column, string $zone): array
    {
        $attribute = $column->attribute;

        if (! $attribute instanceof CustomAttribute) {
            return ['kind' => $column->kind, 'cell' => $this->filled($this->builtIn($record, $column, $zone))];
        }

        $isPlainChoice = $column->kind === CellKind::Badges
            && CellKind::isSortable(CustomAttributeType::from($attribute->type))
            && ! $attribute->settings->enable_option_colors;

        $cell = match (true) {
            $isPlainChoice => ['text' => $this->choice->resolve($record, $attribute)],
            $column->kind === CellKind::Badges => $this->badges($record, $attribute, shown: null),
            $column->kind === CellKind::Records => ['records' => $this->linkedRecords($record->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']), $attribute)],
            $column->kind === CellKind::RichText => ['html' => $this->html($record, $attribute)],
            default => $this->attribute($record, $column, $attribute, $zone),
        };

        return [
            'kind' => $isPlainChoice ? CellKind::Text : $column->kind,
            'cell' => $this->filled([...$cell, 'marks' => $this->decoded(ValueMenuTarget::attributes($record, $attribute))]),
        ];
    }

    /**
     * @template TRecord of Model&HasCustomAttributes
     *
     * @param  Collection<int, TRecord>  $rows
     * @param  list<TableColumn>  $columns
     * @return array<string, list<string>>
     */
    private function pending(Collection $rows, array $columns): array
    {
        $keys = array_values($rows->map(ValueMenuTarget::key(...))->all());

        return collect($columns)
            ->filter(static fn (TableColumn $column): bool => $column->attribute instanceof CustomAttribute)
            ->mapWithKeys(static fn (TableColumn $column): array => [$column->name => CustomAttributes::pendingValues($column->attribute, $keys)])
            ->filter()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  array<string, list<string>>  $pending
     * @return array<string, mixed>
     */
    private function cell(Model&HasCustomAttributes $record, TableColumn $column, string $zone, array $value, array $pending): array
    {
        $attribute = $column->attribute;

        return $this->filled([
            ...$value,
            'phone' => in_array($column->kind, [CellKind::Date, CellKind::DateTime, CellKind::Ago], true)
                ? PhoneValue::date($record, $column->name, $attribute, $zone)
                : null,
            'marks' => $attribute instanceof CustomAttribute ? $this->marks($record, $attribute) : null,
            'pending' => $attribute instanceof CustomAttribute && in_array(ValueMenuTarget::key($record), $pending[$column->name] ?? [], true)
                ? (CustomAttributes::valueActionFor($attribute)?->pendingLabel)()
                : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $cell
     * @return array<string, mixed>
     */
    private function filled(array $cell): array
    {
        return array_filter($cell, static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function builtIn(Model&HasCustomAttributes $record, TableColumn $column, string $zone): array
    {
        return match ($column->name) {
            'name', 'title' => ['text' => $record->getAttribute($column->name), 'image' => $record instanceof HasAvatar ? $record->getFilamentAvatarUrl() : null],
            'accountOwner.name' => $record instanceof Company && $record->accountOwner instanceof User
                ? ['text' => $record->accountOwner->name, 'image' => $record->accountOwner->getFilamentAvatarUrl()]
                : [],
            'assignees.name' => ['records' => $record instanceof Task ? $this->members($record->assignees) : []],
            'creator.name' => ['text' => $record->getAttribute('created_by')],
            'company.name' => ['records' => $this->linked(CrmEntity::Company, $record->getRelationValue('company'))],
            'contact.name' => ['records' => $this->linked(CrmEntity::People, $record->getRelationValue('contact'))],
            'relations' => ['records' => $this->related($record, CrmEntity::linkable())],
            default => $this->moment($record->getAttribute($column->name), $column->kind, $zone),
        };
    }

    /**
     * The records a task or a note belongs to.
     *
     * @param  list<CrmEntity>  $types
     * @return list<array<string, mixed>>
     */
    public function related(Model $record, array $types): array
    {
        return array_merge(...array_map(fn (CrmEntity $type): array => $this->linked($type, $record->getRelationValue($type->relationName())), $types));
    }

    /**
     * @return array<string, ?string>
     */
    private function moment(?CarbonInterface $at, CellKind $kind, string $zone): array
    {
        return $kind === CellKind::Ago
            ? ['text' => $at?->diffForHumans(), 'title' => $this->dateTime($at, $zone)]
            : ['text' => $this->dateTime($at, $zone)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function linked(CrmEntity $type, mixed $related): array
    {
        $entity = Entities::getEntity($type->value);
        $records = array_values(array_filter($related instanceof Collection ? $related->all() : [$related], static fn (mixed $record): bool => $record instanceof Model));

        return $entity instanceof EntityConfigurationData
            ? array_merge(...array_map(fn (Model $record): array => $this->drawn[$record] ??= $this->withIconPaths($this->chips->chips($entity, [$record], [])), $records))
            : [];
    }

    /**
     * @param  Collection<int, User>  $members
     * @return list<array{id: string, name: string, avatarUrl: ?string, avatarShape: string, icon: null, url: null, provenance: null}>
     */
    private function members(Collection $members): array
    {
        return array_values($members->map(static fn (User $member): array => [
            'id' => (string) $member->getKey(),
            'name' => $member->name,
            'avatarUrl' => $member->getFilamentAvatarUrl(),
            'avatarShape' => 'rounded-full',
            'icon' => null,
            'url' => null,
            'provenance' => null,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function attribute(Model&HasCustomAttributes $record, TableColumn $column, CustomAttribute $attribute, string $zone): array
    {
        $value = $column->kind === CellKind::Records ? null : $record->getCustomAttributeValue($attribute);

        return match ($column->kind) {
            CellKind::Checkbox => ['checked' => (bool) $value],
            CellKind::Badges => $this->badges($record, $attribute),
            CellKind::Links => ['links' => $this->links($attribute, $value)],
            CellKind::Date => ['text' => $value instanceof CarbonInterface ? $value->translatedFormat(__('formats.php.date')) : null],
            CellKind::DateTime => ['text' => $this->dateTime($value, $zone)],
            CellKind::Amount => ['text' => is_numeric($value) ? $attribute->formatAmount((float) $value) : null],
            CellKind::RichText => $this->richText($value),
            CellKind::Color => ['color' => is_string($value) && $value !== '' ? $value : null],
            CellKind::Records => [],
            default => ['text' => $this->text($value)],
        };
    }

    private function text(mixed $value): ?string
    {
        $text = implode(', ', array_filter(Arr::wrap($value), is_scalar(...)));

        return $text === '' ? null : $text;
    }

    public function dateTime(mixed $value, string $zone): ?string
    {
        return $value instanceof CarbonInterface ? $value->setTimezone($zone)->translatedFormat(__('formats.php.date_time')) : null;
    }

    private function html(Model&HasCustomAttributes $record, CustomAttribute $attribute): ?string
    {
        $value = $record->getCustomAttributeValue($attribute);

        return is_string($value) && filled($value) ? RichContentAttachments::forWorkspace((string) $record->getAttribute('workspace_id'))->render($value) : null;
    }

    /**
     * @return array{text?: string, title?: ?string}
     */
    private function richText(mixed $value): array
    {
        $plain = is_string($value) ? str_replace("\n", self::LINE_SEPARATOR, PlainText::linesFromHtml($value)) : '';

        return $plain === '' ? [] : [
            'text' => Str::limit($plain, self::SHOWN_TEXT),
            'title' => mb_strlen($plain) > self::SHOWN_TEXT ? Str::limit($plain, self::TOOLTIP_TEXT) : null,
        ];
    }

    /**
     * @return array{badges: list<array{label: string, color: ?string}>, more: ?int}
     */
    private function badges(Model&HasCustomAttributes $record, CustomAttribute $attribute, ?int $shown = self::SHOWN_BADGES): array
    {
        $labels = array_values(array_filter(CellKind::isSortable(CustomAttributeType::from($attribute->type))
            ? [$this->choice->resolve($record, $attribute)]
            : $this->choices->resolve($record, $attribute), static fn (mixed $label): bool => is_string($label) && $label !== ''));
        $colors = $attribute->settings->enable_option_colors
            ? $attribute->options->mapWithKeys(static fn (CustomAttributeOption $option): array => [$option->name => $option->settings->color])->filter()->all()
            : [];

        return [
            'badges' => array_map(
                static fn (string $label): array => ['label' => $label, 'color' => $colors[$label] ?? null],
                array_slice($labels, 0, $shown),
            ),
            'more' => $shown !== null && count($labels) > $shown ? count($labels) - $shown : null,
        ];
    }

    /**
     * @return list<array{href: string, label: string, title: string, copy: string, external: bool}>
     */
    private function links(CustomAttribute $attribute, mixed $value): array
    {
        $type = CustomAttributeType::from($attribute->type);

        return array_values(array_map(fn (string $entry): array => match ($type) {
            CustomAttributeType::EMAIL => ['href' => "mailto:{$entry}", 'label' => $entry, 'title' => $entry, 'copy' => $entry, 'external' => false],
            CustomAttributeType::PHONE => $this->phone($entry),
            default => $this->webLink($entry),
        }, array_filter(Arr::wrap($value instanceof Collection ? $value->all() : $value), static fn (mixed $entry): bool => is_string($entry) && $entry !== '')));
    }

    /**
     * @return array{href: string, label: string, title: string, copy: string, external: bool}
     */
    private function phone(string $number): array
    {
        $display = $this->phones->formatForDisplay($number);

        return ['href' => 'tel:'.$this->phones->dialNumber($number), 'label' => $display, 'title' => $display, 'copy' => $display, 'external' => false];
    }

    /**
     * @return array{href: string, label: string, title: string, copy: string, external: bool}
     */
    private function webLink(string $url): array
    {
        $href = Str::startsWith($url, ['http://', 'https://']) ? $url : "https://{$url}";

        return ['href' => $href, 'label' => (string) preg_replace('#^(https?://)?(www\.)?#i', '', $url), 'title' => $url, 'copy' => $href, 'external' => true];
    }

    /**
     * @template TRecord of Model&HasCustomAttributes
     *
     * @param  Collection<int, TRecord>  $rows
     * @return array<string, array{records?: array<int, array<string, mixed>>, more?: ?int}>
     */
    private function records(Collection $rows, CustomAttribute $attribute): array
    {
        $entity = Entities::getEntity((string) $attribute->targetEntityType());

        if (! $entity instanceof EntityConfigurationData) {
            return [];
        }

        $linked = $rows->mapWithKeys(fn (Model&HasCustomAttributes $record): array => [$record->getKey() => $this->linkedIds($record, $attribute)]);
        $keyName = $entity->createModelInstance()->getKeyName();
        $existing = $entity->newQuery()->whereKey($linked->flatten()->unique()->values()->all())->pluck($keyName)->flip();
        $shown = $linked->map(static fn (array $ids): array => array_values(array_filter($ids, $existing->has(...))));
        $first = $this->chips->withAvatarRelations($entity, $entity->newQuery()->whereKey($shown->map(static fn (array $ids): ?string => $ids[0] ?? null)->filter()->unique()->values()->all())->get())->keyBy($keyName);

        return $rows->mapWithKeys(function (Model&HasCustomAttributes $record) use ($attribute, $entity, $first, $shown): array {
            $ids = $shown[$record->getKey()];

            return [$record->getKey() => $ids === [] ? [] : [
                'records' => $this->withIconPaths($this->chips->chips($entity, array_filter([$first->get($ids[0])]), [$ids[0]], $this->chips->provenance($record, $attribute))),
                'more' => count($ids) > 1 ? count($ids) - 1 : null,
            ]];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function linkedRecords(Model&HasCustomAttributes $record, CustomAttribute $attribute): array
    {
        return $this->withIconPaths($this->chips->build(
            Entities::getEntity((string) $attribute->targetEntityType()),
            $this->linkedIds($record, $attribute),
            $this->chips->provenance($record, $attribute),
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $chips
     * @return list<array<string, mixed>>
     */
    private function withIconPaths(array $chips): array
    {
        return array_values(array_map(static fn (array $chip): array => [
            ...$chip,
            'icon' => is_string($chip['icon'] ?? null) ? IconPath::for($chip['icon']) : null,
        ], $chips));
    }

    /**
     * @return list<string>
     */
    private function linkedIds(Model&HasCustomAttributes $record, CustomAttribute $attribute): array
    {
        return array_values(array_unique(array_filter(
            Arr::flatten([$record->getCustomAttributeValue($attribute)]),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        )));
    }

    /**
     * @return array<string, string>
     */
    private function marks(Model&HasCustomAttributes $record, CustomAttribute $attribute): array
    {
        return $this->decoded([...SourceMark::cellAttributes($record, $attribute), ...ValueMenuTarget::attributes($record, $attribute)]);
    }

    /**
     * @param  array<string, string|bool>  $marks
     * @return array<string, string>
     */
    private function decoded(array $marks): array
    {
        // The package escapes these for Blade. React escapes for itself.
        return array_map(static fn (string|bool $value): string => is_string($value) ? html_entity_decode($value, ENT_QUOTES | ENT_HTML5) : '1', $marks);
    }
}
