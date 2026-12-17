<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentSource;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentOperation;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('enrichment::enrichment.action'))
            ->tooltip(__('enrichment::enrichment.action'))
            ->button()
            ->hiddenLabel(fn (ViewPeople $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-user-search')
            ->visible(fn (People $record, PeopleLinkedIn $kind): bool => $kind->offers($this->actor(), $record))
            ->databaseTransaction(false)
            ->modalHeading(__('enrichment::enrichment.find'))
            ->modalWidth(Width::Medium)
            ->fillForm(fn (People $record): array => $this->request($record))
            ->modalDescription(fn (): HtmlString => new HtmlString(nl2br(e($this->description()))))
            ->schema([
                Hidden::make('row')->string(),
                Hidden::make('refusal')->string(),
                ViewComponent::make('enrichment::waiting')->visible(fn (): bool => $this->status()?->inFlight() ?? false),
                Radio::make('candidate')->label(__('enrichment::enrichment.profile'))
                    ->visible(fn (): bool => $this->reviewing())
                    ->options(fn (): array => array_map(
                        static fn (array $candidate): View => view('enrichment::profile', ['candidate' => $candidate]),
                        $this->current()['candidates'] ?? [],
                    )),
            ])
            ->modalSubmitAction(fn (Action $action): Action|false => $this->reviewing() || $this->runnable() ? $action : false)
            ->modalSubmitActionLabel(fn (): string => $this->reviewing() ? __('enrichment::enrichment.save') : __('enrichment::enrichment.find'))
            ->modalCancelAction(fn (Action $action): Action => $this->reviewing()
                ? $this->makeModalSubmitAction('dismiss', ['dismiss' => true])->label(__('enrichment::enrichment.dismiss')) : $action)
            ->closeModalByClickingAway(fn (): bool => ! $this->reviewing())
            ->closeModalByEscaping(fn (): bool => ! $this->reviewing())
            ->modalCloseButton(fn (): bool => ! $this->reviewing())
            ->action(function (People $record, ViewPeople $livewire, array $data, array $arguments): void {
                $this->submitReview($record, $livewire, $data['candidate'] ?? null, ($arguments['dismiss'] ?? false) === true);
            });
    }

    /** @return array{row: string|null, refusal: string|null} */
    private function request(People $person): array
    {
        try {
            $item = $this->handle(EnrichmentOperation::Request, [
                'kind' => EnrichmentKind::PeopleLinkedIn->value, 'record_ids' => [$person->getKey()],
            ])['items'][0] ?? [];
        } catch (DomainException $error) {
            return ['row' => null, 'refusal' => $error->getMessage()];
        }

        $refusal = in_array($item['error'] ?? null, self::REFUSALS, true) ? $item['error'] : null;

        return ['row' => $item['id'] ?? null, 'refusal' => $refusal ?? (isset($item['id']) ? null : 'stale')];
    }

    private function submitReview(People $person, ViewPeople $page, mixed $candidate, bool $dismiss): void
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
                $this->run($item);

                return;
            }

            $this->save($person, $page, $item, $candidate);
        } catch (DomainException $error) {
            Notification::make()->warning()->title($this->message($error->getMessage()))->send();
        }
    }

    /** @param array<string, mixed> $item */
    private function save(People $person, ViewPeople $page, array $item, mixed $candidate): void
    {
        if (! is_numeric($candidate)) {
            throw ValidationException::withMessages([
                "mountedActions.{$this->getNestingIndex()}.data.candidate" => __('enrichment::enrichment.choose'),
            ]);
        }

        $saved = $this->handle(EnrichmentOperation::Apply, ['items' => [array_filter([
            'id' => $item['id'], 'candidate_id' => $item['candidates'][(int) $candidate]['id'] ?? null,
        ])]])['items'][0] ?? [];
        if (($saved['status'] ?? null) !== EnrichmentStatus::Applied->value) {
            Notification::make()->warning()->title($this->message($saved['error'] ?? 'stale'))->send();

            return;
        }

        $person->refresh();
        $page->forceRender();
        Notification::make()->success()->title(__('enrichment::enrichment.saved'))->send();
    }

    /** @param array<string, mixed> $item */
    private function run(array $item): void
    {
        if (! $this->runnable()) {
            Notification::make()->warning()->title($this->message($this->refusal() ?? $item['error'] ?? 'stale'))->send();

            return;
        }

        $this->handle(EnrichmentOperation::Run, ['ids' => [$item['id']], ...($this->status()?->runnable() ? [] : ['again' => true])]);
        $this->item = null;
        $this->fillData(['row' => $item['id'], 'refusal' => null, 'candidate' => null]);
        if ($this->status()?->inFlight() || $this->reviewing()) {
            $this->halt();
        }

        $after = $this->current() ?? [];
        Notification::make()->warning()->title($this->message($after['error'] ?? $after['status'] ?? 'stale'))->send();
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
            return $this->message($item['error'] ?? $item['status']);
        }

        $disclosure = $item['disclosure'];
        $outcome = $item['error'] ?? ($item['status'] === EnrichmentStatus::NoMatch->value ? 'no_match' : null);

        return implode("\n", array_filter([
            $outcome === null ? null : $this->message($outcome),
            $disclosure['notice'],
            __('enrichment::enrichment.sends', [
                'recipients' => implode(', ', $disclosure['recipients']),
                'inputs' => implode(' · ', array_filter([...$disclosure['emails'] ?? [], $disclosure['linkedin'] ?? null, $disclosure['name'] ?? null, $disclosure['company'] ?? null])),
            ]),
        ]));
    }

    private function message(string $code): string
    {
        return __('enrichment::enrichment.'.match ($code) {
            'restricted', 'not_eligible' => 'restricted',
            'allowance', 'budget', 'ceiling', 'failed', 'no_match', 'waiting' => $code,
            'rate_limited', EnrichmentStatus::Queued->value, EnrichmentStatus::Running->value => 'waiting',
            EnrichmentStatus::Applied->value => 'saved',
            default => 'stale',
        });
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
        if (! is_string($id) || ! $person instanceof People) {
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
