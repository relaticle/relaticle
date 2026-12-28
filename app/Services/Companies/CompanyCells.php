<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Data\TableColumn;
use App\Enums\CellKind;
use App\Enums\CustomAttributeType;
use App\Filament\Resources\CompanyResource;
use App\Filament\Tables\ResizableColumns;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\User;
use App\Support\IconPath;
use Carbon\CarbonInterface;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\BadgeComponent;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Integration\Support\RecordChips;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupMultiValueResolver;
use Relaticle\CustomAttributes\Services\ValueResolver\LookupSingleValueResolver;

final readonly class CompanyCells
{
    private const int SHOWN_BADGES = 3;

    private const int SHOWN_TEXT = 100;

    private const int TOOLTIP_TEXT = 500;

    public function __construct(
        private RecordChips $chips,
        private CountryPhoneService $phones,
        private LookupSingleValueResolver $choice,
        private LookupMultiValueResolver $choices,
    ) {}

    /**
     * @param  Collection<int, Company>  $companies
     * @param  list<TableColumn>  $columns
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $companies, array $columns, string $zone): array
    {
        $records = [];

        foreach ($columns as $column) {
            if ($column->kind === CellKind::Records && $column->attribute instanceof CustomAttribute) {
                $records[$column->name] = $this->records($companies, $column->attribute);
            }
        }

        $pending = $this->pending($companies, $columns);

        return array_values($companies->map(fn (Company $company): array => [
            'id' => $company->getKey(),
            'url' => CompanyResource::getUrl('view', ['record' => $company]),
            'deleted' => $company->trashed(),
            'cells' => array_column(array_map(fn (TableColumn $column): array => [
                'name' => $column->name,
                'cell' => $this->cell($company, $column, $zone, $records, $pending),
            ], $columns), 'cell', 'name'),
        ])->all());
    }

    /**
     * The colours of the badges these columns can show, as the panel's own badge draws them.
     *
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

    /**
     * A value as the page of one company shows it: whole, where a cell of the list cuts it short.
     *
     * @return array{kind: CellKind, cell: array<string, mixed>}
     */
    public function detail(Company $company, TableColumn $column, string $zone): array
    {
        $attribute = $column->attribute;

        if (! $attribute instanceof CustomAttribute) {
            return ['kind' => $column->kind, 'cell' => $this->filled($this->builtIn($company, $column->name, $zone))];
        }

        $isPlainChoice = $column->kind === CellKind::Badges
            && CellKind::isSortable(CustomAttributeType::from($attribute->type))
            && ! $attribute->settings->enable_option_colors;

        $cell = match (true) {
            $isPlainChoice => ['text' => $this->choice->resolve($company, $attribute)],
            $column->kind === CellKind::Badges => $this->badges($company, $attribute, shown: null),
            $column->kind === CellKind::Records => ['records' => $this->linkedRecords($company->loadMissing(['outgoingLinks.createdBy', 'incomingLinks.createdBy']), $attribute)],
            $column->kind === CellKind::RichText => ['html' => $this->html($company->getCustomAttributeValue($attribute))],
            default => $this->attribute($company, $column, $attribute, $zone),
        };

        return [
            'kind' => $isPlainChoice ? CellKind::Text : $column->kind,
            'cell' => $this->filled([...$cell, 'marks' => $this->decoded(ValueMenuTarget::attributes($company, $attribute))]),
        ];
    }

    /**
     * The companies that wait for a value, by column.
     *
     * @param  Collection<int, Company>  $companies
     * @param  list<TableColumn>  $columns
     * @return array<string, list<string>>
     */
    private function pending(Collection $companies, array $columns): array
    {
        $keys = array_values($companies->map(ValueMenuTarget::key(...))->all());

        return collect($columns)
            ->filter(static fn (TableColumn $column): bool => $column->attribute instanceof CustomAttribute)
            ->mapWithKeys(static fn (TableColumn $column): array => [$column->name => CustomAttributes::pendingValues($column->attribute, $keys)])
            ->filter()
            ->all();
    }

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $records
     * @param  array<string, list<string>>  $pending
     * @return array<string, mixed>
     */
    private function cell(Company $company, TableColumn $column, string $zone, array $records, array $pending): array
    {
        $attribute = $column->attribute;

        return $this->filled([
            ...$attribute instanceof CustomAttribute
                ? $this->attribute($company, $column, $attribute, $zone) + ($records[$column->name][$company->getKey()] ?? [])
                : $this->builtIn($company, $column->name, $zone),
            'phone' => in_array($column->kind, [CellKind::Date, CellKind::DateTime, CellKind::Ago], true)
                ? ResizableColumns::phoneDate($company, $column->name, $attribute)
                : null,
            'marks' => $attribute instanceof CustomAttribute ? $this->marks($company, $attribute) : null,
            'pending' => $attribute instanceof CustomAttribute && in_array(ValueMenuTarget::key($company), $pending[$column->name] ?? [], true)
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
    private function builtIn(Company $company, string $name, string $zone): array
    {
        return match ($name) {
            CompanyColumns::TITLE => ['text' => $company->name, 'image' => $company->getFilamentAvatarUrl()],
            'accountOwner.name' => $company->accountOwner instanceof User
                ? ['text' => $company->accountOwner->name, 'image' => $company->accountOwner->getFilamentAvatarUrl()]
                : [],
            'creator.name' => ['text' => $company->created_by],
            'updated_at' => ['text' => $company->updated_at?->diffForHumans(), 'title' => $this->dateTime($company->updated_at, $zone)],
            default => ['text' => $this->dateTime($company->getAttribute($name), $zone)],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function attribute(Company $company, TableColumn $column, CustomAttribute $attribute, string $zone): array
    {
        $value = $column->kind === CellKind::Records ? null : $company->getCustomAttributeValue($attribute);

        return match ($column->kind) {
            CellKind::Checkbox => ['checked' => (bool) $value],
            CellKind::Badges => $this->badges($company, $attribute),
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

    private function html(mixed $value): ?string
    {
        return is_string($value) && filled($value) ? Str::sanitizeHtml($value) : null;
    }

    /**
     * @return array{text?: string, title?: ?string}
     */
    private function richText(mixed $value): array
    {
        if (blank($value) || ! is_string($value)) {
            return [];
        }

        $plain = (string) preg_replace('/<\/(p|div|li|h[1-6]|br|tr)>/i', '</$1> ', $value);
        $plain = Str::squish(html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return [
            'text' => Str::limit($plain, self::SHOWN_TEXT),
            'title' => mb_strlen($plain) > self::SHOWN_TEXT ? Str::limit($plain, self::TOOLTIP_TEXT) : null,
        ];
    }

    /**
     * @return array{badges: list<array{label: string, color: ?string}>, more: ?int}
     */
    private function badges(Company $company, CustomAttribute $attribute, ?int $shown = self::SHOWN_BADGES): array
    {
        $labels = array_values(array_filter(CellKind::isSortable(CustomAttributeType::from($attribute->type))
            ? [$this->choice->resolve($company, $attribute)]
            : $this->choices->resolve($company, $attribute), static fn (mixed $label): bool => is_string($label) && $label !== ''));
        $colors = $attribute->settings->enable_option_colors
            ? $attribute->options->mapWithKeys(static fn ($option): array => [$option->name => $option->settings->color])->filter()->all()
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
     * @param  Collection<int, Company>  $companies
     * @return array<string, array{records?: array<int, array<string, mixed>>, more?: ?int}>
     */
    private function records(Collection $companies, CustomAttribute $attribute): array
    {
        $entity = Entities::getEntity((string) $attribute->targetEntityType());

        if (! $entity instanceof EntityConfigurationData) {
            return [];
        }

        $linked = $companies->mapWithKeys(fn (Company $company): array => [$company->getKey() => $this->linkedIds($company, $attribute)]);
        $keyName = $entity->createModelInstance()->getKeyName();
        $existing = $entity->newQuery()->whereKey($linked->flatten()->unique()->values()->all())->pluck($keyName)->flip();
        $shown = $linked->map(static fn (array $ids): array => array_values(array_filter($ids, $existing->has(...))));
        $first = $this->chips->withAvatarRelations($entity, $entity->newQuery()->whereKey($shown->map(static fn (array $ids): ?string => $ids[0] ?? null)->filter()->unique()->values()->all())->get())->keyBy($keyName);

        return $companies->mapWithKeys(function (Company $company) use ($attribute, $entity, $first, $shown): array {
            $ids = $shown[$company->getKey()];

            return [$company->getKey() => $ids === [] ? [] : [
                'records' => $this->withIconPaths($this->chips->chips($entity, array_filter([$first->get($ids[0])]), [$ids[0]], $this->chips->provenance($company, $attribute))),
                'more' => count($ids) > 1 ? count($ids) - 1 : null,
            ]];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function linkedRecords(Company $company, CustomAttribute $attribute): array
    {
        return $this->withIconPaths($this->chips->build(
            Entities::getEntity((string) $attribute->targetEntityType()),
            $this->linkedIds($company, $attribute),
            $this->chips->provenance($company, $attribute),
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
    private function linkedIds(Company $company, CustomAttribute $attribute): array
    {
        return array_values(array_unique(array_filter(
            Arr::flatten([$company->getCustomAttributeValue($attribute)]),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        )));
    }

    /**
     * @return array<string, string>
     */
    private function marks(Company $company, CustomAttribute $attribute): array
    {
        return $this->decoded([...SourceMark::cellAttributes($company, $attribute), ...ValueMenuTarget::attributes($company, $attribute)]);
    }

    /**
     * The package writes these for Blade, which prints them unescaped, and React escapes for itself.
     *
     * @param  array<string, string|bool>  $marks
     * @return array<string, string>
     */
    private function decoded(array $marks): array
    {
        return array_map(static fn (string|bool $value): string => is_string($value) ? html_entity_decode($value, ENT_QUOTES | ENT_HTML5) : '1', $marks);
    }
}
