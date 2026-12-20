<?php

declare(strict_types=1);

namespace Relaticle\Sequences;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Relaticle\Sequences\Livewire\SequenceEditor;

final class SequencesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('sequences.editor', SequenceEditor::class);
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sequences');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'sequences');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
