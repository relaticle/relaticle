<?php

declare(strict_types=1);

namespace App\Web\Frame\Support;

use App\Enums\PhoneTab;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Records\Enums\RecordPage;

/**
 * The pages React draws. A link to one of them is a visit, and a link to any other page loads its own document.
 */
final readonly class ReactAddresses
{
    public function __construct(private CanonicalRecordUrl $urls) {}

    /**
     * @return array{pages: list<string>, sections: list<string>} a section takes the pages below it along
     */
    public function of(Workspace $workspace): array
    {
        return [
            'pages' => [PhoneTab::Home->url()],
            'sections' => array_map(fn (RecordPage $records): string => $this->urls->recordsUrl($records->entity(), $workspace), RecordPage::cases()),
        ];
    }
}
