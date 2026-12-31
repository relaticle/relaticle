<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\User;
use App\Support\CustomAttributes\PhoneValue;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Relaticle\ImportWizard\Actions\MarkImportFailed;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportHistoryController;
use Relaticle\ImportWizard\Models\Import;

final class ImportHistory extends Page implements HasTable
{
    use HasWorkspaceSettingsNavigation;
    use InteractsWithTable;

    protected string $view = 'import-wizard-new::filament.pages.import-history';

    protected static string|array $routeMiddleware = 'react.pages:'.ImportHistoryController::class;

    protected static string|null|BackedEnum $navigationIcon = 'lucide-clock';

    protected static ?int $navigationSort = 100;

    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationLabel(): string
    {
        return __('import-wizard-new::history.title');
    }

    public function getTitle(): string
    {
        return __('import-wizard-new::history.title');
    }

    public static function canAccess(): bool
    {
        return ImportPage::canAccess();
    }

    private function actingUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function summary(Import $record): string
    {
        return collect(['total', 'created', 'updated', 'skipped', 'failed'])
            ->filter(fn (string $count): bool => $record->getAttribute("{$count}_rows") > 0)
            ->map(fn (string $count): string => __("import-wizard-new::history.columns.{$count}").' '.Number::format($record->getAttribute("{$count}_rows")))
            ->implode(' · ');
    }

    /** @return list<TextColumn> */
    private function columns(): array
    {
        return [
            TextColumn::make('entity_type')
                ->label(__('import-wizard-new::history.columns.type'))
                ->badge()
                ->formatStateUsing(fn (ImportEntityType $state): string => $state->label())
                ->icon(fn (ImportEntityType $state): string => $state->icon()),

            TextColumn::make('file_name')
                ->label(__('import-wizard-new::history.columns.file'))
                ->extraCellAttributes(['data-column-title' => '1'])
                ->searchable()
                ->limit(30),

            TextColumn::make('status')
                ->badge()
                ->color(fn (ImportStatus $state): string => match ($state) {
                    ImportStatus::Completed => 'success',
                    ImportStatus::Failed => 'danger',
                    ImportStatus::Importing => 'warning',
                    default => 'gray',
                }),

            TextColumn::make('summary')
                ->state($this->summary(...))
                ->extraCellAttributes(['data-phone-line' => '1'])
                ->hiddenFrom('sm'),

            ...$this->countColumns(),

            TextColumn::make('user.name')
                ->label(__('import-wizard-new::history.columns.user')),

            TextColumn::make('created_at')
                ->label(__('import-wizard-new::history.columns.date'))
                ->extraCellAttributes(fn (Import $record): array => [
                    'data-column-trailing' => '1',
                    'data-phone-date' => PhoneValue::date($record, 'created_at', null, FilamentTimezone::get()),
                ])
                ->since()
                ->dateTimeTooltip()
                ->sortable(),
        ];
    }

    /** @return list<TextColumn> */
    private function countColumns(): array
    {
        $colors = ['total' => null, 'created' => 'success', 'updated' => 'info', 'skipped' => 'gray', 'failed' => 'danger'];

        return array_map(
            fn (string $count, ?string $color): TextColumn => TextColumn::make("{$count}_rows")
                ->label(__("import-wizard-new::history.columns.{$count}"))
                ->numeric()
                ->color($color),
            array_keys($colors),
            $colors,
        );
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Import::query()
                    ->forWorkspace((string) filament()->getTenant()?->getKey())
                    ->whereIn('status', ImportStatus::started())
                    ->latest()
            )
            ->columns($this->columns())
            ->filters([
                SelectFilter::make('entity_type')
                    ->options(ImportEntityType::class),

                SelectFilter::make('status')
                    ->options(collect([ImportStatus::Completed, ImportStatus::Failed, ImportStatus::Importing])
                        ->mapWithKeys(fn (ImportStatus $status): array => [$status->value => $status->getLabel()])
                        ->all()),
            ])
            ->actions([
                Action::make('downloadFailedRows')
                    ->label(__('import-wizard-new::history.actions.failed_rows'))
                    ->icon('lucide-download')
                    ->color('danger')
                    ->url(fn (Import $record): string => URL::temporarySignedRoute(
                        'import-history.failed-rows.download',
                        now()->addHour(),
                        ['import' => $record],
                    ), shouldOpenInNewTab: true)
                    ->visible(fn (Import $record): bool => $record->failedRows()->exists()),

                // A worker that dies between claiming the import and finishing it leaves the
                // row on "importing" with no way out: the wizard refuses to re-dispatch a
                // record in that state, so the user is stuck with a spinner and no recourse.
                // Only offered once the run is old enough that it cannot still be working.
                Action::make('markFailed')
                    ->label(__('import-wizard-new::history.actions.mark_failed'))
                    ->icon('lucide-triangle-exclamation-point')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('import-wizard-new::history.actions.mark_failed_description'))
                    ->action(fn (Import $record): Import => resolve(MarkImportFailed::class)->execute($this->actingUser(), $record))
                    ->visible(fn (Import $record): bool => $record->isStalled()),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll('10s');
    }
}
