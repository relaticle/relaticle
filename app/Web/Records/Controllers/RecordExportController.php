<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\ExportRecords;
use App\Domain\Records\Actions\OpenRecordTable;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Filament\Actions\Exports\ExportColumn;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;

final readonly class RecordExportController
{
    public function __construct(
        private RecordTable $table,
        private OpenRecordTable $open,
        private ExportRecords $export,
        private NotificationMailbox $mailbox,
    ) {}

    public function create(#[RouteParameter('records')] RecordPage $records, #[CurrentUser] User $user): JsonResponse
    {
        abort_unless($user->can('exportAny', $records->entity()->model()), 403);

        $columns = $this->columns($records);

        return response()->json(array_map(static fn (string $name, string $label): array => ['name' => $name, 'label' => $label], array_keys($columns), $columns));
    }

    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $columns = $this->columns($records);
        $request->validate([
            'columns' => ['required', 'array'],
            'columns.*.name' => ['required', Rule::in(array_keys($columns))],
            'columns.*.label' => ['required', 'string', 'max:255'],
            'ids' => ['nullable', 'array', 'max:'.RecordTable::MAX_SELECTED],
            'ids.*' => ['string'],
        ]);

        $opened = $this->open->execute($user, $workspace, $records->entity(), $request->query->all());
        /** @var array<string, string> $labels */
        $labels = array_column($request->array('columns'), 'label', 'name');
        $export = $this->export->execute(
            $records->entity(),
            $records->exporter(),
            $user,
            $workspace,
            $this->table->rows($records->entity(), $user, $workspace, $opened),
            array_replace(array_intersect_key($columns, $labels), $labels),
            array_values($request->array('ids')),
        );

        return response()->json(config('queue.default') === 'sync' ? $this->finished() : [
            'status' => 'success',
            'title' => __('filament-actions::export.notifications.started.title'),
            'body' => trans_choice('filament-actions::export.notifications.started.body', $export->total_rows, ['count' => Number::format($export->total_rows)]),
        ]);
    }

    /**
     * Without a worker the export is already done. Its notice waits in the mailbox with the links to the files.
     *
     * @return array{status: string, title: string, body: string, links: list<array{label: string, url: string}>}
     */
    private function finished(): array
    {
        $this->mailbox->flush();
        /** @var non-empty-list<array{status: string, title: string, body: string, actions: list<array{label: string, url: string}>}> $notices */
        $notices = $this->mailbox->pull();
        ['status' => $status, 'title' => $title, 'body' => $body, 'actions' => $actions] = array_last($notices);

        return [
            'status' => $status,
            'title' => $title,
            'body' => $body,
            'links' => array_map(static fn (array $action): array => ['label' => $action['label'], 'url' => $action['url']], $actions),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function columns(RecordPage $records): array
    {
        return collect($records->exporter()::getVisibleColumns())
            ->mapWithKeys(static fn (ExportColumn $column): array => [$column->getName() => (string) $column->getLabel()])
            ->all();
    }
}
