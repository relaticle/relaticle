<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Infolists\Entries;

use Filament\Infolists\Components\Entry;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\MeetingPresenter;

final class MeetingTimeEntry extends Entry
{
    protected string $view = 'email-integration::filament.infolists.meeting-time';

    /**
     * @return array{location: string|null, location_url: string|null, calendar_url: string|null, calendar_label: string}
     */
    public function getState(): array
    {
        $record = $this->getRecord();

        return [
            ...$record instanceof Meeting
                ? resolve(MeetingPresenter::class)->place($record)
                : ['location' => null, 'location_url' => null, 'calendar_url' => null],
            'calendar_label' => __('filament/resources/meeting.fields.html_link.label'),
        ];
    }
}
