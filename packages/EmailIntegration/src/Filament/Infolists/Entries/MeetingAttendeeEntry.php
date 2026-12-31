<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Infolists\Entries;

use App\Models\Workspace;
use Filament\Infolists\Components\Entry;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

final class MeetingAttendeeEntry extends Entry
{
    protected string $view = 'email-integration::filament.infolists.meeting-attendee';

    /**
     * @return array{name: string, email: string, avatar: string, has_name: bool, is_organizer: bool, response_status: AttendeeResponseStatus|null, url: string|null}
     */
    public function getState(): array
    {
        $record = $this->getRecord();
        $workspace = filament()->getTenant();

        if (! $record instanceof MeetingAttendee || ! $workspace instanceof Workspace) {
            return [
                'name' => '',
                'email' => '',
                'avatar' => '',
                'has_name' => false,
                'is_organizer' => false,
                'response_status' => null,
                'url' => null,
            ];
        }

        return resolve(MeetingPresenter::class)->attendee($workspace, $record);
    }
}
