<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Support\Workspaces\BindWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Models\Enrichment;

#[Tries(2)]
#[Timeout(280)]
final class FillMappedAttribute implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $attributeId, private readonly string $workspaceId)
    {
        $this->onQueue('imports');
    }

    /** @return list<BindWorkspace> */
    public function middleware(): array
    {
        return [new BindWorkspace($this->workspaceId)];
    }

    public function handle(FillMappedAttributes $fill): void
    {
        // A mapping switched off or deleted while this job waited leaves nothing to fill.
        $attribute = CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $this->workspaceId)->whereKey($this->attributeId)->where('active', true)->first();
        $kind = $attribute instanceof CustomAttribute ? EnrichmentKind::forEntityType((string) $attribute->entity_type) : null;
        if (! $kind instanceof EnrichmentKind || ! AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom() instanceof EnrichmentField) {
            return;
        }

        Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->workspaceId)->where('kind', $kind)->whereNotNull('profile')
            ->lazyById()
            ->each(function (Enrichment $row) use ($kind, $fill): void {
                $record = $kind->model()::query()->withoutGlobalScope(WorkspaceScope::class)
                    ->where('workspace_id', $this->workspaceId)->whereKey($row->record_id)->first();
                if ($record instanceof Model) {
                    $fill->execute($row, $record);
                }
            });
    }
}
