<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentSource;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RemoveEnrichedData;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Kinds\CompanyProfile;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EnrichAction extends Action
{
    private const array REFUSALS = ['allowance', 'not_eligible', 'not_found', 'forbidden'];

    /** @var array<string, mixed>|null */
    private ?array $item = null;

    public static function getDefaultName(): string
    {
        return 'enrich';
    }

    public static function remove(): Action
    {
        return Action::make('removeEnrichedData')
            ->label(__('enrichment::enrichment.remove.action'))
            ->tooltip(__('enrichment::enrichment.remove.action'))
            ->button()
            ->hiddenLabel(fn (ViewPeople|ViewCompany $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-eraser')
            ->visible(fn (People|Company $record, ViewPeople|ViewCompany $livewire): bool => Filament::auth()->user()?->can('update', $record) === true
                && $livewire->enrichedMarks->removable())
            ->requiresConfirmation()
            ->modalHeading(__('enrichment::enrichment.remove.heading'))
            ->modalDescription(fn (People|Company $record): string => $record instanceof Company
                ? __('enrichment::enrichment.companies.remove') : __('enrichment::enrichment.remove.description'))
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'))
            ->modalSubmitActionLabel(__('enrichment::enrichment.remove.confirm'))
            ->action(function (People|Company $record, ViewPeople|ViewCompany $livewire): void {
                /** @var User $user */
                $user = Filament::auth()->user();
                resolve(RemoveEnrichedData::class)->execute($user, $record);
                self::reload($record, $livewire);
                Notification::make()->success()->title(__('enrichment::enrichment.remove.removed'))->send();
            });
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('enrichment::enrichment.action'))
            ->tooltip(__('enrichment::enrichment.action'))
            ->button()
            ->hiddenLabel(fn (ViewPeople|ViewCompany $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon(fn (People|Company $record): string => $record instanceof Company ? 'lucide-building-2' : 'lucide-user-search')
            ->visible(fn (People|Company $record): bool => $record instanceof Company
                ? resolve(CompanyProfile::class)->offers($this->actor(), $record)
                : resolve(PeopleLinkedIn::class)->offers($this->actor(), $record))
            ->databaseTransaction(false)
            ->modalHeading(fn (): string => $this->findLabel())
            ->modalWidth(Width::Medium)
            ->fillForm(fn (People|Company $record): array => $this->request($record))
            ->modalDescription(fn (): HtmlString => new HtmlString(nl2br(e($this->description()))))
            ->schema([
                Hidden::make('row')->string(),
                Hidden::make('refusal')->string(),
                ViewComponent::make('enrichment::waiting')->visible(fn (): bool => $this->status()?->inFlight() ?? false),
                Radio::make('candidate')->label(__('enrichment::enrichment.profile'))
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('company', 'none'))
                    ->visible(fn (): bool => $this->reviewing())
                    ->options(fn (): array => array_map(
                        static fn (array $candidate): View => view('enrichment::profile', ['candidate' => $candidate]),
                        $this->current()['candidates'] ?? [],
                    )),
                Radio::make('company')->label(__('enrichment::enrichment.company'))
                    ->visible(fn (): bool => $this->reviewing() && $this->waitingCompany() !== null)
                    ->options(fn (): array => $this->companyOptions()),
            ])
            ->modalSubmitAction(fn (Action $action): Action|false => $this->reviewing() || $this->runnable() ? $action : false)
            ->modalSubmitActionLabel(fn (): string => $this->reviewing() ? __('enrichment::enrichment.save') : $this->findLabel())
            ->modalCancelAction(fn (Action $action): Action => $this->reviewing()
                ? $this->makeModalSubmitAction('dismiss', ['dismiss' => true])->label(__('enrichment::enrichment.dismiss')) : $action)
            ->closeModalByClickingAway(fn (): bool => ! $this->reviewing())
            ->closeModalByEscaping(fn (): bool => ! $this->reviewing())
            ->modalCloseButton(fn (): bool => ! $this->reviewing())
            ->action(function (People|Company $record, ViewPeople|ViewCompany $livewire, array $data, array $arguments): void {
                $this->submitReview($record, $livewire, $data, ($arguments['dismiss'] ?? false) === true);
            });
    }

    /** @return array{row: string|null, refusal: string|null, company: string} */
    private function request(People|Company $record): array
    {
        try {
            $item = $this->handle(EnrichmentOperation::Request, [
                'kind' => EnrichmentKind::lookingUp($record)->value, 'record_ids' => [$record->getKey()],
            ])['items'][0] ?? [];
        } catch (DomainException $error) {
            return ['row' => null, 'refusal' => $error->getMessage(), 'company' => 'none'];
        }

        $refusal = in_array($item['error'] ?? null, self::REFUSALS, true) ? $item['error'] : null;

        return ['row' => $item['id'] ?? null, 'refusal' => $refusal ?? (isset($item['id']) ? null : 'stale'), 'company' => 'none'];
    }

    /** @param array<string, mixed> $data */
    private function submitReview(People|Company $person, ViewPeople|ViewCompany $page, array $data, bool $dismiss): void
    {
        $item = $this->current();
        if ($item === null) {
            return;
        }

        try {
            if ($dismiss) {
                $this->handle(EnrichmentOperation::Dismiss, ['ids' => [$item['id']]]);

                return;
            }

            if (! $this->reviewing()) {
                if ($this->run($item)) {
                    self::reload($person, $page);
                }

                return;
            }

            $this->save($person, $page, $item, $data['candidate'] ?? null, $data['company'] ?? 'none');
        } catch (DomainException $error) {
            Notification::make()->warning()->title($this->message($error->getMessage()))->send();
        }
    }

    /** @param array<string, mixed> $item */
    private function save(People|Company $person, ViewPeople|ViewCompany $page, array $item, mixed $candidate, mixed $company): void
    {
        if (! is_numeric($candidate)) {
            throw ValidationException::withMessages([
                "mountedActions.{$this->getNestingIndex()}.data.candidate" => __('enrichment::enrichment.choose'),
            ]);
        }

        $saved = $this->handle(EnrichmentOperation::Apply, ['items' => [array_filter([
            'id' => $item['id'], 'candidate_id' => $item['candidates'][(int) $candidate]['id'] ?? null,
            'company' => ReviewNotice::company($this->waitingCompany(), $company),
        ])]])['items'][0] ?? [];
        if (ReviewNotice::applied($item, $saved, $this->kind())) {
            self::reload($person, $page);
        }
    }

    /** @param array<string, mixed> $item */
    private function run(array $item): bool
    {
        if (! $this->runnable()) {
            Notification::make()->warning()->title($this->message($this->refusal() ?? $item['error'] ?? 'stale'))->send();

            return false;
        }

        $this->handle(EnrichmentOperation::Run, ['ids' => [$item['id']], ...($this->status()?->runnable() ? [] : ['again' => true])]);
        $this->item = null;
        $this->fillData(['row' => $item['id'], 'refusal' => null, 'candidate' => null, 'company' => 'none']);
        if ($this->status()?->inFlight() || $this->reviewing()) {
            $this->halt();
        }

        $after = $this->current() ?? [];
        $outcome = $after === [] ? 'stale' : $this->outcome($after);
        $saved = $outcome === EnrichmentStatus::Applied->value;
        Notification::make()->status($saved ? 'success' : 'warning')->title($this->message($outcome))->send();

        return $saved;
    }

    private function description(): string
    {
        $item = $this->current();
        if ($item === null || $this->refusal() !== null) {
            return $this->message($this->refusal() ?? 'stale');
        }

        if ($this->status()?->inFlight()) {
            return $this->message(($item['error'] ?? null) === 'budget' ? 'budget' : 'waiting');
        }

        if ($this->reviewing()) {
            return __('enrichment::enrichment.review');
        }

        if (! $this->runnable()) {
            return $this->message($this->outcome($item));
        }

        $disclosure = $item['disclosure'];
        $outcome = $item['error'] ?? ($item['status'] === EnrichmentStatus::NoMatch->value ? 'no_match' : null);

        return implode("\n", array_filter([
            $outcome === null ? null : $this->message($outcome),
            $disclosure['notice'],
            __('enrichment::enrichment.sends', [
                'recipients' => implode(', ', $disclosure['recipients']),
                'inputs' => implode(' · ', array_filter([
                    ...$disclosure['emails'] ?? [], $disclosure['domain'] ?? null, $disclosure['linkedin'] ?? null, $disclosure['name'] ?? null, $disclosure['company'] ?? null,
                ])),
            ]),
        ]));
    }

    private function message(string $code): string
    {
        return ReviewNotice::message($code, $this->kind());
    }

    private static function reload(People|Company $record, ViewPeople|ViewCompany $page): void
    {
        // A bare refresh reloads the values without their attribute, which the infolist then lazy-loads.
        $record->refresh()->load('customAttributeValues.customAttribute.options');
        unset($page->enrichedMarks);
        $page->forceRender();
    }

    private function findLabel(): string
    {
        return $this->kind() === EnrichmentKind::CompaniesProfile ? __('enrichment::enrichment.companies.find') : __('enrichment::enrichment.find');
    }

    private function kind(): EnrichmentKind
    {
        $record = $this->getRecord();

        return $record instanceof Company ? EnrichmentKind::CompaniesProfile : EnrichmentKind::PeopleLinkedIn;
    }

    /** @param array<string, mixed> $item */
    private function outcome(array $item): string
    {
        $unchanged = ($item['status'] ?? null) === EnrichmentStatus::Applied->value && ($item['written'] ?? []) === [];

        return $item['error'] ?? ($unchanged ? 'unchanged' : $item['status'] ?? 'stale');
    }

    private function waitingCompany(): ?string
    {
        $candidates = $this->current()['candidates'] ?? [];
        $index = $this->getRawData()['candidate'] ?? null;
        $chosen = is_numeric($index) ? ($candidates[(int) $index] ?? null) : (count($candidates) === 1 ? $candidates[0] : null);
        $company = is_array($chosen) ? ($chosen['values']['company'] ?? null) : null;

        return is_string($company) ? $company : null;
    }

    /** @return array<string, string> */
    private function companyOptions(): array
    {
        $candidates = $this->current()['candidates'] ?? [];
        $index = $this->getRawData()['candidate'] ?? null;
        $name = data_get($candidates[is_numeric($index) ? (int) $index : 0] ?? [], 'profile.company');

        return [
            ...($this->waitingCompany() === ''
                ? ['create' => __('enrichment::enrichment.company_create', ['company' => is_string($name) ? $name : ''])]
                : ['link' => __('enrichment::enrichment.company_link')]),
            'none' => __('enrichment::enrichment.company_none'),
        ];
    }

    private function reviewing(): bool
    {
        return $this->status() === EnrichmentStatus::Review && ($this->current()['candidates'] ?? []) !== [];
    }

    private function runnable(): bool
    {
        return $this->refusal() === null && isset($this->current()['disclosure']) && $this->status()?->runnableAgain() === true;
    }

    private function refusal(): ?string
    {
        $refusal = $this->getRawData()['refusal'] ?? null;

        return is_string($refusal) ? $refusal : null;
    }

    private function status(): ?EnrichmentStatus
    {
        return EnrichmentStatus::tryFrom($this->current()['status'] ?? '');
    }

    /** @return array<string, mixed>|null */
    private function current(): ?array
    {
        $id = $this->getRawData()['row'] ?? null;
        $person = $this->getRecord();
        if (! is_string($id) || ! $person instanceof People && ! $person instanceof Company) {
            return null;
        }

        try {
            $this->item ??= $this->handle(EnrichmentOperation::Get, ['id' => $id]);
        } catch (DomainException) {
            return null;
        }

        return ($this->item['record_id'] ?? null) === $person->getKey() ? $this->item : null;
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

    private function actor(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
