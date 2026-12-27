<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Pages;

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Enums\BillingStatus;
use App\Enums\WorkspaceCapability;
use App\Models\Favorite;
use App\Models\User;
use App\Models\Workspace;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Relaticle\Sequences\Actions\ArchiveSequence;
use Relaticle\Sequences\Actions\DeleteSequence;
use Relaticle\Sequences\Actions\DuplicateSequence;
use Relaticle\Sequences\Actions\RestoreSequence;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Enums\ReadyMadeSequence;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

#[On('ai-write-completed')]
#[On('sequence-shared')]
final class Sequences extends Page
{
    use NotifiesRefusals;
    use WithPagination;

    protected string $view = 'sequences::filament.pages.sequences';

    protected static string|BackedEnum|null $navigationIcon = 'lucide-send-horizontal';

    protected static ?int $navigationSort = 7;

    #[Url(history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $author = '';

    // The editor keeps `status` for its recipients, so the list says `state` in the address.
    #[Url(history: true)]
    public string $state = '';

    #[Url(history: true)]
    public bool $starred = false;

    #[Url(history: true)]
    public string $group = '';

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

    #[Locked]
    public ?string $asked = null;

    #[Locked]
    public int $asks = 0;

    public string $name = '';

    public string $description = '';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()) && $user->hasVerifiedEmail()
            && $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::RecordsView);
    }

    // A workspace that enrolled someone keeps its sequences after the plan ended, to read them and to stop people.
    public static function needsSubscription(): bool
    {
        return self::planEnded() && Filament::auth()->user()?->cannot('viewAny', Sequence::class) === true;
    }

    public static function planEnded(): bool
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

    /** @return list<string> */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteName(), EditSequence::getRouteName()];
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
        if (in_array($property, ['search', 'author', 'state', 'starred', 'group', 'sort', 'direction'], true) && $this->{$property} !== $value) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'author', 'state', 'starred');
        $this->resetPage();
    }

    public function openDraft(?string $id = null): void
    {
        $sequence = $id === null ? null : $this->find($id);
        $user = $this->user();
        abort_unless($sequence instanceof Sequence ? $user->can('update', $sequence) : $user->can('create', Sequence::class), 403);

        $this->resetValidation();
        $this->sequenceId = $id;
        $this->revision = $sequence->revision ?? 0;
        $this->name = $sequence->name ?? '';
        $this->description = $sequence->description ?? '';
        $this->conflictingName = null;
        $this->dispatch('open-modal', id: 'sequence-draft');
    }

    public function saveDraft(SaveSequence $save): void
    {
        $sequence = $this->sequenceId === null ? null : $this->find($this->sequenceId);

        try {
            $saved = $save->execute($this->user(), $sequence, ['name' => $this->name, 'description' => trim($this->description) ?: null], $this->revision);
        } catch (ValidationException $exception) {
            if ($sequence instanceof Sequence && isset($exception->errors()['revision'])) {
                $sequence->refresh();
                $this->revision = $sequence->revision;
                $this->conflictingName = $sequence->name;
            }

            throw $exception;
        }

        $this->resetValidation();
        if (! $sequence instanceof Sequence) {
            $this->redirect($this->editorUrl($saved), navigate: true);

            return;
        }

        $this->conflictingName = null;
        $this->dispatch('close-modal', id: 'sequence-draft');
        $this->confirmed(__('sequences::sequences.saved'));
    }

    public function startFrom(string $ready, SaveSequence $save): void
    {
        $draft = ReadyMadeSequence::tryFrom($ready)?->draft() ?? abort(404);

        $this->redirect($this->editorUrl($save->execute($this->user(), null, $draft, 0)), navigate: true);
    }

    public function star(string $id, AddFavoriteRecord $add, RemoveFavoriteRecord $remove): void
    {
        [$user, $sequence] = [$this->user(), $this->find($id)];
        Favorite::ownedFor($user, $sequence) instanceof Favorite ? $remove->execute($user, $sequence) : $add->execute($user, $sequence);
        $this->dispatch('refresh-favorites');
    }

    public function duplicate(string $id, DuplicateSequence $duplicate): void
    {
        $copy = $duplicate->execute($this->user(), $this->find($id), (string) Str::ulid());
        $this->confirmed(__('sequences::library.done.duplicated'));
        $this->redirect($this->editorUrl($copy), navigate: true);
    }

    public function askArchive(string $id): void
    {
        $this->asked = $this->find($id)->id;
        $this->asks++;
        $this->dispatch('open-modal', id: 'sequence-archive');
    }

    public function archive(bool $stop, ArchiveSequence $archive): void
    {
        abort_if($this->asked === null, 409);
        $archive->execute($this->user(), $this->find($this->asked), $stop);
        $this->dispatch('close-modal', id: 'sequence-archive');
        $this->dispatch('refresh-favorites');
        $this->confirmed(__('sequences::library.done.archived'));
    }

    public function restore(string $id, RestoreSequence $restore): void
    {
        $restore->execute($this->user(), $this->find($id));
        $this->dispatch('refresh-favorites');
        $this->confirmed(__('sequences::library.done.restored'));
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(fn (array $arguments): string => __('sequences::library.delete_heading', ['name' => $this->find($arguments['sequence'])->name]))
            ->modalDescription(__('sequences::library.delete_hint'))
            ->modalSubmitActionLabel(__('sequences::library.delete'))
            ->action(function (array $arguments, DeleteSequence $delete): void {
                $delete->execute($this->user(), $this->find($arguments['sequence']));
                $this->dispatch('refresh-favorites');
                $this->confirmed(__('sequences::library.done.deleted'));
            });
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
            'state' => $this->state,
            'starred' => $this->starred ? 'true' : null,
            'group' => $this->group,
            'sort' => $this->sort === 'created_at' ? null : $this->sort,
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
        return self::needsSubscription() ? self::subscription($this->user()) : $this->libraryData();
    }

    /** @return array{offer: string, awaitsPayment: bool, billingUrl: ?string} */
    public static function subscription(User $user): array
    {
        $workspace = $user->currentWorkspace->loadMissing('subscriptions', 'owner');
        $status = $workspace->billingStatus();
        $awaitsPayment = in_array($status, [BillingStatus::Subscribed, BillingStatus::PastDue], true);
        $opensAt = $awaitsPayment && $workspace->subscription()?->onTrial() ? $workspace->subscription()->trial_ends_at : null;
        $managesBilling = $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage);

        return [
            'offer' => match (true) {
                $opensAt !== null => __('sequences::subscribe.offer_date', ['date' => str_replace(' ', "\u{00A0}", $opensAt->timezone($user->effectiveTimezone())->translatedFormat(__('formats.php.date')))]),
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
        $user = $this->user();
        $column = in_array($this->sort, SequenceOperation::SORTS, true) ? $this->sort : 'created_at';
        $order = $this->direction === 'asc' ? 'asc' : 'desc';
        $state = in_array($this->state, SequenceOperation::STATUSES, true) ? $this->state : '';
        $group = in_array($this->group, SequencesQuery::GROUPS, true) ? $this->group : '';
        $query = resolve(SequencesQuery::class)->library($user, array_filter([
            'search' => trim($this->search), 'author_id' => $this->author, 'status' => $state, 'favorite' => $this->starred, 'sort' => $column, 'direction' => $order,
        ]), $group)->orderBy('sequences.id', $order);
        $sequences = $query->paginate(24);

        if ($sequences->currentPage() > $sequences->lastPage()) {
            $this->setPage($sequences->lastPage());
            $sequences = $query->paginate($sequences->perPage(), total: $sequences->total());
        }

        $listed = array_column($sequences->items(), 'id');
        $authors = User::query()->memberOf($user->currentWorkspace)->orderBy('name')->get(['id', 'name', 'profile_photo_path'])->keyBy('id');

        return [
            'sequences' => $sequences,
            'groups' => $this->grouped($sequences->getCollection(), $group, $authors),
            'decisions' => $this->decisions($listed),
            'held' => array_filter(resolve(AuthorityQuery::class)->states($sequences->items()),
                static fn (array $authority): bool => ! in_array($authority['state'], ['tasks', 'earlier', 'draft', 'active'], true)),
            'favorites' => Favorite::query()->ownedBy($user, $user->currentWorkspace->id)->where('record_type', new Sequence()->getMorphClass())
                ->whereIn('record_id', $listed)->pluck('record_id')->flip(),
            'editorUrl' => $this->editorUrl(...),
            'authors' => $authors,
            'column' => $column,
            'order' => $order,
            'status' => $state,
            'grouping' => $group,
            'isSorted' => [$column, $order] !== ['created_at', 'desc'],
            'isFiltered' => filled($this->search) || filled($this->author) || $state !== '' || $this->starred,
            'ownConsents' => $this->ownConsents(),
            'ended' => self::planEnded() ? self::subscription($user) : null,
            'archiving' => $sequences->getCollection()->find($this->asked),
        ];
    }

    /**
     * @param  Collection<int, Sequence>  $sequences
     * @param  Collection<string, User>  $authors
     * @return array<string, Collection<int, Sequence>> the sequences of the page under the heading of their group
     */
    private function grouped(Collection $sequences, string $group, Collection $authors): array
    {
        return $sequences->groupBy(static fn (Sequence $sequence): string => match ($group) {
            'status' => Sequence::labelFor($sequence->status()),
            'author' => $authors->get($sequence->author_id)->name ?? (string) __('sequences::sequences.former_member'),
            default => '',
        })->all();
    }

    /**
     * @param  list<string>  $listed
     * @return array<string, int> how many people of each sequence wait for a decision
     */
    private function decisions(array $listed): array
    {
        $count = static fn (Builder $rows): array => $rows->whereIn('sequence_id', $listed)->groupBy('sequence_id')
            ->selectRaw('sequence_id, count(*) as rows')->pluck('rows', 'sequence_id')->all();
        $runs = $count(Enrollment::query()->visibleTo($this->user())->needingDecision());
        foreach ($count(Proposal::query()->visibleTo($this->user())->where('state', Proposal::OPEN)) as $id => $proposals) {
            $runs[$id] = ($runs[$id] ?? 0) + $proposals;
        }

        return $runs;
    }

    /** @return list<array{id: string, name: string}> the mailbox permissions this member gave and can take back only here, because the settings of the sequence stay closed to them */
    private function ownConsents(): array
    {
        $user = $this->user();
        if ($user->cannot('operate', Sequence::class)) {
            return [];
        }
        $consents = MailboxConsent::query()->where('user_id', $user->id)->whereNull('revoked_at')->orderBy('id')->pluck('sequence_id', 'id');
        $sequences = $consents->isEmpty() ? new Collection : Sequence::query()->with('members')->findMany($consents->values()->all())->keyBy('id');

        return array_values($consents->filter(static fn (string $sequenceId): bool => $sequences->has($sequenceId) && $user->cannot('update', $sequences[$sequenceId]))
            ->map(static fn (string $sequenceId, string $id): array => ['id' => $id,
                'name' => $user->can('view', $sequences[$sequenceId]) ? $sequences[$sequenceId]->name : (string) __('sequences::library.hidden_name')])->all());
    }

    private function find(string $id): Sequence
    {
        return Sequence::query()->visibleTo($this->user())->findOrFail($id);
    }

    private function confirmed(string $message): void
    {
        Notification::make()->success()->title($message)->send();
    }

    /** @return list<string> */
    protected function inlineErrors(): array
    {
        return ['name', 'description', 'revision'];
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
