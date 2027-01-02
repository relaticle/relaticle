<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Listeners;

use App\Enums\CreationSource;
use App\Events\CustomAttributeValuesChanged;
use App\Events\RecordsCreated;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Scopes\WorkspaceScope;
use App\Support\ActivityLog\CurrentImport;
use App\Support\CurrentSource;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\TriggerSwitch;

#[Scoped]
final class CaptureEntryListener
{
    /** @var array<string, list<TriggerSwitch>> */
    private array $live = [];

    /** @var array<string, list<string>> signal ids by workspace, held until an import has stored the values of its records */
    private array $held = [];

    public function __construct(private readonly CaptureSignal $capture, private readonly CurrentImport $import) {}

    public function handle(CustomAttributeValuesChanged|RecordsCreated $event): void
    {
        if ($event instanceof RecordsCreated) {
            $this->announced($event);

            return;
        }

        foreach ($event->changes as $change) {
            $field = $change['field'];
            $to = is_scalar($change['new']) ? (string) $change['new'] : '';
            $from = is_scalar($change['old']) ? (string) $change['old'] : '';
            if ($to === '' || $to === $from || ! in_array($field->entity_type, Step::ENTITIES, true)) {
                continue;
            }
            $workspaceId = (string) $field->tenant_id;
            if ($this->watches($workspaceId, $field->entity_type, Trigger::CHANGED, $field->code, $to)) {
                $this->changed($workspaceId, $field, (string) $change['entity_id'], $from === '' ? null : $from, $to, (string) Str::ulid());
            }
        }
    }

    public function recordSaved(Model $record): void
    {
        $workspaceId = (string) $record->getAttribute('workspace_id');
        $entity = $record->getMorphClass();
        if ($record->wasRecentlyCreated && $this->watches($workspaceId, $entity, Trigger::CREATED)) {
            $id = (string) $record->getKey();
            // An import stores the values of a record after the row that created it: its signal waits for them.
            $this->signal($workspaceId, "created:$entity:$id", ['entity' => $entity, 'record_id' => $id, 'event' => Trigger::CREATED], hold: $this->import->id() !== null);
        }
    }

    public function forget(): void
    {
        $this->live = [];
    }

    private function announced(RecordsCreated $event): void
    {
        foreach ($this->held[$event->workspaceId] ?? [] as $signalId) {
            ProcessSignalJob::push($event->workspaceId, $signalId, CreationSource::IMPORT->value);
        }
        unset($this->held[$event->workspaceId]);

        $watched = collect($this->switches($event->workspaceId))->where('event', Trigger::CHANGED)
            ->unique(static fn (TriggerSwitch $switch): string => "$switch->entity:$switch->field:$switch->value");
        foreach ($watched as $switch) {
            $ids = $event->records[$switch->entity] ?? [];
            $field = $ids === [] ? null : CustomAttribute::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $event->workspaceId)
                ->where('entity_type', $switch->entity)->where('code', $switch->field)->first();
            if (! $field instanceof CustomAttribute) {
                continue;
            }
            $holders = CustomAttributeValue::query()->withoutGlobalScopes()->where('tenant_id', $event->workspaceId)->where('custom_attribute_id', $field->getKey())
                ->where('entity_type', $switch->entity)->whereIn('entity_id', $ids)->where($field->getValueColumn(), $switch->value)->pluck('entity_id');
            foreach ($holders as $id) {
                $this->changed($event->workspaceId, $field, (string) $id, null, (string) $switch->value, 'created');
            }
        }
    }

    private function changed(string $workspaceId, CustomAttribute|Model $field, string $recordId, ?string $from, string $to, string $occurrence): void
    {
        $this->signal($workspaceId, "changed:{$field->getKey()}:$recordId:$occurrence", [
            'entity' => $field->getAttribute('entity_type'), 'record_id' => $recordId, 'event' => Trigger::CHANGED,
            'field' => $field->getAttribute('code'), 'from' => $from, 'to' => $to,
        ]);
    }

    private function watches(string $workspaceId, string $entity, string $event, ?string $field = null, ?string $value = null): bool
    {
        return in_array($entity, Step::ENTITIES, true) && array_any($this->switches($workspaceId), static fn (TriggerSwitch $switch): bool => $switch->entity === $entity
            && $switch->event === $event && $switch->field === $field && $switch->value === $value);
    }

    // The live triggers of a workspace that count this write's source: one lookup for a request or a job.
    /** @return list<TriggerSwitch> */
    private function switches(string $workspaceId): array
    {
        $source = CurrentSource::get();
        if (CurrentSource::isHistory() || ! in_array($source, [...Trigger::ALWAYS, CreationSource::IMPORT, CreationSource::MAILBOX], true)) {
            return [];
        }
        $this->live[$workspaceId] ??= array_values(TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $workspaceId)->live()->get(['id', 'entity', 'event', 'field', 'value', 'imports', 'mailbox'])->all());

        return array_values(array_filter($this->live[$workspaceId], static fn (TriggerSwitch $switch): bool => match ($source) {
            CreationSource::IMPORT => $switch->imports,
            CreationSource::MAILBOX => $switch->mailbox,
            default => true,
        }));
    }

    /** @param  array<string, mixed>  $data */
    private function signal(string $workspaceId, string $eventId, array $data, bool $hold = false): void
    {
        $actor = Auth::id();
        $id = $this->capture->execute($workspaceId, SequenceSignal::ENTRY, $eventId, CurrentSource::get()->value, now()->min(CurrentSource::happenedAt()), $data, is_string($actor) ? $actor : null, ! $hold);
        if ($hold && $id !== null) {
            $this->held[$workspaceId][] = $id;
        }
    }
}
