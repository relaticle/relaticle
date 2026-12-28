<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Google\Service\Exception as GoogleServiceException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Livewire\OutboxTable;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\CancelRunMail;
use Relaticle\Sequences\Actions\DeliverStep;
use Relaticle\Sequences\Actions\HandOffMessage;
use Relaticle\Sequences\Actions\QueueMessage;
use Relaticle\Sequences\Actions\RecordDelivery;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Models\SequenceSuppression;

mutates(DeliverStep::class, QueueMessage::class, ApproveMessage::class, RecordDelivery::class, HandOffMessage::class, CancelRunMail::class, SettleMessage::class, SequenceMail::class);

beforeEach(sequenceDeliveryFixture());

it('queues once and advances only on sent', function (): void {
    $enrollment = ($this->ready)('draft');

    ($this->due)();
    ($this->due)();

    $review = ($this->message)($enrollment);
    expect($review)->toMatchArray(['state' => 'review', 'sender' => 'olivia@acme.test', 'recipient' => 'lee@northwind.test', 'subject' => 'Your renewal offer'])
        ->and($review['body'])->toContain('Hello, the offer is attached.')->toContain('data-sequence-unsubscribe')
        ->and(($this->mail)())->toBeNull()
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email);

    ($this->approve)($enrollment)->assertHasNoErrors();
    ($this->due)();
    ($this->approve)($enrollment);
    ($this->due)();

    $queued = ($this->mail)();
    expect(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->whereNot('status', EmailStatus::DRAFT)->count())->toBe(1)
        ->and($queued->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->message)($enrollment)['state'])->toBe('queued')
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0)
        ->and($this->requests)->toBe([]);

    $this->travelTo('2027-01-06 10:00:00');
    ($this->covered)();
    ($this->outbox)();
    ($this->outbox)();
    ($this->due)();

    $callDate = ($this->planned)($enrollment, $this->call);
    $run = ($this->run)($enrollment);
    expect($callDate)->toBe('2027-01-08')
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['to'])->toBe([['email' => 'lee@northwind.test', 'name' => null]])
        ->and(UnsubscribeLink::read(Str::afterLast($this->requests[0]['unsubscribe_url'], '/')))->toBe(['workspace_id' => $this->workspace->id, 'address' => 'lee@northwind.test'])
        ->and($queued->refresh()->status)->toBe(EmailStatus::SENT)
        ->and($queued->sent_at->toDateTimeString())->toBe('2027-01-06 10:00:00')
        ->and($run['row']->step_id)->toBe($this->call)
        ->and($run['message'])->toBeNull()
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'message_sent')->value('occurred_at'))->toBe('2027-01-06 10:00:00')
        ->and(DB::table('sequence_run_messages')->where('run_id', $enrollment->run_id)->where('email_id', $queued->id)->count())->toBe(1);
});

it('makes zero provider calls for a message cancelled before handoff and pauses the run', function (): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();
    expect($queued->status)->toBe(EmailStatus::QUEUED)
        ->and(($this->message)($enrollment)['state'])->toBe('queued');

    livewire(OutboxTable::class)->callAction(TestAction::make('cancel')->table($queued));
    ($this->outbox)();
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toBe([])
        ->and($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and([$run['row']->state, $run['row']->step_id])->toBe(['paused', $this->email])
        ->and($run['message']['state'])->toBe('cancelled')
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
});

it('makes zero provider calls when something changed between the claim and the worker', function (string $change, array $expected): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)('automatic', ['body' => '<p>Your quote is {{opportunity.amount}}.</p>'], ['amount' => 100]);
    ($this->due)();
    $claimed = ($this->claim)();

    match ($change) {
        'stop' => ($this->stop)($enrollment),
        'opt out' => ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors(),
        'plan approval revoked' => ($this->editor)()->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors(),
        'mailbox consent revoked' => ($this->editor)()->call('revokeConsent', DB::table('sequence_mailbox_consents')->value('id'))->assertHasNoErrors(),
        'protected value changed' => $this->renewal->update(['custom_attributes' => ['amount' => 120]]),
        'chosen address removed' => $this->person->update(['custom_attributes' => ['emails' => ['other@northwind.test']]]),
        'reply detection lost' => $this->account->update(['inbound_gap_reason' => InboundCoverage::HISTORY_EXPIRED, 'inbound_gap_at' => now()]),
    };
    expect(($this->work)($claimed))->toBeNull();
    ($this->due)();

    expect($this->requests)->toBe([])
        ->and($this->lookups)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe([...$expected, 'cancelled'])
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'stop' => ['stop', ['stopped', null]],
    'opt out' => ['opt out', ['automation_held', 'suppressed']],
    'plan approval revoked' => ['plan approval revoked', ['automation_held', 'plan_revoked']],
    'mailbox consent revoked' => ['mailbox consent revoked', ['automation_held', 'consent_revoked']],
    'protected value changed' => ['protected value changed', ['review_needed', null]],
    'chosen address removed' => ['chosen address removed', ['failed', null]],
    'reply detection lost' => ['reply detection lost', ['automation_held', 'sync_history_expired']],
]);

