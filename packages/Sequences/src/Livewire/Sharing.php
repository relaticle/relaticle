<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\Sequences\Actions\ShareSequence;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\MembersQuery;

final class Sharing extends Component
{
    use NotifiesRefusals;

    #[Locked]
    public ?string $sequenceId = null;

    #[On('share-sequence')]
    public function open(string $id): void
    {
        $this->sequenceId = $this->shared($id)->id;
        $this->dispatch('open-modal', id: 'sequence-sharing');
    }

    public function everyone(string $level, ShareSequence $share): void
    {
        $sequence = $this->shared();
        $this->store($share, $sequence, SequenceAccess::tryFrom($level) ?? abort(422), $this->levels($sequence));
    }

    public function grant(string $memberId, string $level, ShareSequence $share): void
    {
        $sequence = $this->shared();
        $this->store($share, $sequence, $sequence->access, [...$this->levels($sequence), $memberId => $level]);
    }

    public function remove(string $memberId, ShareSequence $share): void
    {
        $sequence = $this->shared();
        $this->store($share, $sequence, $sequence->access, array_diff_key($this->levels($sequence), [$memberId => true]));
    }

    public function render(MembersQuery $members): View
    {
        $sequence = $this->sequenceId === null ? null : Sequence::query()->visibleTo($this->user())->find($this->sequenceId);

        return view('sequences::livewire.sharing', $sequence instanceof Sequence && $this->user()->can('share', $sequence)
            ? $this->people($sequence, $members) : ['sequence' => null]);
    }

    /** @return array{sequence: Sequence, workspace: string, author: ?User, listed: Collection<string, User>, addable: Collection<string, User>} */
    private function people(Sequence $sequence, MembersQuery $query): array
    {
        $workspace = $this->user()->currentWorkspace;
        [$members] = $query->of($workspace);
        $listed = $members->only(array_keys($this->levels($sequence)))->except([$sequence->author_id]);

        return [
            'sequence' => $sequence,
            'workspace' => $workspace->name,
            'author' => $members->get($sequence->author_id),
            'listed' => $listed,
            'addable' => $members->except([$sequence->author_id, ...$listed->modelKeys(), ...$query->holding($workspace, $members, AuthorityQuery::ACTIVATES)->modelKeys()]),
        ];
    }

    /** @return array<string, string> the level each listed member has, by user id */
    private function levels(Sequence $sequence): array
    {
        return $sequence->members->pluck('access', 'user_id')->map(static fn (SequenceAccess $access): string => $access->value)->all();
    }

    /** @param  array<string, string>  $levels */
    private function store(ShareSequence $share, Sequence $sequence, SequenceAccess $everyone, array $levels): void
    {
        $share->execute($this->user(), $sequence, $everyone, $levels);
        $this->dispatch('sequence-shared');
    }

    private function shared(?string $id = null): Sequence
    {
        $sequence = Sequence::query()->visibleTo($this->user())->findOrFail($id ?? $this->sequenceId);
        $this->authorize('share', $sequence);

        return $sequence;
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()), 403);

        return $user;
    }
}
