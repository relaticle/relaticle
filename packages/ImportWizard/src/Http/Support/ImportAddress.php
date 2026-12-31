<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\Support;

use App\Web\Records\Enums\RecordPage;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Models\Import;

/**
 * Where the wizard of a record type lives. The old page and React share the address, so an import opens on either.
 */
final readonly class ImportAddress
{
    public static function of(Import $import): string
    {
        return self::start($import->entity_type, ['import' => $import->id]);
    }

    /**
     * @param  array<string, string>  $query
     */
    public static function start(ImportEntityType $type, array $query = []): string
    {
        $records = array_find(RecordPage::cases(), static fn (RecordPage $page): bool => $page->entity()->value === $type->value);

        return ($records ?? RecordPage::Companies)->importPage()::getUrl($query);
    }
}
