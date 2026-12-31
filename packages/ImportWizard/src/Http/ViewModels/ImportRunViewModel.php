<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;

/**
 * How far a started import is, and how it ended. It reads no row, so asking for it often costs little.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ImportRunViewModel implements Arrayable
{
    public function __construct(private Import $import) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->import->status,
            'percent' => $this->import->progressPercent(),
            'progress' => __(':processed of :total rows', [
                'processed' => Number::format($this->import->processedRows()),
                'total' => Number::format($this->import->total_rows),
            ]),
            'created' => Number::format($this->import->created_rows),
            'updated' => Number::format($this->import->updated_rows),
            'failed' => Number::format($this->import->failed_rows),
            'failedRowsUrl' => $this->import->status !== ImportStatus::Importing && $this->import->failed_rows > 0
                ? URL::temporarySignedRoute('import-history.failed-rows.download', now()->addHour(), ['import' => $this->import])
                : null,
            'continueUrl' => $this->import->continueUrl(),
        ];
    }
}
