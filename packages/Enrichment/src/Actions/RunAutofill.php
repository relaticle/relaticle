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
use Relaticle\Enrichment\Queries\AutofillQuery;

final readonly class RunAutofill
{
    private const int CHUNK = 100;

    public function __construct(private AttributesAutofill $autofill, private AiCredits $credits, private AutofillQuery $rows) {}

    /**
     * @param  list<string>  $recordIds
     * @return array{queued: int, open: int, error: string|null, records: list<string>}
     */
    public function execute(User $user, CustomAttribute $attribute, array $recordIds): array
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace && $attribute->tenant_id === $workspace->getKey()
            && AttributesAutofill::allowed($workspace->getKey()) && AttributesAutofill::fills($attribute), 403);
        $affordable = $this->affordable($workspace, $attribute);
        if ($affordable === 0) {
            return ['queued' => 0, 'open' => 0, 'error' => 'credits', 'records' => []];
        }

        $open = $this->open($user, $attribute, $workspace->getKey(), $recordIds);
        $rows = $this->create($user, $attribute, $workspace->getKey(), array_slice($open, 0, $affordable, true));
        $queued = $this->queue($user, array_map(strval(...), array_keys($rows)));
        foreach ($queued as $id) {
            dispatch(new FillWithAi($id, $workspace->getKey()))->afterCommit();
        }

        return [
            'queued' => count($queued), 'open' => count($open), 'error' => count($open) > $affordable ? 'credits' : null,
            'records' => array_map(static fn (string $id): string => $rows[$id], $queued),
        ];
    }

    private function affordable(Workspace $workspace, CustomAttribute $attribute): int
    {
        $quote = $this->autofill->quote($workspace, $attribute, 1);

        return $quote === 0 ? PHP_INT_MAX : intdiv($this->credits->remaining($workspace), $quote);
    }

    /**
     * @param  list<string>  $recordIds
     * @return array<string, Enrichment|null>
     */
    private function open(User $user, CustomAttribute $attribute, string $workspaceId, array $recordIds): array
    {
        $model = Relation::getMorphedModel((string) $attribute->entity_type);
        if ($model === null || ! is_subclass_of($model, Model::class)) {
            return [];
        }

        $open = [];
        foreach (array_chunk($recordIds, self::CHUNK) as $chunk) {
            $records = $model::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)
                ->whereKey($chunk)->with('customAttributeValues.customAttribute')->get();
            $rows = $this->rows->rowsByRecord($attribute, array_values(array_map(strval(...), $records->modelKeys())));
            foreach ($records as $record) {
                $row = $rows->get($record->getKey());
                if ($user->can('update', $record) && $row?->status->inFlight() !== true && $this->autofill->open($row, $record, $attribute)) {
                    $open[(string) $record->getKey()] = $row;
                }
            }
        }

        return $open;
    }

    /**
     * @param  array<string, Enrichment|null>  $open
     * @return array<string, string>
     */
    private function create(User $user, CustomAttribute $attribute, string $workspaceId, array $open): array
    {
        $ids = [];
        foreach ($open as $recordId => $row) {
            $ids[($row ?? Enrichment::query()->createOrFirst([
                'record_type' => $attribute->entity_type, 'record_id' => (string) $recordId,
                'kind' => EnrichmentKind::AttributesAutofill, 'custom_attribute_id' => $attribute->getKey(),
            ], [
                'workspace_id' => $workspaceId, 'status' => EnrichmentStatus::Expired, 'source' => CurrentSource::get(), 'requested_by' => $user->getKey(),
            ]))->getKey()] = (string) $recordId;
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

        $taken = array_filter(EnrichmentStatus::cases(), static fn (EnrichmentStatus $status): bool => $status->runnableAgain());

        return DB::transaction(function () use ($user, $ids, $taken): array {
            $open = Enrichment::query()->whereKey($ids)->whereIn('status', $taken)->lockForUpdate()->pluck('id')->all();

            // Every run calls the model again, so it takes a new attempt and its charge a new key.
            Enrichment::query()->whereKey($open)->increment('attempt');
            Enrichment::query()->whereKey($open)->update(['status' => EnrichmentStatus::Queued, 'requested_by' => $user->getKey(), 'error' => null]);

            return array_values(array_filter($open, is_string(...)));
        });
    }
}
