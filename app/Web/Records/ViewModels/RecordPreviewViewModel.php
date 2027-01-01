<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RecordPreviewViewModel implements Arrayable
{
    /**
     * @param  array{position: int, previous: string|null, next: string|null, total: int}|null  $place  where the record stands in the open list
     */
    public function __construct(
        private RecordPage $records,
        private Company|People|Opportunity $record,
        private User $user,
        private Workspace $workspace,
        private ?array $place,
        private RecordPageProps $page,
        private RecordPageDetails $details,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $zone = $this->user->effectiveTimezone();

        return [
            'page' => [
                'record' => $this->page->record($this->records, $this->record, $this->workspace),
                'can' => $this->page->can($this->user, $this->workspace, $this->record),
                'details' => $this->details->all($this->records, $this->record, $this->workspace, $zone),
                'highlights' => $this->details->highlights($this->records, $this->record, $this->user, $zone),
                'nextTask' => $this->page->nextTask($this->record, $zone),
                'tabs' => $this->page->tabs($this->records, $this->user, $this->workspace, $this->record),
                'lateBadges' => (object) $this->page->lateBadges($this->records, $this->user, $this->record),
                'activity' => $this->page->latestActivity($this->record),
                'related' => $this->page->related($this->records, $this->user, $this->record, $zone),
                'hasEmail' => Feature::active(EmailIntegration::class),
            ],
            'place' => $this->place(),
            'strings' => $this->page->words($this->records),
        ];
    }

    /**
     * @return array{position: int, previous: string|null, next: string|null, label: string}|null
     */
    private function place(): ?array
    {
        return $this->place === null ? null : [
            'position' => $this->place['position'],
            'previous' => $this->place['previous'],
            'next' => $this->place['next'],
            'label' => __('filament/record-page.preview.position', [
                'position' => Number::format($this->place['position'] + 1),
                'total' => Number::format($this->place['total']),
                'label' => __("{$this->records->entity()->words()}.navigation_label"),
            ]),
        ];
    }
}
