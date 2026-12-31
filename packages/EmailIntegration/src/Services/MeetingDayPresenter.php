<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

/**
 * The meetings of one day on Home, or what stands in their place while no mailbox is there or its first import runs.
 */
final readonly class MeetingDayPresenter
{
    private const string WORDS = 'filament/pages/dashboard.meetings';

    public function __construct(
        private ListMeetingsForDay $meetings,
        private MeetingTemporalState $temporalState,
        private MeetingRespondentResolver $respondents,
    ) {}

    /**
     * @param  ?string  $day  a calendar date of the viewer, or null for their today
     * @return array<string, mixed>
     */
    public function present(User $viewer, Workspace $workspace, ?string $day = null): array
    {
        $zone = $viewer->effectiveTimezone();
        $today = Date::now($zone)->startOfDay();
        $shown = $day === null ? $today : Date::parse($day, $zone)->startOfDay();
        $accounts = ConnectedAccount::query()->ownedBy($viewer, $workspace)->get();
        $isConnected = $accounts->contains(static fn (ConnectedAccount $account): bool => $account->isActive());
        $importing = $isConnected ? $accounts->filter(static fn (ConnectedAccount $account): bool => $account->showsHomeMailboxImportProgress()) : $accounts->take(0);
        $items = $isConnected && $importing->isEmpty() ? $this->meetings->execute($viewer, $shown) : null;

        return [
            'day' => $shown->toDateString(),
            'prefix' => $this->prefix($shown, $today),
            'date' => $shown->isoFormat(__('formats.iso.date_without_year')),
            'connect' => $isConnected ? null : $this->providers($workspace),
            'import' => $importing->isEmpty() ? null : $this->import($importing),
            'items' => $items?->map(fn (Meeting $meeting): array => $this->row($viewer, $meeting, $zone))->values()->all(),
            'next' => $items?->isEmpty() ? $this->meetings->nextDayWithMeetings($viewer, $shown)?->toDateString() : null,
        ];
    }

    private function prefix(CarbonImmutable $shown, CarbonImmutable $today): string
    {
        return match ((int) round($today->diffInDays($shown, false))) {
            0 => __(self::WORDS.'.date.today'),
            1 => __(self::WORDS.'.date.tomorrow'),
            -1 => __(self::WORDS.'.date.yesterday'),
            default => __(self::WORDS.'.date.other', ['weekday' => $shown->isoFormat('ddd')]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $viewer, Meeting $meeting, string $zone): array
    {
        $start = $meeting->starts_at->timezone($zone);
        $end = $meeting->ends_at->timezone($zone);

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'tone' => $this->respondents->viewerResponseStatus($viewer, $meeting)->getColor(),
            'at' => $start->toIso8601String(),
            'time' => match (true) {
                $meeting->all_day => __(self::WORDS.'.all_day'),
                $end->equalTo($start) => $start->isoFormat('LT'),
                default => __(self::WORDS.'.time_range', ['start' => $start->isoFormat('LT'), 'end' => $end->isoFormat('LT')]),
            },
            'isAllDay' => $meeting->all_day,
            'isNow' => $this->temporalState->isHappeningNow($meeting, $zone),
            'isPast' => $this->temporalState->isPast($meeting, $zone),
        ];
    }

    /**
     * @return list<array{name: string, label: string, icon: string, url: string}>
     */
    private function providers(Workspace $workspace): array
    {
        return array_values(array_map(static fn (EmailProvider $provider): array => [
            'name' => $provider->value,
            'label' => __("filament/pages/email-accounts.actions.connect_{$provider->value}"),
            'icon' => svg($provider->getIcon(), 'size-4')->toHtml(),
            'url' => MailboxOAuthWorkspace::redirectUrl($provider->value, $workspace, PhoneTab::Home->url()),
        ], array_filter(EmailProvider::cases(), static fn (EmailProvider $provider): bool => $provider->isConfigured())));
    }

    /**
     * @param  Collection<int, ConnectedAccount>  $accounts
     * @return array{title: string, description: string, counts: list<string>, percent: ?int}
     */
    private function import(Collection $accounts): array
    {
        $isFirst = $accounts->contains(static fn (ConnectedAccount $account): bool => $account->isImportingHistory() || $account->showsMailboxHistoryImportProgressOnAccountsPage());
        $percents = $accounts->map(static fn (ConnectedAccount $account): ?int => $account->syncDisplayPercent());
        $percent = ! $percents->containsStrict(null) && ($isFirst || $percents->max() > 0) ? (int) $percents->max() : null;
        $done = array_filter([
            'emails' => (int) $accounts->sum(static fn (ConnectedAccount $account): int => $account->syncEmailsProcessedCount()),
            'meetings' => $accounts->contains(static fn (ConnectedAccount $account): bool => $account->hasCalendar())
                ? (int) $accounts->sum(static fn (ConnectedAccount $account): int => $account->syncMeetingsProcessedCount())
                : 0,
        ]);
        $words = self::WORDS.'.syncing';

        return [
            'title' => $percent === null ? __("{$words}.title") : __("{$words}.title_with_percent", ['percent' => $percent]),
            'description' => __($words.($isFirst ? '.description_initial' : '.description_update')),
            'counts' => array_map(
                static fn (string $kind, int $count): string => trans_choice("{$words}.{$kind}_".($isFirst ? 'processed' : 'updated'), $count, ['count' => $count]),
                array_keys($done),
                $done,
            ),
            'percent' => $percent,
        ];
    }
}