it('sends no queued email once the hosted plan no longer includes sequences', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro])->save();
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $claimed = ($this->claim)();
    $this->workspace->forceFill(['trial_ends_at' => now()->addDay()])->save();

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and($enrollment->run()->sole()->state)->toBe('failed');
});

it('puts a claimed message back until the mailbox has synced, then sends it once', function (): void {
    Bus::fake([SendEmailJob::class]);
    $enrollment = ($this->ready)();
    ($this->due)();
    $this->travel(30)->minutes();
    $claimed = ($this->claim)();

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($claimed->scheduled_for->toDateTimeString())->toBe('2027-01-04 09:31:00')
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);

    ($this->covered)();
    $this->travel(1)->minutes();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('moves a send that became due outside the sequence hours to the next window', function (string $timezone, string $queued, string $due, string $next): void {
    Bus::fake([SendEmailJob::class]);
    $this->owner->update(['timezone' => $timezone]);
    $this->travelTo($queued);
    ($this->covered)();
    $enrollment = ($this->ready)();
    ($this->due)();
    $this->travelTo($due);
    ($this->covered)();
    $claimed = ($this->claim)();

    expect(($this->work)($claimed))->toBeNull()
        ->and($this->requests)->toBe([])
        ->and($claimed->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($claimed->scheduled_for->toDateTimeString())->toBe($next)
        ->and(($this->state)($enrollment))->toBe(['queued', null, 'queued']);
})->with([
    'after hours on a Friday' => ['UTC', '2027-01-04 09:00:00', '2027-01-08 18:30:00', '2027-01-11 09:00:00'],
    'before hours in New York' => ['America/New_York', '2027-01-04 14:00:00', '2027-01-05 13:30:00', '2027-01-05 14:00:00'],
]);

it('sends once and holds the run when the provider may have accepted the message', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->due)();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toBe([$mail->rfc_message_id])
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain'])
        ->and($run['recovery'])->toBe('confirm_sent')
        ->and($run['row']->step_id)->toBe($this->email)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0)
        ->and(DB::table('sequence_tasks')->count())->toBe(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.uncertain'))
        ->assertSeeHtml('data-mark-sent')->assertSeeHtml('data-resend-message')->assertDontSeeHtml('data-retry-reminder');

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]]);
    ($this->retry)($enrollment);
    ($this->due)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toHaveCount(2)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain'])
        ->and(DB::table('sequence_messages')->count())->toBe(1)
        ->and(Email::query()->count())->toBe(1);
});

it('does not send again after an abandoned claim is reclaimed', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw new RuntimeException('Connection reset by peer'));
    $enrollment = ($this->ready)();
    ($this->due)();
    $mail = ($this->claim)();
    ($this->work)($mail);
    $this->travel(config('email-integration.outbox.reclaim_sending_after_minutes') + 1)->minutes();
    ($this->covered)();

    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($this->lookups)->toHaveCount(1)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);
});

