<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Listeners;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Events\CustomAttributeValuesChanged;
use App\Models\Scopes\WorkspaceScope;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Relaticle\Sequences\Actions\ApplyRecordStep;
use Relaticle\Sequences\Actions\CaptureSignal;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceSignal;

final readonly class CaptureStageChangeListener
{
    public function __construct(private CaptureSignal $capture) {}

    public function handle(CustomAttributeValuesChanged $event): void
    {
        $moves = array_filter($event->changes, static fn (array $change): bool => $change['field']->code === OpportunityField::STAGE->value
            && $change['field']->entity_type === CrmEntity::Opportunity->value && filled($change['new']) && $change['new'] !== $change['old']);
        if ($moves === []) {
            return;
        }

        $workspaceId = (string) reset($moves)['field']->tenant_id;
        $followed = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->whereNull('ended_at')
            ->where('target_type', CrmEntity::Opportunity->value)->whereIn('target_id', array_column($moves, 'entity_id'))->pluck('target_id')->flip();
        $actor = Auth::id();
        foreach ($moves as $move) {
            if ($followed->has($move['entity_id'])) {
                $this->capture->execute($workspaceId, SequenceSignal::STAGE, "{$move['field']->getKey()}:{$move['entity_id']}:".Str::ulid(), CurrentSource::get()->value, now(),
                    ['opportunity_id' => $move['entity_id'], 'from' => $move['old'], 'to' => (string) $move['new'], 'run_id' => Context::getHidden(ApplyRecordStep::class)], is_string($actor) ? $actor : null);
            }
        }
    }
}
