<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Company\UpdateCompany;
use App\Actions\Note\CreateNote;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;

final readonly class ApplyRecordStep
{
    public function __construct(
        private CheckExecution $check,
        private PrepareStep $prepare,
        private RecordChangesQuery $changes,
        private EnrollmentPreviewQuery $previews,
        private OpenNextStep $next,
        private AdvanceRun $advance,
        private CurrentWorkspace $current,
    ) {}

    // One effect per step of a run. The caller holds the address key and the enrollment and run rows, inside a transaction.
    public function execute(User $actor, Enrollment $enrollment, string $stepId, ?string $confirmed = null): void
    {
        $run = $enrollment->run;
        $workspace = $actor->currentWorkspace;
        abort_unless($workspace?->id === $enrollment->workspace_id && $run->step_id === $stepId && $enrollment->ended_at === null, 409);
        $done = $run->events()->where('event_key', "effect:$stepId")->first();
        if ($done !== null) {
            $this->next->execute($enrollment, $workspace, CarbonImmutable::instance(Date::parse($done->occurred_at)));

            return;
        }
        $step = $enrollment->remaining($enrollment->definition())[0];
        throw_unless($step->isRecordStep(), ExecutionRefused::class, AutomationHold::STEP);
        $record = $this->record($actor, $enrollment, $step);
        $this->check->execute($actor, $enrollment, $stepId);

        try {
            $reason = $this->current->within($workspace, fn (): ?array => CurrentSource::during(CreationSource::SEQUENCE, fn (): ?array => $step->kind === 'note'
                ? $this->note($actor, $enrollment, $step)
                : Context::scope(fn (): array => $this->change($actor, $enrollment, $step, $record, $confirmed), hidden: [self::class => $enrollment->run_id])));
        } catch (ValidationException) {
            throw new ExecutionRefused(AutomationHold::STEP);
        }
        if ($reason === null) {
            return;
        }
        $run->events()->create([
            'workspace_id' => $enrollment->workspace_id, 'step_id' => $stepId, 'event_key' => "effect:$stepId",
            'source' => CreationSource::SEQUENCE->value, 'reason' => $reason[0], 'detail' => $reason[1], 'occurred_at' => now(),
        ]);
        $this->next->execute($enrollment, $workspace, now());
    }

    private function record(User $actor, Enrollment $enrollment, Step $step): Company|People|Opportunity
    {
        $record = CrmEntity::from($enrollment->target_type)->model()::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $enrollment->workspace_id)->lockForUpdate()->find($enrollment->target_id);
        $allowed = ($record instanceof Company || $record instanceof People || $record instanceof Opportunity)
            && $actor->id === $enrollment->owner_id && $this->previews->matchesAudience($actor, $enrollment)
            && ($step->kind === 'note' ? $actor->can('create', Note::class) : $actor->can('update', $record));
        throw_unless($allowed, AuthorizationException::class);
        throw_if($step->kind === 'update' && $step->entity !== $enrollment->target_type, ExecutionRefused::class, AutomationHold::STEP);

        return $record;
    }

    /** @return array{string, ?string}|null */
    private function note(User $actor, Enrollment $enrollment, Step $step): ?array
    {
        $run = $enrollment->run;
        $prepared = $this->prepare->execute($actor, $enrollment, $step->id);
        if ($prepared->held()) {
            $this->advance->execute($run, $step->id, $prepared->blockKey(), 'blocked', now(), null);

            return null;
        }
        $links = [$enrollment->target_type.'_ids' => [$enrollment->target_id]];
        if ($enrollment->recipient_id !== null && $enrollment->recipient_id !== $enrollment->target_id) {
            $links['people_ids'] = [$enrollment->recipient_id];
        }
        resolve(CreateNote::class)->execute($actor, [
            'title' => $step->title, ...$links,
            'custom_attributes' => [NoteField::BODY->value => Locales::within($actor->effectiveLocale(), static fn (): string => $prepared->message(StepFiles::ofRun($enrollment->id)))],
        ]);

        return ['note_added', null];
    }

    /** @return array{string, ?string} */
    private function change(User $actor, Enrollment $enrollment, Step $step, Company|People|Opportunity $record, ?string $confirmed): array
    {
        $zone = $enrollment->definition()->timezone;
        $compared = $this->changes->compare($record, $step, $enrollment->field_values, $zone);
        throw_if($compared['missing'] !== [], ExecutionRefused::class, AutomationHold::STEP);
        $conflict = array_any($compared['fields'], static fn (array $field): bool => $field['state'] === 'conflict');
        throw_if($conflict && ($confirmed === null || ! hash_equals($compared['seen'], $confirmed)), ExecutionRefused::class, AutomationHold::CHANGE_CONFLICT);

        $writes = array_values(array_filter($compared['fields'], static fn (array $field): bool => $field['state'] !== 'same'));
        if ($writes === []) {
            return ['record_unchanged', null];
        }
        $data = [];
        foreach ($writes as $field) {
            data_set($data, $field['key'], data_get($step->changes, $field['key']));
        }
        $values = $data['custom_attributes'] ?? [];
        $rules = new ValidCustomAttributes($enrollment->workspace_id, $enrollment->target_type, $record->getKey(), $this->changes->fields($enrollment->workspace_id, $enrollment->target_type));
        throw_if($values !== [] && Validator::make(['custom_attributes' => $values], $rules->toRules($values))->fails(), ExecutionRefused::class, AutomationHold::STEP);
        match (true) {
            $record instanceof Company => resolve(UpdateCompany::class)->execute($actor, $record, $data),
            $record instanceof People => resolve(UpdatePeople::class)->execute($actor, $record, $data),
            default => resolve(UpdateOpportunity::class)->execute($actor, $record, $data),
        };
        $kept = $this->changes->snapshot($record->refresh(), [$step], $zone);
        $enrollment->update(['field_values' => [...($enrollment->field_values ?? []), ...$kept]]);
        $detail = implode(', ', array_map(static fn (array $field): string => $field['label'].': '.($field['proposed']['text'] ?? __('sequences::record.cleared')), $writes));

        return ['record_changed', mb_strimwidth($detail, 0, 255, '…')];
    }
}
