<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\EntryQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;

final class EditSequence extends Page
{
    protected static ?string $slug = 'sequences/{sequenceId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'sequences::filament.pages.edit-sequence';

    #[Locked]
    public string $sequenceId;

    #[Locked]
    public string $name;

    #[Locked]
    public string $libraryUrl;

    #[Locked]
    public ?string $enrollment = null;

    #[Locked]
    public string $tab = 'steps';

    public static function canAccess(): bool
    {
        return Sequences::canAccess();
    }

    public function mount(string $sequenceId): void
    {
        abort_if(Sequences::needsSubscription(), new RedirectResponse(Sequences::getUrl()));
        $sequence = Sequence::query()->visibleTo($this->user())->findOrFail($sequenceId);
        $this->sequenceId = $sequenceId;
        $this->enrollment = request()->string('enrollment')->toString() ?: null;
        $this->tab = request()->string('tab')->toString() ?: (request()->hasAny(['status', 'outcome', 'owner']) ? 'recipients' : 'steps');
        $this->name = $sequence->name;
        $this->libraryUrl = Sequences::getUrl(request()->only(['search', 'author', 'state', 'starred', 'group', 'sort', 'direction', 'display', 'page']));
    }

    protected function setUpErrorNotifications(): void
    {
        $this->registerErrorNotification(__('sequences::editor.failed'));
    }

    #[On('ai-write-completed')]
    public function refreshName(): void
    {
        $sequence = $this->sequence();
        if (! $sequence instanceof Sequence) {
            $this->redirect(Sequences::getUrl(), navigate: true);

            return;
        }
        $this->name = $sequence->name;
        $this->js('document.title = '.Js::from($this->name.' - '.config()->string('app.name')));
    }

    public function getTitle(): string
    {
        return $this->name;
    }

    public function getHeadingStart(): Htmlable
    {
        return new HtmlString(view('filament.app.record-breadcrumb', [
            'url' => $this->libraryUrl,
            'icon' => Sequences::getNavigationIcon(),
            'label' => Sequences::getNavigationLabel(),
        ])->render());
    }

    /** @return array<string, mixed> what someone who cannot edit reads, or a closed page after they lost access */
    protected function getViewData(): array
    {
        $user = $this->user();
        $sequence = $this->sequence();
        if (! $sequence instanceof Sequence || $user->can('update', $sequence)) {
            return ['sequence' => $sequence, 'edits' => $sequence instanceof Sequence];
        }
        $workspace = $user->currentWorkspace;
        $definition = $sequence->publishedVersion->definition ?? $sequence->draft;
        $changes = resolve(RecordChangesQuery::class);
        $written = array_filter($definition->steps, static fn (Step $step): bool => $step->kind === 'update');

        return [
            'sequence' => $sequence,
            'edits' => false,
            'enrolls' => $user->can('enroll', $sequence),
            'ended' => Sequences::planEnded() ? Sequences::subscription($user) : null,
            'definition' => $definition,
            'entry' => resolve(EntryQuery::class)->state($user, $sequence)['state'],
            'members' => User::query()->memberOf($workspace)->pluck('name', 'id'),
            'variables' => resolve(VariableValuesQuery::class)->catalog($workspace, $definition->steps),
            'writes' => array_map(static fn (Step $step): array => $changes->listed($workspace->id, $step, $definition->timezone), array_column($written, null, 'id')),
        ];
    }

    private function sequence(): ?Sequence
    {
        return Sequence::query()->visibleTo($this->user())->with('publishedVersion')->find($this->sequenceId);
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
