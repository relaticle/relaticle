<?php

declare(strict_types=1);

namespace Relaticle\Sequences;

use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Relaticle\Sequences\Console\Commands\RunDueSequencesCommand;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;

final class SequencesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunDueSequencesCommand::class]);
        }

        Livewire::component('sequences.editor', SequenceEditor::class);
        Livewire::component('sequences.enroll-records', EnrollRecords::class);
        Livewire::component('sequences.recipients', Recipients::class);
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            static fn (): string => Blade::render("@livewire('sequences.enroll-records')"),
            scopes: [CompanyResource::class, PeopleResource::class, OpportunityResource::class, TaskResource::class, NoteResource::class, EditSequence::class],
        );
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sequences');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'sequences');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
