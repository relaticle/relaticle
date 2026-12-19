<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\People;
use App\Models\User;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Relaticle\Enrichment\Actions\RequestEnrichment;
use Relaticle\Enrichment\Actions\RunLinkedInLookup;
use Relaticle\Enrichment\Actions\SaveLinkedInProfile;
use Relaticle\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;

final class EnrichPersonAction extends Action
{
    private ?LinkedInReview $review = null;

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
            ->hiddenLabel(static fn (ViewPeople $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-user-search')
            ->visible(static fn (People $record, LinkedInPilot $pilot): bool => $pilot->destination(self::actor(), $record) !== null)
            ->databaseTransaction(false)
            ->modalHeading(__('enrichment::enrichment.find'))
            ->modalWidth(Width::Medium)
            ->fillForm(static function (People $record, RequestEnrichment $request): array {
                try {
                    return ['run' => $request->execute(self::actor(), $record)->id];
                } catch (DomainException $error) {
                    return $error->getMessage() === 'restricted' ? [] : ['run' => $error->getMessage()];
                }
            })
            // Filament clones an action that a second schema component picks up, so every closure reads
            // state from the injected instance that is mounted, never from $this.
            ->modalDescription(static fn (EnrichPersonAction $enrich, People $record, LinkedInPilot $pilot): HtmlString => new HtmlString(nl2br(e($enrich->descriptionFor($record, $pilot)))))
            ->schema(static fn (EnrichPersonAction $enrich): array => [
                Hidden::make('run')->string(),
                Radio::make('candidate')->label(__('enrichment::enrichment.profile'))
                    ->visible(static fn (): bool => $enrich->reviewing())
                    ->options(static fn (): array => array_map(
                        static fn (LinkedInSuggestion $suggestion): View => view('enrichment::profile', ['suggestion' => $suggestion]),
                        $enrich->current()->suggestions,
                    )),
            ])
            ->modalSubmitAction(static fn (EnrichPersonAction $enrich, Action $action): Action|false => $enrich->current()?->suggestions === [] || $enrich->reviewing() ? $action : false)
            ->modalSubmitActionLabel(static fn (EnrichPersonAction $enrich): string => $enrich->reviewing() ? __('enrichment::enrichment.save') : __('enrichment::enrichment.find'))
            ->modalCancelAction(static fn (EnrichPersonAction $enrich, Action $action): Action => $enrich->reviewing()
                ? $enrich->makeModalSubmitAction('dismiss', ['dismiss' => true])->label(__('enrichment::enrichment.dismiss')) : $action)
            ->closeModalByClickingAway(static fn (EnrichPersonAction $enrich): bool => ! $enrich->reviewing())
            ->closeModalByEscaping(static fn (EnrichPersonAction $enrich): bool => ! $enrich->reviewing())
            ->modalCloseButton(static fn (EnrichPersonAction $enrich): bool => ! $enrich->reviewing())
            ->action(static function (EnrichPersonAction $enrich, People $record, ViewPeople $livewire, array $data, array $arguments): void {
                $enrich->submitReview($record, $livewire, $data['run'] ?? '', $data['candidate'] ?? null, ($arguments['dismiss'] ?? false) === true);
            });
    }

    private function submitReview(People $person, ViewPeople $page, string $id, ?int $candidate, bool $dismiss): void
    {
        $user = self::actor();
        if ($dismiss) {
            LinkedInReview::discard($user, $person, $id);

            return;
        }

        try {
            $review = $this->current();
            throw_if(! $review instanceof LinkedInReview, DomainException::class, 'expired');

            if ($review->suggestions === []) {
                $this->review = resolve(RunLinkedInLookup::class)->execute($user, $person, $id);
                $this->fillData(['run' => $this->review->id, 'candidate' => null]);
                $this->halt();
            }

            throw_unless($this->reviewing(), DomainException::class, 'changed');

            if ($candidate === null) {
                throw ValidationException::withMessages([
                    "mountedActions.{$this->getNestingIndex()}.data.candidate" => __('enrichment::enrichment.choose'),
                ]);
            }

            resolve(SaveLinkedInProfile::class)->execute($user, $person, $id, $candidate);
            $person->refresh();
            $page->forceRender();
            Notification::make()->success()->title(__('enrichment::enrichment.saved'))->send();
        } catch (DomainException $error) {
            LinkedInReview::discard($user, $person, $id);
            Notification::make()->warning()->title(__('enrichment::enrichment.'.$error->getMessage()))->send();
        }
    }

    private function descriptionFor(People $person, LinkedInPilot $pilot): string
    {
        $id = $this->getRawData()['run'] ?? null;
        if (! is_string($id)) {
            return __('enrichment::enrichment.restricted');
        }

        if (in_array($id, ['limit', 'busy'], true)) {
            return __('enrichment::enrichment.'.$id);
        }

        $inputs = $pilot->inputs(self::actor(), $person);
        if (! $this->current() instanceof LinkedInReview) {
            return __('enrichment::enrichment.expired');
        }

        if (! $inputs instanceof LookupInputs || $this->current()->fingerprint !== $inputs->fingerprint()) {
            return __('enrichment::enrichment.changed');
        }

        if ($this->current()->suggestions !== []) {
            return $this->reviewing() ? __('enrichment::enrichment.review') : __('enrichment::enrichment.restricted');
        }

        return implode("\n", array_filter([
            __('enrichment::enrichment.live', ['limit' => LinkedInPilot::allowance($person->workspace_id)]),
            __('enrichment::enrichment.email', ['email' => $inputs->email]),
            $inputs->name ? __('enrichment::enrichment.fallback', ['inputs' => implode(' · ', array_filter([$inputs->name, $inputs->company]))]) : null,
        ]));
    }

    private function reviewing(): bool
    {
        $review = $this->current();
        if (! $review instanceof LinkedInReview || ! $review->suggestions) {
            return false;
        }

        return once(function () use ($review): bool {
            $person = $this->getRecord();
            $pilot = resolve(LinkedInPilot::class);

            return $person instanceof People && $pilot->inputs(self::actor(), $person)?->fingerprint() === $review->fingerprint
                && ! $pilot->suppressed(...array_column($review->suggestions, 'url'));
        });
    }

    private function current(): ?LinkedInReview
    {
        $id = $this->getRawData()['run'] ?? null;
        $person = $this->getRecord();

        return is_string($id) && $person instanceof People
            ? $this->review ??= LinkedInReview::get(self::actor(), $person, $id) : null;
    }

    private static function actor(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
