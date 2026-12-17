<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;

final class CommunicationIntelligence extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    #[Locked]
    public Company|People|Opportunity $record;

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->record($this->record)
            ->dense()
            ->inlineLabel()
            ->components(CommunicationIntelligenceInfolist::entries());
    }

    public function placeholder(): string
    {
        return '<div class="fi-record-skeleton" aria-busy="true">'.str_repeat('<div class="fi-record-skeleton-row"><span class="fi-record-skeleton-dot"></span><span class="fi-record-skeleton-text"></span></div>', 3).'</div>';
    }

    public function render(): string
    {
        return '<div>{{ $this->infolist }}</div>';
    }
}
