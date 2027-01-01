<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Relaticle\ImportWizard\Data\HistorySelection;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\SortDirection;

/**
 * The address of the page, which a member can share or change by hand. What makes no sense in it is left out.
 */
final class ImportHistoryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function selection(): HistorySelection
    {
        $perPage = $this->integer('perPage');

        return new HistorySelection(
            $this->string('search')->limit(255, '')->toString(),
            $this->enum('type', ImportEntityType::class),
            $this->enum('status', ImportStatus::class),
            $this->enum('direction', SortDirection::class) ?? SortDirection::Desc,
            max(1, $this->integer('page', 1)),
            in_array($perPage, HistorySelection::PAGE_SIZES, true) ? $perPage : HistorySelection::PAGE_SIZES[0],
        );
    }
}
