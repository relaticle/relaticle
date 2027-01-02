<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Contracts\Entitlements;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Enums\CustomAttributes\PeopleField;
use App\Filament\Components\Infolists\RecordDetails;
use App\Filament\Components\RecordChip;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Livewire\App\Concerns\ListsCommands;
use App\Livewire\App\Concerns\ListsMeetings;
use App\Livewire\App\Concerns\MountsCommandForms;
use App\Livewire\BaseLivewireComponent;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Favorite;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Workspace;
use App\Queries\Crm\RecentRecordsQuery;
use App\Queries\Crm\SearchRecordsQuery;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\RecentRecords;
use Filament\Facades\Filament;
use Filament\Infolists\Components\Entry;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Async;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

/**
 * @phpstan-type RecordRow array{key: string, kind: 'record', type: string, id: string, name: string, html: string, hint: ?string, favorite: bool, url: ?string, linkable: bool, copy: ?string}
 */
final class CommandMenu extends BaseLivewireComponent
{
    use ListsCommands;
    use ListsMeetings;
    use MountsCommandForms;

    private const int ROW_LIMIT = 20;

    #[Locked]
    public ?string $pageRecordType = null;

    #[Locked]
    public ?string $pageRecordId = null;

    // A paused workspace keeps its billing page, which must not become a way to read or create records.
    public static function isAvailable(): bool
    {
        $workspace = Filament::getTenant();

        return $workspace instanceof Workspace && resolve(Entitlements::class)->allowsAccess($workspace);
    }

    public function mount(string $pageUrl = ''): void
    {
        $reference = resolve(CanonicalRecordUrl::class)->parse($pageUrl);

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
        if ($type === 'meeting') {
            return $this->meetingPreview($id);
        }

        $record = $this->findRecord($type, $id);

        if (! $record instanceof Model) {
            return null;
        }

        return view('livewire.app.command-menu.preview', [
            'record' => $record,
            'entity' => CrmEntity::from($type),
            'details' => $this->details($record),
        ])->render();
    }

    public function render(): View
    {
        return view('livewire.app.command-menu.index');
    }

    protected function pageRecord(): Company|People|Opportunity|null
    {
        /** @var Company|People|Opportunity|null */
        return $this->findRecord($this->pageRecordType, $this->pageRecordId);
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

        /** @var list<RecordRow> */
        return $records->map(function (Model $record) use ($workspace, $urls, $favorites): array {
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
                'hint' => $address ?? ($record->isRelation('company') ? $record->getRelationValue('company')?->name : null),
                'favorite' => $favorites->has($record->getKey()),
                'url' => $urls->build($entity, (string) $record->getKey(), $workspace),
                'linkable' => in_array($entity, CrmEntity::linkable(), true),
                'copy' => $address,
            ];
        })->values()->all();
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

        $value = $record instanceof People
            ? $record->customAttributeValues->firstWhere('customAttribute.code', PeopleField::EMAILS->value)
            : null;

        return $value instanceof CustomAttributeValue ? Collection::wrap($value->getValue())->first() : null;
    }

    // The record page's own fields, so a value looks and copies the same in both places. Only the filled ones.
    private function details(Model $record): Schema
    {
        $filled = $this->filledAttributes($record);

        $own = match (true) {
            $record instanceof Company => ViewCompany::nativeDetailEntries(),
            $record instanceof People => ViewPeople::nativeDetailEntries(),
            $record instanceof Opportunity => ViewOpportunity::nativeDetailEntries(),
            default => [],
        };

        $entries = collect($own)
            ->map(fn (Entry $entry): Entry => $entry->visible(fn (mixed $state): bool => filled($state)))
            ->concat(RecordDetails::entries($record, [])->only($filled)->map(fn (Entry $entry): Entry => $entry->extraAttributes([])))
            ->map(fn (Entry $entry): Entry => $record instanceof Note && $entry->getName() === 'custom_attributes.'.NoteField::BODY->value
                ? $entry->hiddenLabel()->beforeLabel(null)
                : $entry->inlineLabel());

        return Schema::make($this)->record($record)->dense()->components($entries->values()->all());
    }

    /**
     * @return Collection<int, string>
     */
    private function filledAttributes(Model $record): Collection
    {
        $record->load('customAttributeValues.customAttribute.options');

        return resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->getAttribute('workspace_id'), $record->getMorphClass())
            ->filter(fn (CustomAttribute $attribute): bool => $attribute->active
                && ! $attribute->settings->encrypted
                && $record instanceof HasCustomAttributes
                && filled($record->getCustomAttributeValue($attribute)))
            ->map(fn (CustomAttribute $attribute): string => $attribute->getFieldName());
    }
}
