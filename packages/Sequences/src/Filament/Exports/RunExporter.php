<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Exports;

use App\Enums\CrmEntity;
use App\Filament\Exports\BaseExporter;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\Locales;
use Closure;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Number;
use Override;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SequenceReportQuery;

final class RunExporter extends BaseExporter
{
    protected static ?string $model = Enrollment::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label(__('filament/exports.columns.id')),
            ExportColumn::make('target')->label(__('sequences::insights.record'))
                ->state(static fn (Enrollment $record): ?string => $record->protected_values['target'] ?? null),
            ExportColumn::make('target_type')->label(__('sequences::insights.record_type'))
                ->state(self::text(static fn (Enrollment $record): string => CrmEntity::from($record->target_type)->label())),
            ExportColumn::make('recipient')->label(__('sequences::insights.person'))
                ->state(static fn (Enrollment $record): ?string => $record->protected_values['recipient'] ?? null),
            ExportColumn::make('address')->label(__('sequences::insights.address')),
            ExportColumn::make('owner')->label(__('sequences::report.owner'))
                ->state(static fn (Enrollment $record): ?string => $record->getAttribute('owner_name')),
            ExportColumn::make('state')->label(__('sequences::sequences.status'))
                ->state(self::text(static fn (Enrollment $record): string => Enrollment::stateLabel($record->progressState()))),
            ExportColumn::make('exit')->label(__('sequences::report.exit_label'))
                ->state(self::text(static function (Enrollment $record): ?string {
                    $exit = SequenceReportQuery::exit($record);

                    return $exit === null ? null : (string) __("sequences::report.exit.$exit");
                })),
            ExportColumn::make('emails_sent')->label(__('sequences::report.event.emails_sent'))
                ->state(static fn (Enrollment $record): int => $record->run->events->whereIn('reason', SequenceReportQuery::EVENTS['emails_sent'])->count()),
            self::dateTimeColumn('created_at', __('sequences::insights.chart_started')),
            self::dateTimeColumn('ended_at', __('sequences::insights.ended')),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $rows = static fn (int $count): string => trans_choice(':count row|:count rows', $count, ['count' => Number::format($count)]);
        $failed = $export->getFailedRowsCount();

        return __('sequences::insights.exported', ['rows' => $rows($export->successful_rows ?? 0)])
            .($failed === 0 ? '' : ' '.__('sequences::insights.export_failed', ['rows' => $rows($failed)]));
    }

    /**
     * The jobs sign the member in again, which binds the workspace they have open by then. So everything a row reads
     * drops the ambient scope: the runs already belong to one workspace.
     *
     * @param  Builder<Enrollment>  $query
     * @return Builder<Enrollment>
     */
    #[Override]
    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['run' => static fn (BelongsTo $run): BelongsTo => $run->withoutGlobalScope(WorkspaceScope::class)
            ->with(['events' => static fn (HasMany $events): HasMany => $events->withoutGlobalScope(WorkspaceScope::class)])])
            ->addSelect(['owner_name' => User::query()->select('name')->whereColumn('users.id', 'sequence_enrollments.owner_id')]);
    }

    public function locale(): string
    {
        $user = $this->export->user;

        return $user instanceof User ? $user->effectiveLocale() : app()->getLocale();
    }

    /**
     * The rows are written in a queued job, which knows no language, so each text is read in that of the member who exports.
     *
     * @param  Closure(Enrollment): ?string  $text
     * @return Closure(Enrollment, RunExporter): ?string
     */
    private static function text(Closure $text): Closure
    {
        return static fn (Enrollment $record, RunExporter $exporter): ?string => Locales::within($exporter->locale(), static fn (): ?string => $text($record));
    }
}