it('settles an uncertain message as sent when a later lookup finds it', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    $this->travelTo('2027-01-05 10:00:00');
    ($this->covered)();
    ($this->provider)(find: fn (): array => ['provider_message_id' => 'found-1', 'thread_id' => 'thread-offer', 'rfc_message_id' => $mail->rfc_message_id]);

    livewire(OutboxTable::class)->filterTable('status_tab', 'failed')->callAction([['name' => 'retry', 'context' => ['table' => true, 'recordKey' => $mail->id]]]);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(1)
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07')
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('settles an uncertain message as sent when the mailbox sync finds its copy', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->due)();
    expect(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);

    resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
        providerMessageId: 'found-1', rfcMessageId: '<replaced@mail.gmail.com>', threadId: 'thread-offer', inReplyTo: null, subject: 'Your renewal offer', snippet: 'Hello', sentAt: now(),
        direction: EmailDirection::OUTBOUND, folder: EmailFolder::Sent, hasAttachments: false, isRead: true, bodyText: 'Hello', bodyHtml: null,
        participants: [['email_address' => 'lee@northwind.test', 'name' => null, 'role' => 'to']], attachments: [], reconciliationMessageId: $mail->rfc_message_id,
    ));

    expect(Email::query()->sole()->is($mail))->toBeTrue()
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call)
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(1);
});

it('lets the owner mark an uncertain message as sent and plans the next step from that time', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    $this->travelTo('2027-01-06 15:00:00');
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $id = ($this->message)($enrollment)['id'];
    ($this->as)($teammate);
    ($this->recipients)($enrollment)->assertDontSeeHtml('data-mark-sent')->assertSee('Only Olivia Owner, who sends this email, can decide this.')
        ->call('settle', $enrollment->id, $id, 'sent', '2027-01-05T11:30')->assertForbidden();
    ($this->as)($this->owner);
    ($this->settle)($enrollment, 'sent', '2027-01-07T11:30')->assertHasErrors('message');
    expect(($this->state)($enrollment))->toBe(['automation_held', 'uncertain', 'uncertain']);

    ($this->settle)($enrollment, 'sent', '2027-01-05T11:30')->assertHasNoErrors();

    $run = ($this->run)($enrollment);
    expect($this->requests)->toHaveCount(1)
        ->and($run['row']->step_id)->toBe($this->call)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-07')
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and($mail->sent_at->toDateTimeString())->toBe('2027-01-05 11:30:00')
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'marked_sent')->value('occurred_at'))->toBe('2027-01-05 11:30:00')
        ->and(DB::table('sequence_run_messages')->where('email_id', $mail->id)->count())->toBe(1);
    ($this->work)($mail);
    expect($this->requests)->toHaveCount(1);
});

it('sends an uncertain message again only on the owner’s word, after one more lookup and every check', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();
    ($this->provider)();

    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->where('reason', 'resend')->value('actor_id'))->toBe($this->owner->id);
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($this->lookups)->toHaveCount(2)
        ->and($this->requests[1]['rfc_message_id'])->toBe($this->requests[0]['rfc_message_id'])
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(Email::query()->count())->toBe(1)
        ->and(($this->run)($enrollment)['row']->step_id)->toBe($this->call);
});

it('does not send again on purpose to an address that opted out in between', function (): void {
    [$enrollment] = ($this->uncertain)();
    ($this->provider)();
    ($this->settle)($enrollment, 'resend')->assertHasNoErrors();
    $claimed = ($this->claim)();
    ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors();

    ($this->work)($claimed);

    expect($this->requests)->toHaveCount(1)
        ->and(($this->state)($enrollment))->toBe(['automation_held', 'suppressed', 'cancelled']);
});

it('stops an uncertain run without another provider call', function (): void {
    [$enrollment, $mail] = ($this->uncertain)();

    ($this->stop)($enrollment);
    ($this->work)($mail);

    expect($this->requests)->toHaveCount(1)
        ->and(($this->run)($enrollment)['row']->state)->toBe('stopped')
        ->and($mail->refresh()->status)->toBe(EmailStatus::FAILED);
});

