<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use App\Models\People;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;

final class ProtectEnrichedEdits
{
    public static function register(): void
    {
        EditAction::configureUsing(static function (EditAction $action): void {
            $action
                ->afterFormFilled(static function (EditAction $action, HasActions $livewire, mixed $record): void {
                    if (! $record instanceof People && ! $record instanceof Company || $record->workspace_id !== Filament::getTenant()?->getKey()) {
                        return;
                    }

                    $livewire->mergeMountedActionArguments(['enrichedOriginals' => resolve(EnrichedEdit::class)->originals($record, $action->getRawData())]);
                })
                ->mutateDataUsing(static function (EditAction $action, mixed $record, array $data): array {
                    if (! $record instanceof People && ! $record instanceof Company) {
                        return $data;
                    }

                    $originals = $action->getArguments()['enrichedOriginals'] ?? [];

                    return resolve(EnrichedEdit::class)->resolve($record, $data, is_array($originals) ? $originals : [], "mountedActions.{$action->getNestingIndex()}.data.");
                });
        });
    }
}
