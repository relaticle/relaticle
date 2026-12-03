<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Livewire;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\EmailIntegration\Filament\Resources\EmailTemplateResource;

/**
 * The email templates table, rendered inside the Templates tab of the email page.
 * Columns and row actions come from {@see EmailTemplateResource::table()}.
 */
final class TemplatesTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return EmailTemplateResource::table($table)
            ->query(fn () => EmailTemplateResource::getEloquentQuery()
                ->where('workspace_id', filament()->getTenant()?->getKey()))
            ->emptyStateHeading(__('filament/resources/email-template.empty.heading'))
            ->emptyStateDescription(__('filament/resources/email-template.empty.description'))
            ->emptyStateIcon('lucide-copy')
            ->columnManager(false);
    }

    #[On('email-template:created')]
    public function refresh(): void {}

    public function render(): View
    {
        return view('email-integration::livewire.table');
    }
}
