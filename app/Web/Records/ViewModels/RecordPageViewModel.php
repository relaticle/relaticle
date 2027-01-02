<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Web\Frame\Support\SlowProp;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordPageDetails;
use App\Web\Records\Presenters\RecordPageProps;
use Inertia\Inertia;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Pennant\Feature;

final readonly class RecordPageViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private RecordPage $records,
        private Company|People|Opportunity $record,
        private User $user,
        private Workspace $workspace,
        private RecordPageProps $page,
        private RecordPageDetails $details,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $hasEmail = Feature::active(EmailIntegration::class);
        $zone = $this->user->effectiveTimezone();

        return [
            'record' => fn (): array => $this->page->record($this->records, $this->record, $this->workspace),
            'can' => fn (): array => $this->page->can($this->user, $this->workspace, $this->record),
            'lock' => fn (): ?string => $this->page->lock($this->user, $this->record),
            'compose' => fn (): ?array => $this->page->compose($this->user, $this->workspace, $this->record),
            'emailStart' => fn (): ?array => $hasEmail ? $this->page->emailStart($this->record) : null,
            'favorite' => fn (): array => $this->page->favorite($this->user, $this->record),
            'details' => fn (): array => $this->details->all($this->records, $this->record, $this->workspace, $zone),
            'highlights' => fn (): array => $this->details->highlights($this->records, $this->record, $this->user, $zone),
            'recordInfo' => fn (): array => $this->details->recordInfo($this->record, $zone),
            'nextTask' => fn (): ?array => $this->page->nextTask($this->record, $zone),
            'tabs' => fn (): array => $this->page->tabs($this->records, $this->user, $this->workspace, $this->record),
            // Never read ahead: with it the server learns that the record was opened.
            'lateBadges' => Inertia::defer(fn (): array => $this->page->lateBadges($this->records, $this->user, $this->record), 'badges'),
            'activity' => SlowProp::of($context, fn (): array => $this->page->latestActivity($this->record), 'activity'),
            'related' => SlowProp::of($context, fn (): array => $this->page->related($this->records, $this->user, $this->record, $zone), 'related'),
            'communication' => Inertia::optional(fn (): array => $this->details->communicationIntelligence($this->record, $this->user, $zone)),
            'hasEmail' => $hasEmail,
            'assistant' => config()->string('chat.assistant_name'),
            'icon' => $this->records->entity()->iconPath(),
            'urls' => ['list' => $this->urls->recordsUrl($this->records->entity(), $this->workspace)],
            'strings' => fn (): array => $this->page->words($this->records),
        ];
    }
}