it('shows a definite refusal with its reason and retries the same message in the next window', function (): void {
    Bus::fake([SendEmailJob::class]);
    ($this->provider)(fn () => throw new GoogleServiceException('Invalid To header', 400));
    $enrollment = ($this->ready)('draft');
    ($this->due)();
    ($this->approve)($enrollment)->assertHasNoErrors();
    $mail = ($this->claim)();
    expect(($this->work)($mail, final: true))->toBeInstanceOf(GoogleServiceException::class);

    $failed = ($this->run)($enrollment);
    expect(($this->state)($enrollment))->toBe(['automation_held', 'send_failed', 'failed'])
        ->and($failed['recovery'])->toBe('retry_send')
        ->and($failed['message']['error'])->toContain('Invalid To header')
        ->and($failed['row']->step_id)->toBe($this->email);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.send_failed'))->assertSee('Invalid To header');

    $this->travelTo('2027-01-09 10:00:00');
    ($this->covered)();
    ($this->provider)();
    ($this->retry)($enrollment)->assertHasNoErrors();
    ($this->due)();
    expect(($this->state)($enrollment))->toBe(['waiting', null, null]);
    ($this->recipients)($enrollment)->assertSee(__('sequences::authority.wait_pace'))->assertDontSee('Invalid To header');

    $this->travelTo('2027-01-11 08:00:00');
    ($this->covered)();
    ($this->due)();

    expect(($this->state)($enrollment))->toBe(['queued', null, 'queued'])
        ->and(($this->message)($enrollment)['id'])->toBe($failed['message']['id'])
        ->and(Email::query()->count())->toBe(1)
        ->and($mail->refresh()->status)->toBe(EmailStatus::QUEUED)
        ->and($mail->scheduled_for->toDateTimeString())->toBe('2027-01-11 09:00:00');
    ($this->recipients)($enrollment)->assertDontSee(Str::before(__('sequences::progress.retry_at'), ':'));
    ($this->outbox)();
    expect($mail->refresh()->status)->toBe(EmailStatus::QUEUED);

    $this->travelTo('2027-01-11 09:00:00');
    ($this->covered)();
    ($this->work)(($this->claim)());

    expect($this->requests)->toHaveCount(2)
        ->and($mail->refresh()->status)->toBe(EmailStatus::SENT)
        ->and(($this->planned)($enrollment, $this->call))->toBe('2027-01-13');
});

it('cancels the queued email when the run exits and never claims to recall one', function (string $exit, array $expected): void {
    $enrollment = ($this->ready)();
    ($this->due)();
    $queued = ($this->mail)();
    if ($exit === 'reply') {
        $thread = fn (EmailDirection $direction, string $id): Email => resolve(StoreEmailAction::class)->execute($this->account, new FetchedEmailData(
            providerMessageId: $id, rfcMessageId: "<$id@mail.test>", threadId: 'thread-earlier', inReplyTo: null, subject: 'Earlier note', snippet: 'Hello', sentAt: now(),
            direction: $direction, folder: $direction === EmailDirection::OUTBOUND ? EmailFolder::Sent : EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: 'Hello', bodyHtml: null,
            participants: [
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'olivia@acme.test' : 'lee@northwind.test', 'name' => null, 'role' => 'from'],
                ['email_address' => $direction === EmailDirection::OUTBOUND ? 'lee@northwind.test' : 'olivia@acme.test', 'name' => null, 'role' => 'to'],
            ], attachments: [],
        ));
        $thread(EmailDirection::OUTBOUND, 'earlier-1');
        $this->travel(1)->minutes();
    }

    match ($exit) {
        'stop' => ($this->stop)($enrollment),
        'pause' => ($this->controls)($enrollment)->set('reason', 'On holiday')->call('apply', 'paused')->assertHasNoErrors(),
        'opt out' => ($this->controls)($enrollment)->call('apply', 'opted_out')->assertHasNoErrors(),
        'unsubscribe link' => resolve(SuppressAddress::class)->execute($this->workspace, 'Lee@Northwind.test', SequenceSuppression::UNSUBSCRIBED, 'link:1'),
        'reply' => $thread(EmailDirection::INBOUND, 'reply-1'),
    };
    expect($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(DB::table('sequence_messages')->sole()->state)->toBe('cancelled');
    ($this->outbox)();
    ($this->due)();

    expect($this->requests)->toBe([])
        ->and($queued->refresh()->status)->toBe(EmailStatus::CANCELLED)
        ->and(($this->state)($enrollment))->toBe([...$expected, 'cancelled'])
        ->and(($this->events)($enrollment, 'message_sent'))->toBe(0);
})->with([
    'stop' => ['stop', ['stopped', null]],
    'pause' => ['pause', ['paused', null]],
    'opt out' => ['opt out', ['automation_held', 'suppressed']],
    'unsubscribe link' => ['unsubscribe link', ['automation_held', 'suppressed']],
    'reply' => ['reply', ['replied', null]],
]);
