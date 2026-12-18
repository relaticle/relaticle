<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Contracts\AiCredits;
use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Jobs\FillWithAi;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class RunAutofill
{
    public function __construct(private AttributesAutofill $autofill, private AiCredits $credits) {}

    /**
     * @param  list<string>  $recordIds
     * @return array{queued: int, error: string|null}
     */
    public function execute(User $user, CustomAttribute $attribute, array $recordIds): array
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace && $attribute->tenant_id === $workspace->getKey()
            && AttributesAutofill::allowed($workspace->getKey()) && AttributesAutofill::fills($attribute), 403);
        if (! $this->credits->affordable($workspace)) {
            return ['queued' => 0, 'error' => 'credits'];
        }

        $queued = $this->queue($user, $this->open($user, $attribute, $workspace->getKey(), $recordIds));
        foreach ($queued as $id) {
            dispatch(new FillWithAi($id, $workspace->getKey()))->afterCommit();
        }

        return ['queued' => count($queued), 'error' => null];
    }

    /**
     * @param  list<string>  $recordIds
     * @return list<string>
     */
    private function open(User $user, CustomAttribute $attribute, string $workspaceId, array $recordIds): array
    {
        $model = Relation::getMorphedModel((string) $attribute->entity_type);
        if ($model === null || ! is_subclass_of($model, Model::class) || $recordIds === []) {
            return [];
        }

        $records = $model::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
            ->whereKey($recordIds)->with('customAttributeValues.customAttribute')->get();
        $rows = Enrichment::query()->where('kind', EnrichmentKind::AttributesAutofill)->where('custom_attribute_id', $attribute->getKey())
            ->where('record_type', $attribute->entity_type)->whereIn('record_id', $records->modelKeys())->get()->keyBy('record_id');
        $ids = [];
        foreach ($records as $record) {
            $row = $rows->get($record->getKey());
            if ($user->cannot('update', $record) || $row?->status->inFlight() || ! $this->autofill->open($row, $record, $attribute)) {
                continue;
            }

            $ids[] = ($row ?? Enrichment::query()->createOrFirst([
                'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(),
                'kind' => EnrichmentKind::AttributesAutofill, 'custom_attribute_id' => $attribute->getKey(),
            ], [
                'workspace_id' => $workspaceId, 'status' => EnrichmentStatus::Pending, 'source' => CurrentSource::get(), 'requested_by' => $user->getKey(),
            ]))->getKey();
        }

        return $ids;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function queue(User $user, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $fresh = array_values(array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnable()));
        // A member pressing the button is the ask, so a row removal restricted runs again too.
        $taken = [...array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnableAgain()), EnrichmentStatus::Restricted];

        return DB::transaction(function () use ($user, $ids, $fresh, $taken): array {
            $open = Enrichment::query()->whereKey($ids)->whereIn('status', $taken)->lockForUpdate()->pluck('id')->all();

            // A row run again takes a new attempt, so its charge carries a new key.
            Enrichment::query()->whereKey($open)->whereNotIn('status', $fresh)->increment('attempt');
            Enrichment::query()->whereKey($open)->update(['status' => EnrichmentStatus::Queued, 'requested_by' => $user->getKey(), 'error' => null]);

            return array_values(array_filter($open, is_string(...)));
        });
    }
}
