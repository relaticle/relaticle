<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Contracts\Entitlements;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Exceptions\InboundGapChanged;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\CopyTemplate;
use Relaticle\Sequences\Actions\DiscardChanges;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RequestMailboxConsent;
use Relaticle\Sequences\Actions\RevokeApproval;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\StopAllRuns;
use Relaticle\Sequences\Actions\StoreStepFiles;
use Relaticle\Sequences\Actions\SwitchTrigger;
use Relaticle\Sequences\Agents\StepTextAgent;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Livewire\Concerns\FiltersTrigger;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\PlanApproval;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\AuthorityQuery;
use Relaticle\Sequences\Queries\EntryQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\StageOptionsQuery;
use Relaticle\Sequences\Queries\VariableValuesQuery;
use Throwable;

final class SequenceEditor extends Component
{
    use FiltersTrigger;
    use NotifiesRefusals;
    use WithFileUploads;

    /** @var list<string> the parts of a step the browser writes, while the server alone sets the others */
    public const array TYPED = ['title', 'notes', 'subject', 'body', 'gap', 'unit', 'policy', 'assignee_id'];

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
    public ?string $refusal = null;

    #[Locked]
    public int $loads = 0;

    #[Locked]
    public bool $changed = false;

    #[Locked]
    public bool $unpublished = false;

    /** @var list<string> */
    #[Locked]
    public array $order = [];

    /** @var array<string, string> */
    #[Locked]
    public array $baseline = [];

    /** @var array{id: string, position: int}|null */
    #[Locked]
    public ?array $undo = null;

    /** @var array<string, array<string, mixed>> */
    public array $steps = [];

    /** @var array<string, array<array-key, mixed>> the files on their way into a step, by step id */
    public array $uploads = [];

