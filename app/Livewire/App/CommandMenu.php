<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Filament\Components\RecordChip;
use App\Livewire\BaseLivewireComponent;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Workspace;
use App\Queries\Crm\RecentRecordsQuery;
use App\Queries\Crm\SearchRecordsQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\RecentRecords;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Async;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;

/**
 * @phpstan-type RecordRow array{key: string, kind: 'record', type: string, id: string, name: string, html: string, hint: ?string, label: string, favorite: bool, url: ?string, linkable: bool, copy: ?string}
 * @phpstan-type PreviewRow array{label: string, icon: string, value: string, type: string, values?: list<string>}
 */
final class CommandMenu extends BaseLivewireComponent
{
    private const int ROW_LIMIT = 20;

    private const int VALUE_LENGTH = 160;

    #[Locked]
    public ?string $pageRecordType = null;

    #[Locked]
    public ?string $pageRecordId = null;

    public function mount(): void
    {
        $reference = resolve(CanonicalRecordUrl::class)->parse(request()->fullUrl());

        if ($reference !== null && in_array($reference['entity'], CrmEntity::linkable(), true)) {
            $this->pageRecordType = $reference['entity']->value;
            $this->pageRecordId = $reference['id'];
        }
    }

    /**
     * @return list<RecordRow>
     */
    #[Async]
    #[Renderless]
    public function records(string $search, bool $onlyLinkable = false): array
    {
        $user = $this->authUser();
        $entities = $onlyLinkable ? CrmEntity::linkable() : CrmEntity::cases();
        $found = resolve(SearchRecordsQuery::class)->get($user, $search, $entities, self::ROW_LIMIT);

        if (trim($search) !== '') {
            return $this->rows($found);
        }

        $recent = resolve(RecentRecordsQuery::class)
            ->get($user, resolve(RecentRecords::class)->references((string) $user->currentWorkspace->getKey()));

        return $this->rows($recent->concat($found)
            ->filter(fn (Model $record): bool => in_array(CrmEntity::tryFromModel($record), $entities, true))
            ->unique(fn (Model $record): string => $this->key($record))
            ->take(self::ROW_LIMIT)
            ->values());
    }

    #[Async]
    #[Renderless]
    public function preview(string $type, string $id): ?string
    {
        $record = $this->findRecord($type, $id);

        if (! $record instanceof Model) {
            return null;
        }

        return view('livewire.app.command-menu.preview', [
            'record' => $record,
            'entity' => CrmEntity::from($type),
            'rows' => [...$this->ownRows($record), ...$this->attributeRows($record)],
        ])->render();
    }

    public function render(): View
    {
        return view('livewire.app.command-menu.index');
    }

    protected function findRecord(?string $type, ?string $id): ?Model
    {
        if ($id === null || CrmEntity::tryFrom((string) $type) === null) {
            return null;
        }

        return resolve(RecentRecordsQuery::class)->get($this->authUser(), [['type' => (string) $type, 'id' => $id]])->first();
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return list<RecordRow>
     */
    private function rows(Collection $records): array
    {
        /** @var Workspace $workspace */
        $workspace = Filament::getTenant();
        $urls = resolve(CanonicalRecordUrl::class);
        $favorites = Favorite::query()
            ->ownedBy($this->authUser(), $workspace->getKey())
            ->whereIn('record_id', $records->map->getKey())
            ->pluck('record_id')
            ->flip();

        new EloquentCollection($records->whereInstanceOf(People::class)->all())->load([
            'customAttributeValues' => fn (mixed $values): mixed => $values
                ->whereHas('customAttribute', fn (Builder $attribute): Builder => $attribute->where('code', PeopleField::EMAILS->value))
                ->with('customAttribute'),
        ]);

        return array_values($records->map(function (Model $record) use ($workspace, $urls, $favorites): array {
            /** @var CrmEntity $entity */
            $entity = CrmEntity::tryFromModel($record);
            $name = (string) $record->getAttribute($entity->titleColumn());
            $address = $this->address($record);

            return [
                'key' => $this->key($record),
                'kind' => 'record',
                'type' => $entity->value,
                'id' => (string) $record->getKey(),
                'name' => $name,
                'html' => RecordChip::forRecord($record, $name, 'md')->toHtml(),
                'hint' => $address ?? ($entity === CrmEntity::Company || ! $record->isRelation('company') ? null : $record->getRelationValue('company')?->name),
                'label' => $entity->label(),
                'favorite' => $favorites->has($record->getKey()),
                'url' => $urls->build($entity, (string) $record->getKey(), $workspace),
                'linkable' => in_array($entity, CrmEntity::linkable(), true),
                'copy' => $address,
            ];
        })->all());
    }

    private function key(Model $record): string
    {
        return $record->getMorphClass().':'.$record->getKey();
    }

    private function address(Model $record): ?string
    {
        if ($record instanceof Company) {
            return $record->logoDomain();
        }

        $value = $record instanceof People ? $record->customAttributeValues->first() : null;

        return $value instanceof CustomAttributeValue ? collect($value->getValue())->first() : null;
    }

    /**
     * @return list<PreviewRow>
     */
    private function ownRows(Model $record): array
    {
        return array_values(array_filter([
            $record instanceof Company && $record->accountOwner !== null
                ? ['label' => __('filament/resources/company.fields.account_owner.label'), 'icon' => 'lucide-circle-user', 'value' => $record->accountOwner->name, 'type' => 'text']
                : null,
            ($record instanceof People || $record instanceof Opportunity) && $record->company !== null
                ? ['label' => CrmEntity::Company->label(), 'icon' => CrmEntity::Company->icon(), 'value' => (string) $record->company->name, 'type' => 'text']
                : null,
        ]));
    }

    /**
     * @return list<PreviewRow>
     */
    private function attributeRows(Model $record): array
    {
        $attributes = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->getAttribute('workspace_id'), $record->getMorphClass())
            ->filter(fn (CustomAttribute $attribute): bool => $attribute->active && ! $attribute->settings->encrypted);
        $fields = array_values($attributes->all());
        $icons = $attributes->mapWithKeys(fn (CustomAttribute $attribute): array => [$attribute->code => $attribute->typeIcon()]);
        $formatter = resolve(CustomAttributesDisplayFormatter::class);

        $record->load('customAttributeValues');
        $formatter->primeLinkNames([$record], $fields);

        return array_map(
            fn (array $row): array => [...$row, 'icon' => $icons[$row['code']]],
            $formatter->formatStored($record, $fields, self::VALUE_LENGTH, $this->authUser()->effectiveTimezone()),
        );
    }
}
