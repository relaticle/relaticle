<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Pages;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Enums\BillingStatus;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\LikePattern;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;

#[On('ai-write-completed')]
final class Sequences extends Page
{
    use WithPagination;

    protected string $view = 'sequences::filament.pages.sequences';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-send-horizontal';

    protected static ?int $navigationSort = 7;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $author = '';

    #[Url(history: true)]
    public string $sort = 'created_at';

    #[Url(history: true)]
    public string $direction = 'desc';

    #[Url(history: true)]
    public string $display = 'cards';

    #[Locked]
    public ?string $sequenceId = null;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public ?string $conflictingName = null;

    public string $name = '';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()) && $user->hasVerifiedEmail()
            && $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::RecordsView);
    }

    public static function needsSubscription(): bool
    {
        $workspace = Filament::getTenant();

        return $workspace instanceof Workspace && ! resolve(Entitlements::class)->allowsSequences($workspace);
    }

    public function getView(): string
    {
        return self::needsSubscription() ? 'sequences::filament.pages.subscribe' : parent::getView();
    }

    public static function getNavigationLabel(): string
    {
        return __('sequences::sequences.title');
    }

    public function getTitle(): string
    {
        return self::getNavigationLabel();
    }

    public function getHeadingIcon(): string|BackedEnum|Htmlable|null
    {
        return self::getNavigationIcon();
    }

    public function getViewSwitcher(): ?Htmlable
    {
        return self::needsSubscription() ? null : new HtmlString(view('sequences::components.view-switcher', ['display' => $this->display])->render());
    }

    public function getActiveViewName(): ?string
    {
        if (self::needsSubscription()) {
            return null;
        }

        return $this->display === 'table' ? __('sequences::sequences.table') : __('sequences::sequences.cards');
    }

    public function getHeadingEnd(): ?View
    {
        return self::needsSubscription() ? null : view('sequences::components.phone-actions', ['canCreate' => $this->user()->can('create', Sequence::class)]);
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        if (self::needsSubscription()) {
            return [];
        }

        return [
            Action::make('suppressions')
                ->label(__('sequences::suppressions.title'))
                ->icon('lucide-mail-x')
                ->color('gray')
                ->extraAttributes(['data-open-suppressions' => true])
                ->alpineClickHandler("\$dispatch('open-modal', { id: 'sequence-suppressions' })"),
            Action::make('new')
                ->label(__('sequences::sequences.new'))
                ->icon('lucide-plus')
                ->visible($this->user()->can('create', Sequence::class))
                // Safari leaves a clicked button unfocused, so the closing modal could not return focus to it.
                ->extraAttributes(['data-new-sequence' => true, 'x-on:click.capture' => '$el.focus()'])
                ->action('openDraft'),
        ];
    }

    public function mount(): void
    {
        // Livewire decodes URL values as JSON, turning a literal search like 2.0 into 2.
        $this->search = request()->string('search', '', strict: true)->toString();
    }

    public function updating(string $property, mixed $value): void
    {
        if (in_array($property, ['search', 'author', 'sort', 'direction'], true) && $this->{$property} !== $value) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'author');
        $this->resetPage();
    }

    public function openDraft(?string $id = null): void
    {
        $sequence = $id === null ? null : Sequence::query()->findOrFail($id);
        $user = $this->user();
        abort_unless($sequence ? $user->can('update', $sequence) : $user->can('create', Sequence::class), 403);

        $this->resetValidation();
        $this->sequenceId = $id;
        $this->revision = $sequence->revision ?? 0;
        $this->name = $sequence->name ?? '';
        $this->conflictingName = null;
        $this->dispatch('open-modal', id: 'sequence-draft');
    }

    public function saveDraft(SaveSequence $save): void
    {
        $sequence = $this->sequenceId === null ? null : Sequence::query()->findOrFail($this->sequenceId);

        try {
            $saved = $save->execute($this->user(), $sequence, ['name' => $this->name], $this->revision);
        } catch (ValidationException $exception) {
            if ($sequence && isset($exception->errors()['revision'])) {
                $sequence->refresh();
                $this->revision = $sequence->revision;
                $this->conflictingName = $sequence->name;
            }

            throw $exception;
        }

        $this->resetValidation();
        if (! $sequence) {
            $this->redirect($this->editorUrl($saved), navigate: true);

            return;
        }

        $this->conflictingName = null;
        $this->dispatch('close-modal', id: 'sequence-draft');
        Notification::make()->success()->title(__('sequences::sequences.saved'))->send();
    }

    public function revokeConsentAction(): Action
    {
        return Action::make('revokeConsent')
            ->label(__('sequences::authority.revoke_consent'))
            ->color('gray')
            ->size(Size::Small)
            // Confirming removes this button, so the closing modal needs another place to return focus to.
            ->extraAttributes(['data-revoke-own-consent' => true, 'x-on:click.capture' => <<<'JS'
                $dispatch('action-modal-focus-target', { id: $wire.$id, createFocusTarget: () => () =>
                    ($el.isConnected ? $el : document.querySelector('[data-revoke-own-consent]') ?? document.querySelector('[data-sequence-sort]')).focus() })
                JS])
            ->requiresConfirmation()
            ->modalDescription(__('sequences::authority.revoke_consent_hint').' '.__('sequences::authority.revoke_own_consent_hint'))
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'))
            ->action(function (array $arguments, RevokeApproval $revoke): void {
                $revoke->execute($this->user(), MailboxConsent::query()->whereKey($arguments['consent'])->firstOrFail());
            });
    }

    private function editorUrl(Sequence $sequence, ?string $tab = null, ?string $status = null): string
    {
        return EditSequence::getUrl(array_filter([
            'sequenceId' => $sequence->getKey(),
            'tab' => $tab,
            'status' => $status,
            'search' => $this->search,
            'author' => $this->author,
            'sort' => $this->sort === 'name' ? 'name' : null,
            'direction' => $this->direction === 'asc' ? 'asc' : null,
            'display' => $this->display === 'table' ? 'table' : null,
            'page' => $this->getPage() > 1 ? $this->getPage() : null,
        ], filled(...)));
    }

    protected function getLayoutData(): array
    {
        return ['restoreScroll' => true];
    }

    protected function getViewData(): array
    {
        return self::needsSubscription() ? $this->subscribeData() : $this->libraryData();
    }

    /** @return array{offer: string, awaitsPayment: bool, billingUrl: ?string} */
    private function subscribeData(): array
    {
        $user = $this->user();
        $workspace = $user->currentWorkspace->loadMissing('subscriptions', 'owner');
        $status = $workspace->billingStatus();
        $awaitsPayment = in_array($status, [BillingStatus::Subscribed, BillingStatus::PastDue], true);
        $opensAt = $awaitsPayment && $workspace->subscription()?->onTrial() ? $workspace->subscription()->trial_ends_at : null;
        $managesBilling = $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage);

        return [
            'offer' => match (true) {
                $opensAt !== null => __('sequences::subscribe.offer_date', ['date' => $opensAt->timezone($user->effectiveTimezone())->translatedFormat(__('formats.php.date'))]),
                $awaitsPayment => __('sequences::subscribe.offer_payment'),
                ! $managesBilling => $workspace->owner === null ? __('sequences::subscribe.ask') : __('sequences::subscribe.ask_owner', ['owner' => $workspace->owner->name]),
                $status === BillingStatus::Trialing => __('sequences::subscribe.offer_trial'),
                default => __('sequences::subscribe.offer'),
            },
            'awaitsPayment' => $awaitsPayment,
            'billingUrl' => $managesBilling ? resolve(Billing::class)->url($workspace) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function libraryData(): array
    {
        $column = $this->sort === 'name' ? 'name' : 'created_at';
        $order = $this->direction === 'asc' ? 'asc' : 'desc';
        $query = Sequence::query()->with('publishedVersion');

        if (filled($this->search)) {
            $query->whereLike('name', '%'.LikePattern::escape(trim($this->search)).'%');
        }

        if (filled($this->author)) {
            $query->where('author_id', $this->author);
        }

        $sequences = $query->orderBy($column, $order)->orderBy('id', $order)->paginate(24);

        if ($sequences->currentPage() > $sequences->lastPage()) {
            $this->setPage($sequences->lastPage());
            $sequences = $query->paginate($sequences->perPage(), total: $sequences->total());
        }

        $listed = array_column($sequences->items(), 'id');
        $open = Enrollment::query()->visibleTo($this->user())->whereNull('ended_at')->whereIn('sequence_id', $listed)->groupBy('sequence_id');

        return [
            'sequences' => $sequences,
            'runs' => (clone $open)->selectRaw('sequence_id, count(*) as runs')->pluck('runs', 'sequence_id'),
            'undecided' => (clone $open)->needingDecision()->selectRaw('sequence_id, count(*) as runs')->pluck('runs', 'sequence_id'),
            'proposals' => Proposal::query()->visibleTo($this->user())->where('state', Proposal::OPEN)->whereIn('sequence_id', $listed)
                ->groupBy('sequence_id')->selectRaw('sequence_id, count(*) as proposals')->pluck('proposals', 'sequence_id'),
            'held' => array_filter(resolve(AuthorityQuery::class)->states($sequences->items()),
                static fn (array $authority): bool => ! in_array($authority['state'], ['tasks', 'earlier', 'draft', 'active'], true)),
            'editorUrl' => $this->editorUrl(...),
            'authors' => User::query()->memberOf($this->user()->currentWorkspace)
                ->orderBy('name')->get(['id', 'name', 'profile_photo_path'])->keyBy('id'),
            'column' => $column,
            'order' => $order,
            'isSorted' => [$column, $order] !== ['created_at', 'desc'],
            'ownConsents' => $this->ownConsents(),
        ];
    }

    /** @return list<array{id: string, name: string}> */
    private function ownConsents(): array
    {
        $user = $this->user();
        if ($user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::RecordsUpdate)) {
            return [];
        }
        $consents = MailboxConsent::query()->where('user_id', $user->id)->whereNull('revoked_at')->orderBy('id')->pluck('sequence_id', 'id');
        $names = $consents->isEmpty() ? $consents : Sequence::query()->whereKey($consents->values()->all())->pluck('name', 'id');

        return array_values($consents->filter(static fn (string $sequenceId): bool => $names->has($sequenceId))
            ->map(static fn (string $sequenceId, string $id): array => ['id' => $id, 'name' => (string) $names->get($sequenceId)])->all());
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
