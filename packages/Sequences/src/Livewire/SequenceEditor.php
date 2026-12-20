<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Exceptions\InboundGapChanged;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\CopyTemplate;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;
use Throwable;

final class SequenceEditor extends Component
{
    #[Locked]
    public string $sequenceId;

    #[Locked]
    public ?string $enrollment = null;

    #[Locked]
    public string $tab = 'steps';

    #[Locked]
    public int $revision;

    #[Locked]
    public ?int $conflictRevision = null;

    #[Locked]
    public bool $changed = false;

    /** @var list<string> */
    #[Locked]
    public array $order = [];

    /** @var array{id: string, position: int}|null */
    #[Locked]
    public ?array $undo = null;

    /** @var array<string, array<string, mixed>> */
    public array $steps = [];

    public SequenceSettings $settings;

    public function mount(string $sequenceId, ?string $enrollment = null, ?string $tab = null): void
    {
        $this->sequenceId = $sequenceId;
        $this->enrollment = $enrollment;
        $this->tab = $enrollment ? 'recipients' : (in_array($tab, ['recipients', 'settings'], true) ? $tab : 'steps');
        $this->reloadDraft();
    }

    public function reloadDraft(): void
    {
        $sequence = $this->sequence();
        $this->resetValidation();
        $this->revision = $sequence->revision;
        $this->settings->fill($sequence->draft->toArray());
        $this->settings->exit_stages = array_values(array_intersect($sequence->draft->exitStages, array_keys($this->stages())));
        $this->steps = array_column($sequence->draft->toArray()['steps'], null, 'id');
        $this->order = array_keys($this->steps);
        $this->undo = null;
        $this->conflictRevision = null;
        $this->changed = $this->settings->exit_stages !== $sequence->draft->exitStages;
    }

    public function updatingSteps(mixed $value, ?string $key): void
    {
        if ($key !== null) {
            $this->assertEditable($key, $value);

            return;
        }

        // Livewire sends the entire map when every step changed in one request.
        abort_unless(is_array($value) && array_keys($value) === array_keys($this->steps), 422);
        foreach ($value as $id => $step) {
            $current = $this->steps[$id];
            abort_unless(is_array($step) && array_keys($step) === array_keys($current), 422);
            foreach ($step as $field => $input) {
                if ($input !== $current[$field]) {
                    $this->assertEditable("$id.$field", $input);
                }
            }
        }
    }

    public function updated(): void
    {
        $this->changed = true;
    }

    public function addStep(string $kind, int $position): void
    {
        if (! isset(Step::ICONS[$kind])) {
            throw ValidationException::withMessages(['kind' => __('sequences::editor.invalid_kind')]);
        }

        $step = new Step((string) Str::ulid(), $kind, __('sequences::editor.'.$kind), gap: $position === 0 ? 0 : 2);
        $this->insert($step->toArray(), $position);
    }

    public function duplicateStep(string $id): void
    {
        $index = $this->position($id);
        $this->insert([...$this->steps[$id], 'id' => (string) Str::ulid()], $index + 1);
    }

    public function removeStep(string $id): void
    {
        $index = $this->position($id);
        array_splice($this->order, $index, 1);
        unset($this->steps[$id]);
        $this->undo = null;
        $this->changed = true;
        $this->resetValidation();
        $this->dispatch('select-step', id: $this->order[$index] ?? $this->order[$index - 1] ?? null, removed: $id);
    }

    public function moveStep(string $id, int $position): void
    {
        $index = $this->position($id);
        if (! isset($this->order[$position]) || $index === $position) {
            return;
        }

        $this->undo = ['id' => $id, 'position' => $index];
        array_splice($this->order, $index, 1);
        array_splice($this->order, $position, 0, [$id]);
        $this->changed = true;
        $this->resetValidation();
        $this->dispatch('step-moved', id: $id);
    }

    public function undoMove(): void
    {
        if ($this->undo) {
            $this->moveStep($this->undo['id'], $this->undo['position']);
            $this->undo = null;
        }
    }

