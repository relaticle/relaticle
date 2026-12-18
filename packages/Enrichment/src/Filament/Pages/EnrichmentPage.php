<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament\Pages;

use App\Enums\CrmEntity;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CurrentSource;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Relaticle\Enrichment\Actions\AddEnrichedAttribute;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\ReviewNotice;
use Relaticle\Enrichment\Queries\EnrichmentsQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EnrichmentPage extends Page
{
    private const int PER_PAGE = 25;

    protected string $view = 'enrichment::filament.pages.enrichment';

    protected static ?string $slug = 'enrichment';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-user-search';

    protected static ?int $navigationSort = 6;

    public string $kind = EnrichmentKind::PeopleLinkedIn->value;

    public int $reviewPage = 1;

    /** @var array{ids: list<string>, recipients: list<string>, ceiling: int, spent: bool}|null */
    #[Locked]
    public ?array $preview = null;

    /** @var array<string, array<string, mixed>|null> */
    private array $items = [];

    /** @var array<string, array{label: string, attribute: string|null}>|null */
    private ?array $fieldRows = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();
        $workspace = Filament::getTenant()?->getKey();

        return $user instanceof User && is_string($workspace) && EnrichmentAccess::offered($user, $workspace);
    }

    public static function getNavigationLabel(): string
    {
        return __('enrichment::enrichment.page.title');
    }

    public function getTitle(): string
    {
        return __('enrichment::enrichment.page.title');
    }

    public function getSubheading(): string
    {
        $workspace = $this->workspaceId();

        return __('enrichment::enrichment.page.matches', [
            'left' => EnrichmentUsage::for($workspace)->remaining(),
            'total' => EnrichmentGate::allowance($workspace, $this->actor()),
        ]);
    }

    public function updatedKind(): void
    {
        $this->reviewPage = 1;
        $this->fieldRows = null;
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('enrich')
                ->label(fn (): string => __($this->wording('enrich')))
                ->icon(fn (): string => $this->kindCase() === EnrichmentKind::CompaniesProfile ? 'lucide-building-2' : 'lucide-user-search')
                ->databaseTransaction(false)
                ->modalHeading(fn (): string => __($this->wording('enrich')))
                ->modalWidth(Width::Medium)
                ->mountUsing(function (): void {
                    $this->preview = $this->disclose();
                })
                ->modalDescription(fn (): string => $this->previewText())
                ->modalSubmitAction(fn (Action $action): Action|false => ($this->preview['ids'] ?? []) === [] ? false : $action)
                ->modalSubmitActionLabel(fn (): string => __($this->wording('enrich')))
                ->action(function (): void {
                    $this->run();
                }),
        ];
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label(__('enrichment::enrichment.save'))
            ->button()
            ->size(Size::Small)
            ->databaseTransaction(false)
            ->visible(fn (array $arguments): bool => $this->candidate($arguments) !== null)
            ->modalHeading(__('enrichment::enrichment.save'))
            ->modalWidth(Width::Medium)
            ->modalHidden(fn (array $arguments): bool => $this->waitingCompany($arguments) === null)
            ->modalSubmitActionLabel(__('enrichment::enrichment.save'))
            ->schema(fn (array $arguments): array => [
                Radio::make('company')->label(__('enrichment::enrichment.company'))
                    ->options($this->companyOptions($arguments))
                    ->default('none')
                    ->required(),
            ])
            ->action(function (array $arguments, array $data): void {
                $this->save($arguments, $data['company'] ?? null);
            });
    }

    public function dismissAction(): Action
    {
        return Action::make('dismiss')
            ->label(__('enrichment::enrichment.dismiss'))
            ->button()
            ->color('gray')
            ->size(Size::Small)
            ->databaseTransaction(false)
            ->visible(fn (array $arguments): bool => ($this->item($arguments)['status'] ?? null) === EnrichmentStatus::Review->value)
            ->action(function (array $arguments): void {
                $this->dismiss($arguments);
            });
    }

    public function addAttributeAction(): Action
    {
        return Action::make('addAttribute')
            ->label(__('enrichment::enrichment.page.add_attribute'))
            ->button()
            ->color('gray')
            ->size(Size::Small)
            ->databaseTransaction(false)
            ->visible(fn (array $arguments): bool => $this->addable($arguments) instanceof EnrichmentField)
            ->action(function (array $arguments): void {
                $this->addAttribute($arguments);
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['kinds' => EnrichmentKind::lookups(), 'current' => $this->kindCase(), 'fields' => $this->fields(), ...$this->reviews()];
    }

    /** @param array<string, mixed> $arguments */
    private function addAttribute(array $arguments): void
    {
        $field = $this->addable($arguments);
        if (! $field instanceof EnrichmentField) {
            return;
        }

        try {
            $attribute = resolve(AddEnrichedAttribute::class)->execute($this->actor(), $this->kindCase(), $field);
        } catch (ValidationException $error) {
            Notification::make()->warning()->title(Arr::first(Arr::flatten($error->errors())) ?? $error->getMessage())->send();

            return;
        }

        $this->fieldRows = null;
        Notification::make()->success()->title(__('enrichment::enrichment.page.attribute_added', ['name' => $attribute->name]))->send();
    }

    /** @param array<string, mixed> $arguments */
    private function addable(array $arguments): ?EnrichmentField
    {
        $field = EnrichmentField::tryFrom(is_string($arguments['field'] ?? null) ? $arguments['field'] : '');
        $fields = $this->fields();

        return $field instanceof EnrichmentField && array_key_exists($field->value, $fields) && $fields[$field->value]['attribute'] === null ? $field : null;
    }

    /** @return array<string, array{label: string, attribute: string|null}> */
    private function fields(): array
    {
        return $this->fieldRows ??= $this->addableFields();
    }

    /** @return array<string, array{label: string, attribute: string|null}> */
    private function addableFields(): array
    {
        if (! $this->actor()->hasWorkspaceCapability($this->workspaceId(), WorkspaceCapability::FieldsManage)) {
            return [];
        }

        $kind = $this->kindCase();
        $mapped = CustomAttribute::query()->where('entity_type', $kind->entityType())->get()
            ->mapWithKeys(static fn (CustomAttribute $attribute): array => [
                (string) AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom()?->value => $attribute->name,
            ]);

        $fields = [];
        foreach (EnrichmentField::of($kind) as $field) {
            $fields[$field->value] = ['label' => $field->label(), 'attribute' => $mapped->get($field->value)];
        }

        return $fields;
    }

    /** @param array<string, mixed> $arguments */
    private function save(array $arguments, mixed $company): void
    {
        $item = $this->item($arguments);
        $candidate = $this->candidate($arguments);
        if ($item === null || $candidate === null) {
            return;
        }

        try {
            $after = $this->handle(EnrichmentOperation::Apply, ['items' => [array_filter([
                'id' => $item['id'], 'candidate_id' => $candidate['id'],
                'company' => ReviewNotice::company($this->waitingCompany($arguments), $company),
            ])]])['items'][0] ?? [];
            ReviewNotice::applied($item, $after, $this->kindCase());
        } catch (DomainException $error) {
            Notification::make()->warning()->title(ReviewNotice::message($error->getMessage(), $this->kindCase()))->send();
        }

        $this->items = [];
    }

    /** @param array<string, mixed> $arguments */
    private function dismiss(array $arguments): void
    {
        $item = $this->item($arguments);
        if ($item === null) {
            return;
        }

        try {
            $after = $this->handle(EnrichmentOperation::Dismiss, ['ids' => [$item['id']]])['items'][0] ?? [];
        } catch (DomainException $error) {
            $after = ['error' => $error->getMessage()];
        }

        $this->items = [];
        if (($after['status'] ?? null) !== EnrichmentStatus::Dismissed->value) {
            Notification::make()->warning()->title(ReviewNotice::message($after['error'] ?? 'stale', $this->kindCase()))->send();

            return;
        }

        Notification::make()->success()->title(__('enrichment::enrichment.page.dismissed'))->send();
    }

    private function run(): void
    {
        $ids = $this->preview['ids'] ?? [];
        $this->preview = null;
        $queued = 0;
        $spent = false;
        foreach (array_chunk($ids, RequestEnrichments::MAX_ITEMS) as $chunk) {
            foreach ($this->handle(EnrichmentOperation::Run, ['ids' => $chunk])['items'] as $item) {
                $queued += ($item['status'] ?? null) === EnrichmentStatus::Queued->value && ! isset($item['error']) ? 1 : 0;
                $spent = $spent || ($item['error'] ?? null) === 'allowance';
            }
        }

        Notification::make()->success()->title(trans_choice($this->wording('queued'), $queued, ['count' => $queued]))->send();
        if ($spent) {
            Notification::make()->warning()->title(ReviewNotice::message('allowance'))->send();
        }
    }

    private function previewText(): string
    {
        $preview = $this->preview ?? ['ids' => [], 'recipients' => [], 'ceiling' => 0, 'spent' => false];
        $count = count($preview['ids']);

        return implode(' ', array_filter([
            trans_choice($this->wording('qualify'), $count, ['count' => $count]),
            $count === 0 ? null : $this->disclosure($preview['recipients'], $preview['ceiling']),
            $preview['spent'] ? ReviewNotice::message('allowance') : null,
        ]));
    }

    /** @param list<string> $recipients */
    private function disclosure(array $recipients, int $ceilingMicro): string
    {
        return __('enrichment::enrichment.page.preview', [
            'recipients' => implode(', ', $recipients),
            'cost' => Number::currency($ceilingMicro / 1_000_000, 'USD'),
            'left' => EnrichmentUsage::for($this->workspaceId())->remaining(),
        ]);
    }

    /** @return array{ids: list<string>, recipients: list<string>, ceiling: int, spent: bool} */
    private function disclose(): array
    {
        $kind = $this->kindCase();
        $records = resolve(EnrichmentsQuery::class)->openRecordIds($this->actor(), $this->workspaceId(), $kind);
        $preview = ['ids' => [], 'recipients' => [], 'ceiling' => 0, 'spent' => false];
        foreach (array_chunk($records, RequestEnrichments::MAX_ITEMS) as $chunk) {
            foreach ($this->handle(EnrichmentOperation::Request, ['kind' => $kind->value, 'record_ids' => $chunk])['items'] as $item) {
                $refused = ($item['error'] ?? null) === 'allowance';
                $preview['spent'] = $preview['spent'] || $refused;
                if ($refused || ! isset($item['disclosure']) || EnrichmentStatus::tryFrom($item['status'] ?? '')?->runnable() !== true) {
                    continue;
                }

                $preview['ids'][] = $item['id'];
                $recipients = is_array($item['disclosure']['recipients'] ?? null) ? array_filter($item['disclosure']['recipients'], is_string(...)) : [];
                $preview['recipients'] = array_values(array_unique([...$preview['recipients'], ...$recipients]));
                $preview['ceiling'] += $item['disclosure']['ceiling_micro'];
            }
        }

        return $preview;
    }

    /** @return array{reviews: list<array<string, mixed>>, total: int, page: int, hasMore: bool} */
    private function reviews(): array
    {
        $kind = $this->kindCase();
        $list = $this->reviewList($kind);
        $model = $kind->model();
        $records = $model::query()->withoutGlobalScope(SoftDeletingScope::class)->whereKey(array_column($list['items'], 'record_id'))
            ->get()->keyBy(fn (Model $record): string => $record->getKey());
        $title = CrmEntity::tryFromModel(new $model)?->titleColumn() ?? 'name';
        $resource = Filament::getModelResource($model);

        $reviews = [];
        foreach ($list['items'] as $item) {
            $this->items[$item['id']] = $item;
            $record = $records->get($item['record_id']);
            $error = $item['error'] ?? null;
            $reviews[] = [
                'id' => $item['id'],
                'name' => $record?->getAttribute($title),
                'url' => $record instanceof Model && (! method_exists($record, 'trashed') || ! $record->trashed()) ? $resource::getUrl('view', ['record' => $record]) : null,
                'notice' => match ($error) {
                    null => null,
                    'stale' => __('enrichment::enrichment.page.stale'),
                    default => ReviewNotice::message($error, $kind),
                },
                'candidates' => $item['candidates'] ?? [],
            ];
        }

        return ['reviews' => $reviews, 'total' => $list['total'], 'page' => $list['page'], 'hasMore' => $list['has_more']];
    }

    /** @return array<string, mixed> */
    private function reviewList(EnrichmentKind $kind): array
    {
        $fetch = fn (): array => $this->handle(EnrichmentOperation::List, [
            'status' => EnrichmentStatus::Review->value, 'kind' => $kind->value, 'per_page' => self::PER_PAGE, 'page' => max(1, $this->reviewPage),
        ]);

        $list = $fetch();
        if ($list['items'] === [] && $list['total'] > 0 && $this->reviewPage > 1) {
            $this->reviewPage = (int) ceil($list['total'] / self::PER_PAGE);
            $list = $fetch();
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function item(array $arguments): ?array
    {
        $id = $arguments['id'] ?? null;
        if (! is_string($id)) {
            return null;
        }

        if (! array_key_exists($id, $this->items)) {
            try {
                $this->items[$id] = $this->handle(EnrichmentOperation::Get, ['id' => $id]);
            } catch (DomainException) {
                $this->items[$id] = null;
            }
        }

        return $this->items[$id];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function candidate(array $arguments): ?array
    {
        $item = $this->item($arguments);
        if (($item['status'] ?? null) !== EnrichmentStatus::Review->value) {
            return null;
        }

        return array_find($item['candidates'] ?? [], static fn (array $candidate): bool => $candidate['id'] === ($arguments['candidate'] ?? null));
    }

    /** @param array<string, mixed> $arguments */
    private function waitingCompany(array $arguments): ?string
    {
        $company = $this->candidate($arguments)['values']['company'] ?? null;

        return is_string($company) ? $company : null;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, string>
     */
    private function companyOptions(array $arguments): array
    {
        $name = data_get($this->candidate($arguments) ?? [], 'profile.company');

        return [
            ...($this->waitingCompany($arguments) === ''
                ? ['create' => __('enrichment::enrichment.company_create', ['company' => is_string($name) ? $name : ''])]
                : ['link' => __('enrichment::enrichment.company_link')]),
            'none' => __('enrichment::enrichment.company_none'),
        ];
    }

    private function wording(string $key): string
    {
        return "enrichment::enrichment.page.{$key}".($this->kindCase() === EnrichmentKind::CompaniesProfile ? '_companies' : '');
    }

    private function kindCase(): EnrichmentKind
    {
        $kind = EnrichmentKind::tryFrom($this->kind);

        return in_array($kind, EnrichmentKind::lookups(), true) ? $kind : EnrichmentKind::PeopleLinkedIn;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function handle(EnrichmentOperation $operation, array $input): array
    {
        try {
            return resolve(HandleEnrichment::class)->execute($this->actor(), $operation, $input, CurrentSource::get());
        } catch (HttpException $error) {
            throw new DomainException('forbidden', previous: $error);
        }
    }

    private function workspaceId(): string
    {
        $workspace = Filament::getTenant()?->getKey();
        abort_unless(is_string($workspace), 403);

        return $workspace;
    }

    private function actor(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
