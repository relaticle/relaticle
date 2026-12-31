<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Http\Support\ImportAddress;
use Relaticle\ImportWizard\Models\Import;

/**
 * What was found in a file that just arrived.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class ImportFileViewModel implements Arrayable
{
    private const int SHOWN_COLUMNS = 5;

    public function __construct(private Import $import, private int $bytes) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $name = $this->import->file_name;
        $headers = $this->import->headers;
        $more = count($headers) - self::SHOWN_COLUMNS;

        return [
            'id' => $this->import->id,
            'name' => $name,
            'kind' => __('.:extension file - :size', ['extension' => Str::upper(pathinfo($name, PATHINFO_EXTENSION)), 'size' => Number::fileSize($this->bytes, precision: 1)]),
            'columnCount' => count($headers),
            'rowCount' => Number::format($this->import->total_rows),
            'columns' => array_map(static fn (string $header): string => Str::limit($header, 15), array_slice($headers, 0, self::SHOWN_COLUMNS)),
            'more' => $more > 0 ? __('+:count more', ['count' => $more]) : null,
            'url' => ImportAddress::of($this->import),
        ];
    }
}
