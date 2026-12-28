<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Company\ExportCompanies;
use App\Filament\Exports\CompanyExporter;
use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Filament\Actions\Exports\ExportColumn;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

final readonly class CompanyExportController
{
    private const int MAX_RECORDS = 500;

    public function __construct(
        private CompaniesTable $table,
        private ExportCompanies $export,
    ) {}

    public function create(#[CurrentUser] User $user): JsonResponse
    {
        abort_unless($user->can('exportAny', Company::class), 403);

        $columns = $this->columns();

        return response()->json(array_map(static fn (string $name, string $label): array => ['name' => $name, 'label' => $label], array_keys($columns), $columns));
    }

    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $columns = $this->columns();
        $request->validate([
            'columns' => ['required', 'array'],
            'columns.*.name' => ['required', Rule::in(array_keys($columns))],
            'columns.*.label' => ['required', 'string', 'max:255'],
            'ids' => ['nullable', 'array', 'max:'.self::MAX_RECORDS],
            'ids.*' => ['string'],
        ]);

        $workspace = $this->table->workspace();
        $opened = $this->table->open($user, $workspace, $request->query->all(), isBareArrival: false);
        /** @var array<string, string> $labels */
        $labels = array_column($request->array('columns'), 'label', 'name');
        $export = $this->export->execute(
            $user,
            $workspace,
            $this->table->rows($user, $workspace, $opened),
            array_replace(array_intersect_key($columns, $labels), $labels),
            array_values($request->array('ids')),
        );

        // Without a worker the export has already finished, and its own notice holds the files.
        return response()->json(config('queue.default') === 'sync' ? null : [
            'status' => 'success',
            'title' => __('filament-actions::export.notifications.started.title'),
            'body' => trans_choice('filament-actions::export.notifications.started.body', $export->total_rows, ['count' => Number::format($export->total_rows)]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function columns(): array
    {
        return collect(CompanyExporter::getVisibleColumns())
            ->mapWithKeys(static fn (ExportColumn $column): array => [$column->getName() => (string) $column->getLabel()])
            ->all();
    }
}
