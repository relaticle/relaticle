<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Infolists\Entries;

use App\Models\User;
use Filament\Infolists\Components\Entry;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\MeetingPresenter;
use Relaticle\EmailIntegration\Services\MeetingTimePresenter;

/**
 * @phpstan-import-type MeetingTime from MeetingTimePresenter
 */
final class MeetingHeaderEntry extends Entry
{
    protected string $view = 'email-integration::filament.infolists.meeting-header';

    /**
     * @return array{month: string, day: string, response_status: AttendeeResponseStatus|null, can_respond: bool, time: MeetingTime|null}
     */
    public function getState(): array
    {
        $record = $this->getRecord();
        $user = auth()->user();

        return $record instanceof Meeting && $user instanceof User
            ? resolve(MeetingPresenter::class)->when($user, $record)
            : ['month' => '', 'day' => '', 'response_status' => null, 'can_respond' => false, 'time' => null];
    }
}
