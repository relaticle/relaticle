<?php

declare(strict_types=1);

namespace Database\Seeders\Showcase;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Actions\StoreMeetingAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\NormalizedAttendee;
use Relaticle\EmailIntegration\Data\NormalizedMeetingPayload;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Enums\CalendarEventStatus;
use Relaticle\EmailIntegration\Enums\CalendarVisibility;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;

// Mail and events go through the store actions a sync uses. The tokens are placeholders, so a
// scheduler run against these accounts ends in "Reconnect needed" until the next seed.
final readonly class ShowcaseMail
{
    private const string PREFIX = 'showcase-';

    /**
     * @var array<string, list<array{thread: string, subject: string, from: string, to: list<string>, cc?: list<string>, ago: int, at: string, body: string, tier?: EmailPrivacyTier}>>
     */
    private const array MAIL = [
        'marcus' => [
            ['thread' => 'stripe-pricing', 'subject' => 'Pricing for the 40-seat rollout', 'from' => 'maya', 'to' => ['marcus'], 'ago' => 1, 'at' => '10:12', 'body' => "Hi Marcus,\n\nThanks for walking us through the renewal dashboards. Could you send pricing for 40 seats on annual billing? Daniel will join the next call to cover the billing export.\n\nBest,\nMaya"],
            ['thread' => 'stripe-pricing', 'subject' => 'Re: Pricing for the 40-seat rollout', 'from' => 'marcus', 'to' => ['maya'], 'cc' => ['daniel'], 'ago' => 0, 'at' => '09:24', 'body' => "Hi Maya,\n\nPricing for 40 seats is attached, with the annual prepay discount applied. I have also held Thursday at 11:00 for the contract review with Daniel.\n\nThanks,\nMarcus"],
            ['thread' => 'figma-dpa', 'subject' => 'Redlines on the data processing terms', 'from' => 'hannah', 'to' => ['marcus'], 'ago' => 1, 'at' => '16:05', 'body' => "Hi Marcus,\n\nLegal finished their pass. Two redlines on section 4: sub-processor notice and the breach window. Everything else is fine.\n\nHannah"],
            ['thread' => 'shopify-onsite', 'subject' => 'Onsite agenda for the 14th', 'from' => 'marcus', 'to' => ['jordan'], 'ago' => 3, 'at' => '14:40', 'body' => "Hi Jordan,\n\nHere is a draft agenda for the onsite: pipeline walkthrough, the migration plan, then rollout timing. Happy to adjust.\n\nMarcus"],
            ['thread' => 'airbnb-pilot', 'subject' => 'Host analytics pilot scope', 'from' => 'amara', 'to' => ['marcus'], 'ago' => 5, 'at' => '11:30', 'body' => "Marcus,\n\nWe would like to start the pilot with 200 hosts in Lisbon and Austin. Can your team support a February start?\n\nAmara"],
        ],
        'sofia' => [
            ['thread' => 'stripe-security', 'subject' => 'Security review documents', 'from' => 'sofia', 'to' => ['maya'], 'ago' => 1, 'at' => '13:15', 'body' => "Hi Maya,\n\nAttached are our SOC 2 report and the data processing agreement for your security team.\n\nSofia", 'tier' => EmailPrivacyTier::SUBJECT],
            ['thread' => 'stripe-procurement', 'subject' => 'Procurement contact for the renewal', 'from' => 'maya', 'to' => ['sofia'], 'ago' => 4, 'at' => '09:50', 'body' => "Hi Sofia,\n\nOur procurement lead for this one is Daniel. He will send the vendor form this week.\n\nMaya", 'tier' => EmailPrivacyTier::METADATA_ONLY],
            ['thread' => 'datadog-questionnaire', 'subject' => 'Questionnaire due date', 'from' => 'priya', 'to' => ['sofia'], 'ago' => 2, 'at' => '15:20', 'body' => "Hi Sofia,\n\nCould we have the security questionnaire back by Friday? Our review board meets Monday.\n\nPriya"],
        ],
    ];

    /**
     * @var array<string, list<array{title: string, agenda: string, day: int, at: string, minutes: int, attendees: array<string, AttendeeResponseStatus>}>>
     */
    private const array MEETINGS = [
        'marcus' => [
            ['title' => 'Contract review with Stripe', 'agenda' => 'Walk through the redlined MSA, confirm the 40-seat pricing and agree on a signature date.', 'day' => 2, 'at' => '11:00', 'minutes' => 45, 'attendees' => ['maya' => AttendeeResponseStatus::ACCEPTED, 'daniel' => AttendeeResponseStatus::TENTATIVE]],
            ['title' => 'Linear rollout check-in', 'agenda' => 'Adoption across the first three teams, open support tickets and the plan for the next wave.', 'day' => 0, 'at' => '15:00', 'minutes' => 30, 'attendees' => ['lucas' => AttendeeResponseStatus::ACCEPTED, 'jonas' => AttendeeResponseStatus::ACCEPTED]],
            ['title' => 'Stripe discovery call', 'agenda' => 'Current reporting workflow, who owns renewals, and what a pilot would need to prove.', 'day' => -6, 'at' => '14:00', 'minutes' => 30, 'attendees' => ['maya' => AttendeeResponseStatus::ACCEPTED]],
            ['title' => 'Figma legal sync', 'agenda' => 'Data processing addendum and the security questionnaire.', 'day' => 1, 'at' => '16:00', 'minutes' => 30, 'attendees' => ['hannah' => AttendeeResponseStatus::ACCEPTED]],
            ['title' => 'Weekly pipeline review', 'agenda' => 'Deals closing this month, stalled opportunities and next steps per owner.', 'day' => 1, 'at' => '09:30', 'minutes' => 30, 'attendees' => ['sofia' => AttendeeResponseStatus::ACCEPTED, 'jonas' => AttendeeResponseStatus::ACCEPTED]],
        ],
        'sofia' => [
            ['title' => 'Datadog security review', 'agenda' => 'SOC 2 report, SSO setup and data residency questions from the security team.', 'day' => 3, 'at' => '13:00', 'minutes' => 60, 'attendees' => ['priya' => AttendeeResponseStatus::ACCEPTED]],
        ],
    ];

    public function reset(Workspace $workspace): void
    {
        ConnectedAccount::query()->withTrashed()->where('workspace_id', $workspace->getKey())->get()->each->forceDelete();
    }

    /**
     * @param  array<string, User>  $members
     */
    public function seed(Workspace $workspace, array $members): void
    {
        $addresses = $this->addressBook($members);

        foreach (['marcus' => EmailProvider::GMAIL, 'sofia' => EmailProvider::AZURE] as $owner => $provider) {
            $account = self::connect($workspace, $members[$owner], $provider);

            foreach (self::MAIL[$owner] as $i => $mail) {
                $this->store($account, $owner, $i, $mail, $addresses);
            }

            foreach (self::MEETINGS[$owner] as $i => $meeting) {
                $this->meet($account, $owner, $i, $meeting, $addresses);
            }

            $account->forceFill(['last_synced_at' => now(), 'last_calendar_synced_at' => now()])->save();
        }
    }

    /**
     * @param  array<string, User>  $members
     * @return array<string, array{0: string, 1: string}>
     */
    private function addressBook(array $members): array
    {
        $book = array_map(fn (User $user): array => [$user->email, $user->name], $members);

        foreach (ShowcaseData::PEOPLE as $key => $person) {
            $book[$key] = [ShowcaseFixture::emailOf($person['name'], ShowcaseData::COMPANIES[$person['company']]['domain']), $person['name']];
        }

        return $book;
    }

    public static function connect(Workspace $workspace, User $user, EmailProvider $provider): ConnectedAccount
    {
        return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'provider' => $provider,
            'provider_account_id' => self::PREFIX.$user->email,
            'email_address' => $user->email,
            'display_name' => $user->name,
            'is_default' => true,
            'access_token' => 'showcase',
            'capabilities' => ['email' => true, 'send' => true, 'calendar' => true],
            'sync_cursor' => self::PREFIX.'cursor',
            'calendar_sync_cursor' => self::PREFIX.'cursor',
            'status' => EmailAccountStatus::ACTIVE,
        ]));
    }

    /**
     * @param  array{thread: string, subject: string, from: string, to: list<string>, cc?: list<string>, ago: int, at: string, body: string, tier?: EmailPrivacyTier}  $mail
     * @param  array<string, array{0: string, 1: string}>  $addresses
     */
    private function store(ConnectedAccount $account, string $owner, int $i, array $mail, array $addresses): void
    {
        $outbound = $mail['from'] === $owner;
        $participant = fn (string $key, string $role): array => ['email_address' => $addresses[$key][0], 'name' => $addresses[$key][1], 'role' => $role];

        $email = resolve(StoreEmailAction::class)->execute($account, new FetchedEmailData(
            providerMessageId: self::PREFIX."{$owner}-{$i}",
            rfcMessageId: '<'.self::PREFIX."{$owner}-{$i}@".ShowcaseData::DOMAIN.'>',
            threadId: self::PREFIX.$mail['thread'],
            inReplyTo: null,
            subject: $mail['subject'],
            snippet: Str::limit(Str::squish(Str::after($mail['body'], "\n\n")), 140),
            sentAt: $this->at($mail['ago'] * -1, $mail['at']),
            direction: $outbound ? EmailDirection::OUTBOUND : EmailDirection::INBOUND,
            folder: $outbound ? EmailFolder::Sent : EmailFolder::Inbox,
            hasAttachments: false,
            isRead: true,
            bodyText: $mail['body'],
            bodyHtml: '<p>'.str_replace("\n\n", '</p><p>', nl2br(e($mail['body']), false)).'</p>',
            participants: [
                $participant($mail['from'], 'from'),
                ...array_map(fn (string $key): array => $participant($key, 'to'), $mail['to']),
                ...array_map(fn (string $key): array => $participant($key, 'cc'), $mail['cc'] ?? []),
            ],
            attachments: [],
        ));

        Email::query()->whereKey($email->getKey())->update([
            'privacy_tier' => $mail['tier'] ?? EmailPrivacyTier::FULL,
            'privacy_tier_customized' => isset($mail['tier']),
        ]);
    }

    /**
     * @param  array{title: string, agenda: string, day: int, at: string, minutes: int, attendees: array<string, AttendeeResponseStatus>}  $meeting
     * @param  array<string, array{0: string, 1: string}>  $addresses
     */
    private function meet(ConnectedAccount $account, string $owner, int $i, array $meeting, array $addresses): void
    {
        $startsAt = $this->at($meeting['day'], $meeting['at']);
        $guests = array_map(
            fn (string $key, AttendeeResponseStatus $answer): NormalizedAttendee => new NormalizedAttendee($addresses[$key][0], $addresses[$key][1], $answer, false, false),
            array_keys($meeting['attendees']),
            array_values($meeting['attendees']),
        );

        resolve(StoreMeetingAction::class)->execute(new NormalizedMeetingPayload(
            providerEventId: self::PREFIX."{$owner}-{$i}",
            providerRecurringEventId: null,
            icalUid: self::PREFIX."{$owner}-{$i}@".ShowcaseData::DOMAIN,
            title: $meeting['title'],
            description: $meeting['agenda'],
            location: null,
            startsAt: $startsAt,
            endsAt: $startsAt->addMinutes($meeting['minutes']),
            allDay: false,
            organizerEmail: $addresses[$owner][0],
            organizerName: $addresses[$owner][1],
            status: CalendarEventStatus::CONFIRMED,
            visibility: CalendarVisibility::DEFAULT,
            selfResponseStatus: AttendeeResponseStatus::ACCEPTED,
            htmlLink: $account->provider === EmailProvider::GMAIL
                ? 'https://www.google.com/calendar/event?eid='.rtrim(base64_encode(self::PREFIX."{$owner}-{$i} ".$addresses[$owner][0]), '=')
                : 'https://outlook.office365.com/owa/?itemid='.hash('xxh128', self::PREFIX."{$owner}-{$i}").'&exvsurl=1&path=/calendar/item',
            attendees: [new NormalizedAttendee($addresses[$owner][0], $addresses[$owner][1], AttendeeResponseStatus::ACCEPTED, true, true), ...$guests],
            joinUrl: $account->provider === EmailProvider::GMAIL
                ? 'https://meet.google.com/'.implode('-', str_split(substr(hash('xxh128', $meeting['title']), 0, 10), 4))
                : 'https://teams.microsoft.com/l/meetup-join/'.hash('xxh128', $meeting['title']),
        ), $account);
    }

    private function at(int $days, string $time): CarbonImmutable
    {
        return now(ShowcaseData::TIMEZONE)->addDays($days)->setTimeFromTimeString($time)->utc();
    }
}
