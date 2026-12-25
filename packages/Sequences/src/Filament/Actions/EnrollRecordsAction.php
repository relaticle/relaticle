<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Actions;

use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Livewire\Component;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\Sequence;

final class EnrollRecordsAction extends Action
{
    public static function getDefaultName(): string
    {
        return 'previewSequence';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('sequences::enroll.heading'))
            ->icon('lucide-send-horizontal')->color('gray')
            ->authorize('create', Task::class)
            ->visible(static fn (): bool => Gate::allows('operate', Sequence::class))
            ->extraAttributes(['data-enroll-record' => true])
            ->dispatch('preview-sequence', fn (Model $record): array => ['sources' => [$record->getKey() => $record->getMorphClass()]]);
    }

    public static function forSelection(): BulkAction
    {
        return BulkAction::make('previewSequence')
            ->label(__('sequences::enroll.heading'))->icon('lucide-send-horizontal')
            ->authorize('create', Task::class)
            ->visible(static fn (): bool => Gate::allows('operate', Sequence::class))
            ->extraAttributes(['data-enroll-bulk' => true])
            ->action(function (Collection $records, Component $livewire): void {
                if ($records->count() > EnrollmentBatch::MAX_RECORDS) {
                    Notification::make()->warning()->title(__('sequences::bulk.limit', ['max' => Number::format(EnrollmentBatch::MAX_RECORDS)]))->send();

                    return;
                }
                $livewire->dispatch('preview-sequence', sources: $records->mapWithKeys(
                    static fn (Model $record): array => [$record->getKey() => $record->getMorphClass()],
                )->all());
            });
    }
}
