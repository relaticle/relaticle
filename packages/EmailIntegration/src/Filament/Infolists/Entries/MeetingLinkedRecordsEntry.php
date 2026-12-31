<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Infolists\Entries;

use App\Models\Workspace;
use Filament\Infolists\Components\Entry;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

/**
 * @phpstan-import-type LinkedRecord from MeetingPresenter
 */
final class MeetingLinkedRecordsEntry extends Entry
{
    protected string $view = 'email-integration::filament.infolists.meeting-linked-records';

    /**
     * @return list<LinkedRecord>
     */
    public function getState(): array
    {
        $record = $this->getRecord();
        $workspace = filament()->getTenant();

        return $record instanceof Meeting && $workspace instanceof Workspace
            ? resolve(MeetingPresenter::class)->linkedRecords($workspace, $record)
            : [];
    }
}
