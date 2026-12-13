<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Enrichment\Filament;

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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Relaticle\Cloud\Enrichment\Actions\RunLinkedInLookup;
use Relaticle\Cloud\Enrichment\Actions\SaveLinkedInProfile;
use Relaticle\Cloud\Enrichment\Data\LinkedInSuggestion;
use Relaticle\Cloud\Enrichment\Data\LookupInputs;
use Relaticle\Cloud\Enrichment\LinkedInPilot;
use Relaticle\Cloud\Enrichment\LinkedInReview;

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

        $this->label(__('cloud::enrichment.action'))
            ->tooltip(__('cloud::enrichment.action'))
            ->button()
            ->hiddenLabel(fn (ViewPeople $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-user-search')
            ->visible(fn (People $record, LinkedInPilot $pilot): bool => $pilot->destination($this->actor(), $record) !== null)
            ->databaseTransaction(false)
            ->modalHeading(__('cloud::enrichment.find'))
            ->modalWidth(Width::Medium)
            ->fillForm(function (People $record, LinkedInPilot $pilot): array {
                $inputs = $pilot->inputs($this->actor(), $record);
                if (! $inputs instanceof LookupInputs) {
                    return [];
                }

                if (Cache::store('database')->get($pilot->usageKey($record), 0) >= LinkedInPilot::LIMIT) {
                    return ['run' => 'limit'];
                }

                $review = LinkedInReview::lock($record)->get(fn (): LinkedInReview => LinkedInReview::start($this->actor(), $record, $inputs));

                return ['run' => $review ? $review->id : 'busy'];
            })
            ->modalDescription(fn (People $record, LinkedInPilot $pilot): HtmlString => new HtmlString(nl2br(e($this->descriptionFor($record, $pilot)))))
            ->schema([
                Hidden::make('run')->string(),
                Radio::make('candidate')->label(__('cloud::enrichment.profile'))
                    ->visible(fn (): bool => $this->reviewing())
                    ->options(fn (): array => array_map($this->profile(...), $this->current()->suggestions)),
            ])
            ->modalSubmitAction(fn (Action $action): Action|false => $this->current()?->suggestions === [] || $this->reviewing() ? $action : false)
            ->modalSubmitActionLabel(fn (): string => $this->reviewing() ? __('cloud::enrichment.save') : __('cloud::enrichment.find'))
            ->modalCancelAction(fn (Action $action): Action => $this->reviewing()
                ? $this->makeModalSubmitAction('dismiss', ['dismiss' => true])->label(__('cloud::enrichment.dismiss')) : $action)
            ->closeModalByClickingAway(fn (): bool => ! $this->reviewing())
            ->closeModalByEscaping(fn (): bool => ! $this->reviewing())
            ->modalCloseButton(fn (): bool => ! $this->reviewing())
            ->action(function (People $record, ViewPeople $livewire, array $data, array $arguments): void {
                $this->submitReview($record, $livewire, $data['run'] ?? '', $data['candidate'] ?? null, ($arguments['dismiss'] ?? false) === true);
            });
    }

    private function submitReview(People $person, ViewPeople $page, string $id, ?int $candidate, bool $dismiss): void
    {
        $user = $this->actor();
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
                    "mountedActions.{$this->getNestingIndex()}.data.candidate" => __('cloud::enrichment.choose'),
                ]);
            }

            resolve(SaveLinkedInProfile::class)->execute($user, $person, $id, $candidate);
            $person->refresh();
            $page->forceRender();
            Notification::make()->success()->title(__('cloud::enrichment.saved'))->send();
        } catch (DomainException $error) {
            LinkedInReview::discard($user, $person, $id);
            Notification::make()->warning()->title(__('cloud::enrichment.'.$error->getMessage()))->send();
        }
    }

    private function descriptionFor(People $person, LinkedInPilot $pilot): string
    {
        $id = $this->getRawData()['run'] ?? null;
        if (! is_string($id)) {
            return __('cloud::enrichment.restricted');
        }

        if (in_array($id, ['limit', 'busy'], true)) {
            return __('cloud::enrichment.'.$id);
        }

        $inputs = $pilot->inputs($this->actor(), $person);
        if (! $this->current() instanceof LinkedInReview) {
            return __('cloud::enrichment.expired');
        }

        if (! $inputs instanceof LookupInputs || $this->current()->fingerprint !== $inputs->fingerprint()) {
            return __('cloud::enrichment.changed');
        }

        if ($this->current()->suggestions !== []) {
            return $this->reviewing() ? __('cloud::enrichment.review') : __('cloud::enrichment.restricted');
        }

        return implode("\n", array_filter([
            __('cloud::enrichment.simulation', ['limit' => LinkedInPilot::LIMIT]),
            __('cloud::enrichment.email', ['email' => $inputs->email]),
            $inputs->name ? __('cloud::enrichment.fallback', ['inputs' => implode(' · ', array_filter([$inputs->name, $inputs->company]))]) : null,
        ]));
    }

    private function profile(LinkedInSuggestion $suggestion): View
    {
        $photo = Storage::disk('local')->get('private/linkedin-simulation/'.hash('sha256', $suggestion->url).'.jpg');

        return view('cloud::enrichment.profile', [
            'suggestion' => $suggestion,
            'portrait' => $photo && strlen($photo) <= 32768 && str_starts_with($photo, "\xff\xd8\xff")
                ? 'data:image/jpeg;base64,'.base64_encode($photo) : null,
        ]);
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

            return $person instanceof People && $pilot->inputs($this->actor(), $person)?->fingerprint() === $review->fingerprint
                && ! array_any($review->suggestions, fn (LinkedInSuggestion $profile): bool => $pilot->suppressed($profile->url));
        });
    }

    private function current(): ?LinkedInReview
    {
        $id = $this->getRawData()['run'] ?? null;
        $person = $this->getRecord();

        return is_string($id) && $person instanceof People
            ? $this->review ??= LinkedInReview::get($this->actor(), $person, $id) : null;
    }

    private function actor(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