    /** @var array<string, string> where the browser finds each image of the steps, by its path */
    #[Locked]
    public array $images = [];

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
        $this->refusal = null;
        $this->baseline = $this->fingerprint($sequence);
        $this->loads++;
        $this->changed = $this->settings->exit_stages !== $sequence->draft->exitStages;
    }

    public function follow(bool $dirty): void
    {
        $sequence = $this->sequence();
        $saved = $this->fingerprint($sequence);

        if ($saved === $this->baseline) {
            $this->revision = $sequence->revision;

            return;
        }

        if ($dirty) {
            $this->conflictRevision = $sequence->revision;

            return;
        }

        $changed = array_keys(array_diff_assoc($saved, $this->baseline));
        $this->reloadDraft();
        $this->dispatch('steps-changed', ids: array_values(array_intersect($this->order, $changed)));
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

        $step = new Step((string) Str::ulid(), $kind, __('sequences::editor.'.$kind), gap: $position === 0 ? 0 : 2,
            mode: Step::writesRecord($kind) ? 'automatic' : 'reminder', entity: $kind === 'update' ? Step::ENTITIES[0] : null);
        $this->insert($step->toArray(), $position);
    }

    public function duplicateStep(string $id): void
    {
        $index = $this->position($id);
        $step = [...$this->steps[$id], 'id' => (string) Str::ulid()];
        // Each AI text is written under its own id, so the copy asks for texts of its own.
        foreach ($step['prompts'] ?? [] as $key => $prompt) {
            $step['prompts'][$key]['id'] = (string) Str::ulid();
            $step['body'] = str_replace($prompt['id'], $step['prompts'][$key]['id'], $step['body']);
        }
        $this->insert($step, $index + 1);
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

    public function setMode(string $id, string $mode): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'email' && in_array($mode, Step::MODES, true), 422);
        if ($this->steps[$id]['mode'] !== $mode) {
            $this->steps[$id]['mode'] = $mode;
            $this->touch();
        }
    }

    public function setEntity(string $id, string $entity): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'update' && in_array($entity, Step::ENTITIES, true), 422);
        if ($this->steps[$id]['entity'] !== $entity) {
            $this->steps[$id] = [...$this->steps[$id], 'entity' => $entity, 'changes' => []];
            $this->touch();
        }
    }

    public function setChange(string $id, string $key, mixed $value): void
    {
        $step = $this->steps[$id] ?? null;
        $entity = $step['entity'] ?? null;
        $inputs = ($step['kind'] ?? null) === 'update' && is_string($entity) ? resolve(RecordChangesQuery::class)->inputs($this->user()->currentWorkspace->id, $entity) : [];
        $isList = is_array($value) && array_is_list($value) && array_all($value, static fn (mixed $part): bool => is_scalar($part));
        abort_unless(isset($inputs[$key]) && ($value === null || is_scalar($value) || $isList), 422);
        $value = match (true) {
            $key === 'name' => is_scalar($value) ? (string) $value : '',
            in_array($value, ['', []], true) => null,
            $inputs[$key]['input'] === 'boolean' => (bool) $value,
            $inputs[$key]['input'] === 'datetime' && is_string($value) => rescue(fn (): string => Date::parse($value, $this->settings->timezone)->toIso8601String(), $value, false),
            default => $value,
        };
        data_set($this->steps[$id]['changes'], $key, $value);
        $this->touch();
    }

    public function removeChange(string $id, string $key): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'update', 422);
        $changes = $this->steps[$id]['changes'];
        Arr::forget($changes, $key);
        $this->steps[$id]['changes'] = array_filter($changes, static fn (mixed $part): bool => $part !== []);
        $this->touch();
    }

    public function insertTemplate(string $id, string $templateId, CopyTemplate $copy): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'email', 422);
        $this->steps[$id] = [...$this->steps[$id], ...$copy->execute($this->user(), $templateId)];
        $this->changed = true;
        $this->resetValidation();
    }

    public function addFiles(string $id, StoreStepFiles $store): void
    {
        $files = $this->uploaded($id);
        $kept = $this->steps[$id]['attachments'];
        $this->steps[$id]['attachments'] = [...$kept, ...$store->execute($this->user(), $this->sequence(), $files, $kept)];
        $this->touch();
    }

    /** @return array{id: string, alt: string}|null the image for the browser to put at the caret */
    public function addImage(string $id, StoreStepFiles $store): ?array
    {
        $image = $store->execute($this->user(), $this->sequence(), array_slice($this->uploaded($id), 0, 1), images: true)[0] ?? null;

        return $image === null ? null : ['id' => $image['path'], 'alt' => pathinfo($image['name'], PATHINFO_FILENAME)];
    }

    public function removeFile(string $id, string $path): void
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'email', 422);
        $this->steps[$id]['attachments'] = array_values(array_filter($this->steps[$id]['attachments'], static fn (array $file): bool => $file['path'] !== $path));
        $this->touch();
    }

    public function saveDraft(SaveSequence $save): void
    {
        try {
            $this->persist($save, $this->revision);
        } catch (ValidationException $refusal) {
            throw_if(isset($refusal->errors()['revision']), $refusal);
            $this->setErrorBag($refusal->errors());
            $this->refusal = Arr::first(Arr::flatten($refusal->errors()));
        }
    }

    public function discardChanges(DiscardChanges $discard): void
    {
        $discard->execute($this->user(), $this->sequence(), $this->revision);
        $this->reloadDraft();
    }

    public function replaceDraft(SaveSequence $save): void
    {
        abort_if($this->conflictRevision === null, 409);
        $this->persist($save, $this->conflictRevision);
    }

    public function publish(SaveSequence $save, PublishSequence $publish): void
    {
        if ($this->changed) {
            $this->persist($save, $this->revision);
        }

        $version = $publish->execute($this->user(), $this->sequence(), $this->revision);
        if ($version->wasRecentlyCreated) {
            $this->revision++;
        }

        $this->resetValidation();
        $this->dispatch('sequence-published');
    }

    public function toggleEnabled(SetSequenceEnabled $toggle, StopAllRuns $stop, bool $stopPeople = false): void
    {
        $sequence = $this->sequence();
        $toggled = $toggle->execute($this->user(), $sequence, $this->revision, ! $sequence->enabled);
        $this->revision = $toggled->revision;
        if ($stopPeople && ! $toggled->enabled) {
            $stop->execute($this->user(), $toggled, __('sequences::bulk.turned_off'));
        }
        $this->resetValidation();
    }

    public function activate(string $digest, ActivatePlan $activate): void
    {
        $this->resetValidation();
        $version = $this->sequence()->publishedVersion;
        throw_unless($version, ValidationException::withMessages(['authority' => __('sequences::authority.stale')]));
        $activate->execute($this->user(), $version, $digest);
    }

    public function addTrigger(): void
    {
        $this->settings->trigger = $this->rule(['entity' => 'opportunity', 'event' => Trigger::CHANGED]);
        $this->touch();
    }

    public function removeTrigger(): void
    {
        $this->settings->trigger = null;
        $this->touch();
    }

    public function setTrigger(string $key, ?string $value): void
    {
        abort_unless($this->settings->trigger !== null && in_array($key, ['entity', 'event', 'field', 'value', 'filter'], true), 422);
        $this->settings->trigger = $this->rule([...$this->settings->trigger, $key => $value, ...match ($key) {
            'field' => ['value' => null],
            'entity' => ['filter' => null],
            default => [],
        }]);
        $this->touch();
    }

    public function switchTrigger(string $versionId, string $mode, SwitchTrigger $switch): void
    {
        $this->resetValidation();
        $switch->execute($this->user(), SequenceVersion::query()->where('sequence_id', $this->sequence()->id)->findOrFail($versionId), $mode);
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

    public function askForMailbox(string $mailboxId, RequestMailboxConsent $request): void
    {
        $this->resetValidation();
        $request->execute($this->user(), $this->sequence(), ConnectedAccount::query()
            ->where('workspace_id', $this->user()->currentWorkspace->id)->findOrFail($mailboxId));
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
            $this->refuse("mailbox.$mailboxId", __('sequences::authority.gap_changed'));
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
        $this->unpublished = $sequence->hasUnpublishedChanges();
        $links = StepFiles::ofSequence($sequence->id);
        $paths = StepFiles::images(implode('', array_column($this->steps, 'body')));
        $this->images = array_combine($paths, array_map($links->url(...), $paths));

        return view('sequences::livewire.sequence-editor', [
            'sequence' => $sequence,
            'links' => $links,
            'enrolled' => $sequence->enabled ? Enrollment::query()->visibleTo($user)->where('sequence_id', $sequence->id)->whereNull('ended_at')->count() : 0,
            'members' => User::query()->memberOf($user->currentWorkspace)->orderBy('name')->pluck('name', 'id'),
            'variables' => resolve(VariableValuesQuery::class)->catalog($user->currentWorkspace),
            'stages' => $this->stages(),
            'changeFields' => $this->changeFields($user),
            'writes' => $this->writes($user),
            'authority' => resolve(AuthorityQuery::class)->forUser($user, $sequence),
            'entry' => resolve(EntryQuery::class)->state($user, $sequence),
            'triggerChoices' => $this->settings->trigger === null ? [] : Trigger::choices($user->currentWorkspace->id, (string) $this->settings->trigger['entity']),
            'triggerRules' => $this->triggerRules(),
            'synced' => EmailIntegrationServiceProvider::enabled(),
            'writer' => StepTextAgent::providers() !== [],
            'metered' => resolve(Entitlements::class)->metersCredits($user->currentWorkspace),
            'templates' => EmailIntegrationServiceProvider::enabled()
                ? EmailTemplate::query()->where('workspace_id', $user->currentWorkspace->id)
                    ->where(static fn (Builder $query): Builder => $query->where('is_shared', true)->orWhere('created_by', $user->id))
                    ->orderBy('name')->pluck('name', 'id')
                : collect(),
        ]);
    }

    /** @return list<string> */
    protected function inlineErrors(): array
    {
        return ['revision'];
    }

    private function persist(SaveSequence $save, int $expectedRevision): void
    {
        $sequence = $this->sequence();
        $draft = [
            'name' => $sequence->name,
            ...$this->settings->all(),
            'steps' => array_map(fn (string $id): array => ['id' => $id] + $this->steps[$id], $this->order),
        ];
        $saved = $save->execute($this->user(), $sequence, $draft, $expectedRevision);
        $this->revision = $saved->revision;
        $this->steps = array_column($saved->draft->toArray()['steps'], null, 'id');
        $this->baseline = $this->fingerprint($saved);
        $this->resetValidation();
        $this->changed = false;
        $this->conflictRevision = null;
        $this->refusal = null;
    }

    /** @return array<string, string> */
    private function fingerprint(Sequence $sequence): array
    {
        $draft = $sequence->draft->toArray();

        return array_map(
            static fn (array $part): string => hash('xxh128', json_encode($part, JSON_THROW_ON_ERROR)),
            [...array_column($draft['steps'], null, 'id'), 'settings' => Arr::except($draft, 'steps')],
        );
    }

    private function assertEditable(string $key, mixed $value): void
    {
        [$id, $field] = explode('.', $key, 2) + [1 => null];
        // The browser keeps the AI blocks of a text beside it, as rows that the save checks.
        if (isset($this->steps[$id]) && $this->steps[$id]['kind'] === 'email' && Str::before((string) $field, '.') === 'prompts') {
            return;
        }
        abort_unless(isset($this->steps[$id]) && (is_scalar($value) || $value === null)
            && in_array($field, self::TYPED, true), 422);
    }

    // Livewire names the property in its own message. The browser waits for the event to stop the upload.
    public function _uploadErrored(string $name): never
    {
        $this->dispatch('upload:errored', name: $name)->self();
        $this->uploads = [];

        throw ValidationException::withMessages(['uploads' => __('sequences::mail.upload_failed')]);
    }

    // An upload is used once, also when it is refused.
    /** @return list<TemporaryUploadedFile> */
    private function uploaded(string $id): array
    {
        abort_unless(($this->steps[$id]['kind'] ?? null) === 'email', 422);
        $files = array_filter($this->uploads[$id] ?? [], static fn (mixed $file): bool => $file instanceof TemporaryUploadedFile);
        unset($this->uploads[$id]);

        return array_values($files);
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

    // A rule always names a field its record type has, so a change of type or event never keeps a stale one.
    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private function rule(array $rule): array
    {
        $entity = in_array($rule['entity'] ?? null, Step::ENTITIES, true) ? $rule['entity'] : 'opportunity';
        $changed = ($rule['event'] ?? null) !== Trigger::CREATED;
        $choices = $changed ? Trigger::choices($this->user()->currentWorkspace->id, $entity) : [];
        $field = isset($choices[$rule['field'] ?? '']) ? $rule['field'] : array_key_first($choices);
        $value = $rule['value'] ?? null;

        return [
            'entity' => $entity, 'event' => $changed ? Trigger::CHANGED : Trigger::CREATED, 'field' => $field,
            'value' => isset($choices[$field]['options'][$value]) ? (string) $value : null, 'filter' => ($rule['filter'] ?? null) ?: null,
            'imports' => (bool) ($rule['imports'] ?? false), 'mailbox' => (bool) ($rule['mailbox'] ?? false),
        ];
    }

    private function touch(): void
    {
        $this->changed = true;
        $this->resetValidation();
    }

    /** @return array<string, array<string, array{label: string, input: string, options: array<array-key, string>}>> */
    private function changeFields(User $user): array
    {
        $entities = array_unique(array_filter(array_column($this->steps, 'entity')));
        $query = resolve(RecordChangesQuery::class);

        return array_combine($entities, array_map(static fn (string $entity): array => $query->inputs($user->currentWorkspace->id, $entity), $entities));
    }

    /** @return array<string, list<array{key: string, label: string, text: ?string}>> */
    private function writes(User $user): array
    {
        $query = resolve(RecordChangesQuery::class);

        return array_map(fn (array $step): array => $query->listed(
            $user->currentWorkspace->id, new Step($step['id'], 'update', '', entity: $step['entity'], changes: $step['changes']), $this->settings->timezone,
        ), array_filter($this->steps, static fn (array $step): bool => $step['kind'] === 'update'));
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