    public function insertTemplate(string $id, string $templateId, CopyTemplate $copy): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'email', 422);
        $this->steps[$id] = [...$this->steps[$id], ...$copy->execute($this->user(), $templateId)];
        $this->changed = true;
        $this->resetValidation();
    }

    public function saveDraft(SaveSequence $save): void
    {
        $this->persist($save, $this->revision);
    }

    public function replaceDraft(SaveSequence $save): void
    {
        abort_if($this->conflictRevision === null, 409);
        $this->persist($save, $this->conflictRevision);
    }

    public function publish(SaveSequence $save, PublishSequence $publish): void
    {
        if ($this->changed) {
            $this->saveDraft($save);
        }

        $version = $publish->execute($this->user(), $this->sequence(), $this->revision);
        if ($version->wasRecentlyCreated) {
            $this->revision++;
        }

        $this->resetValidation();
    }

    public function toggleEnabled(SetSequenceEnabled $toggle): void
    {
        $sequence = $this->sequence();
        $this->revision = $toggle->execute($this->user(), $sequence, $this->revision, ! $sequence->enabled)->revision;
        $this->resetValidation();
    }

    public function activate(string $digest, ActivatePlan $activate): void
    {
        $this->resetValidation();
        $version = $this->sequence()->publishedVersion;
        throw_unless($version, ValidationException::withMessages(['authority' => __('sequences::authority.stale')]));
        $activate->execute($this->user(), $version, $digest);
    }

    public function consent(string $mailboxId, ConsentToMailbox $consent): void
    {
        $this->resetValidation();
        $consent->execute($this->user(), $this->sequence(), ConnectedAccount::query()
            ->where('workspace_id', $this->user()->currentWorkspace->id)->findOrFail($mailboxId));
    }

    public function revokePlan(string $approvalId, RevokeApproval $revoke): void
    {
        $this->resetValidation();
        $revoke->execute($this->user(), PlanApproval::query()->where('sequence_id', $this->sequence()->id)->findOrFail($approvalId));
    }

    public function revokeConsent(string $consentId, RevokeApproval $revoke): void
    {
        $this->resetValidation();
        $revoke->execute($this->user(), MailboxConsent::query()->where('sequence_id', $this->sequence()->id)->findOrFail($consentId));
    }

    public function confirmMailbox(string $mailboxId, string $seen, ConfirmInboundCheck $confirm): void
    {
        $this->resetValidation();
        try {
            $confirm->execute($this->user(), $mailboxId, $seen);
        } catch (InboundGapChanged) {
            $this->addError("mailbox.$mailboxId", __('sequences::authority.gap_changed'));
        }
    }

    public function exception(Throwable $e): void
    {
        if ($e instanceof ValidationException && isset($e->errors()['revision'])) {
            $this->conflictRevision = $this->sequence()->revision;
        }
    }

    public function render(): View
    {
        $user = $this->user();
        $sequence = $this->sequence();

        return view('sequences::livewire.sequence-editor', [
            'sequence' => $sequence,
            'members' => User::query()->memberOf($user->currentWorkspace)->orderBy('name')->pluck('name', 'id'),
            'variables' => resolve(VariableValuesQuery::class)->catalog($user->currentWorkspace),
            'stages' => $this->stages(),
            'authority' => resolve(AuthorityQuery::class)->forUser($user, $sequence),
            'synced' => EmailIntegrationServiceProvider::enabled(),
            'templates' => EmailIntegrationServiceProvider::enabled()
                ? EmailTemplate::query()->where('workspace_id', $user->currentWorkspace->id)
                    ->where(static fn (Builder $query): Builder => $query->where('is_shared', true)->orWhere('created_by', $user->id))
                    ->orderBy('name')->pluck('name', 'id')
                : collect(),
        ]);
    }

    private function persist(SaveSequence $save, int $expectedRevision): void
    {
        $sequence = $this->sequence();
        $draft = [
            'name' => $sequence->name,
            ...$this->settings->all(),
            'steps' => array_map(fn (string $id): array => ['id' => $id] + $this->steps[$id], $this->order),
        ];
        $this->revision = $save->execute($this->user(), $sequence, $draft, $expectedRevision)->revision;
        $this->resetValidation();
        $this->changed = false;
        $this->conflictRevision = null;
    }

    private function assertEditable(string $key, mixed $value): void
    {
        [$id, $field] = explode('.', $key, 2) + [1 => null];
        abort_unless(isset($this->steps[$id]) && (is_scalar($value) || $value === null)
            && in_array($field, ['title', 'notes', 'subject', 'body', 'gap', 'unit', 'policy', 'assignee_id'], true), 422);
    }

    /** @param array<string, mixed> $step */
    private function insert(array $step, int $position): void
    {
        abort_unless($position >= 0 && $position <= count($this->order), 422);
        $this->resetValidation();
        $this->steps[$step['id']] = $step;
        array_splice($this->order, $position, 0, [$step['id']]);
        $this->undo = null;
        $this->changed = true;
        $this->dispatch('select-step', id: $step['id']);
    }

    private function position(string $id): int
    {
        $index = array_search($id, $this->order, true);
        abort_if($index === false, 422);

        return $index;
    }

    /** @return array<string, string> */
    private function stages(): array
    {
        return resolve(StageOptionsQuery::class)->names($this->user()->currentWorkspace);
    }

    private function sequence(): Sequence
    {
        $sequence = Sequence::query()->findOrFail($this->sequenceId);
        abort_unless($this->user()->can('update', $sequence), 403);

        return $sequence;
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()), 403);

        return $user;
    }
}
