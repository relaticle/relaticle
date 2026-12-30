<?php

declare(strict_types=1);

namespace App\Filament\Resources\OpportunityResource\Pages;

use App\Filament\Concerns\HasCustomAttributeColumns;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Resources\OpportunityResource;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;
use Override;
use Relaticle\CustomAttributes\Contracts\TracksPendingValues;

final class ListOpportunities extends ListRecords implements TracksPendingValues
{
    use HasCustomAttributeColumns;
    use HasViewSwitcher;

    protected static string $resource = OpportunityResource::class;

    protected static string|array $routeMiddleware = 'react.pages:opportunities,index';

    #[Override]
    protected function getHeaderActions(): array
    {
        return OpportunityResource::collectionActions();
    }

    #[On('ai-write-completed')]
    public function refreshOnAiWrite(): void
    {
        // Filament table auto-refreshes on Livewire re-render
    }
}
