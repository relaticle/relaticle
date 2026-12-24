<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\Opportunity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\ProposalPlanService;
use Relaticle\Chat\Tools\Sequences\EnrollRecordsTool;
use Relaticle\Chat\Tools\Sequences\ListSequenceRunsTool;
use Relaticle\EmailIntegration\Actions\ConfirmInboundCheck;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\InboundCoverage;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\CheckDelivery;
use Relaticle\Sequences\Actions\LiftSuppression;
use Relaticle\Sequences\Actions\OptOutRun;
use Relaticle\Sequences\Actions\PrepareStep;
use Relaticle\Sequences\Actions\ProcessDeliveryReport;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Data\ReplyDetection;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\DeliveryQuery;

mutates(CheckDelivery::class, SuppressAddress::class, AddSuppression::class, LiftSuppression::class, OptOutRun::class, ProcessDeliveryReport::class,
    DeliveryQuery::class, ReplyDetection::class, UnsubscribeController::class, UnsubscribeLink::class, InboundCoverage::class, ConfirmInboundCheck::class);

beforeEach(sequenceDeliverySafetyFixture());

it('suppresses on a definitive hard bounce, notes a delay and asks the owner about a report it cannot read', function (string $kind, ?array $recipients, array $expected): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);

    ($this->report)('thread-renewal', $recipients);

    $run = ($this->run)($enrollment);
    expect([($this->suppressions)()->pluck('reason')->all(), $run['progress'], $enrollment->refresh()->ended_at])->toBe([$expected['suppressed'], $expected['state'], null])
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->whereIn('reason', ['bounced', 'delivery_delayed', 'match'])->pluck('detail', 'reason')->all())->toBe($expected['events'])
        ->and(DB::table('sequence_signals')->where('kind', 'reply')->count())->toBe(0);
    if ($kind === 'unreadable') {
        expect($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report']);
        ($this->recipients)($enrollment)->assertSee(__('sequences::progress.match_bounce'))->assertSee(__('sequences::progress.match_bounce_report'))
            ->call('confirmMatch', $enrollment->id, $run['match']['id'])->assertHasNoErrors();
        $row = ($this->suppressions)()->sole();
        expect([$row->reason, $row->recorded_by])->toBe(['bounced', $this->owner->id])
            ->and(($this->run)($enrollment)['progress'])->toBe('open');
    }
})->with([
    'a permanent failure for the enrolled address' => ['hard', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']],
        ['suppressed' => ['bounced'], 'state' => 'open', 'events' => ['bounced' => '5.1.1']]],
    'a null MX for the domain of the enrolled address' => ['hard', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.10']],
        ['suppressed' => ['bounced'], 'state' => 'open', 'events' => ['bounced' => '5.1.10']]],
    'a temporary failure' => ['soft', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '4.2.2']],
        ['suppressed' => [], 'state' => 'open', 'events' => ['delivery_delayed' => '4.2.2']]],
    'a delay notice' => ['soft', [['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1']],
        ['suppressed' => [], 'state' => 'open', 'events' => ['delivery_delayed' => '4.4.1']]],
    'a report without machine-readable status' => ['unreadable', null,
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a permanent failure that names another address' => ['unreadable', [['recipient' => 'someone@elsewhere.test', 'action' => 'failed', 'status' => '5.1.1']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a rejection because the sender failed authentication' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.7.26']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a full mailbox' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.2.2']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a rejected sender address' => ['unreadable', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.8']],
        ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
    'a failure and a delay for the enrolled address in one report' => ['unreadable', [
        ['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1'], ['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1'],
    ], ['suppressed' => [], 'state' => 'match_needed', 'events' => ['match' => 'report']]],
]);

it('suppresses on a hard bounce that arrives after the run ended and changes nothing else about the run', function (?array $recipients, array $suppressed, array $events): void {
    ($this->publish)(($this->steps)(['manual']));
    $enrollment = ($this->enroll)($this->renewal);
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    livewire(StepControls::class, ['enrollmentId' => $enrollment->id])->set('date', '2027-01-04T09:00')->call('apply', 'sent')->assertHasNoErrors();
    $ended = [DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(), $enrollment->refresh()->ended_at?->toDateTimeString()];
    expect($ended[1])->not->toBeNull();
    $this->travel(2)->minutes();

    ($this->report)('thread-renewal', $recipients);

    expect(($this->suppressions)()->pluck('reason', 'address')->all())->toBe($suppressed)
        ->and([DB::table('sequence_runs')->where('id', $enrollment->run_id)->first(), $enrollment->refresh()->ended_at?->toDateTimeString()])->toEqual($ended)
        ->and(DB::table('sequence_run_events')->where('run_id', $enrollment->run_id)->whereIn('reason', ['bounced', 'delivery_delayed', 'match'])->pluck('detail', 'reason')->all())->toBe($events)
        ->and(DB::table('sequence_signals')->whereNull('processed_at')->count())->toBe(0);
})->with([
    'a permanent failure for the enrolled address' => [[['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']], ['lee@northwind.test' => 'bounced'], ['bounced' => '5.1.1']],
    'a delay notice' => [[['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.1']], [], []],
    'a report it cannot read' => [null, [], []],
    'a rejection that is not about the address' => [[['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.7.26']], [], []],
]);

it('asks the owner about a read receipt in a linked conversation, as it does for any report it cannot read', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    $headers = ['content-type' => 'multipart/report; report-type=disposition-notification; boundary="b1"'];
    $mime = "Content-Type: {$headers['content-type']}\r\n\r\n--b1\r\nContent-Type: text/plain\r\n\r\nYour message was read.\r\n--b1\r\n"
        ."Content-Type: message/disposition-notification\r\n\r\nFinal-Recipient: rfc822;lee@northwind.test\r\nDisposition: manual-action/MDN-sent-manually; displayed\r\n\r\n--b1--\r\n";

    ($this->store)(($this->mail)('thread-renewal', EmailDirection::INBOUND, [
        'from' => 'lee@northwind.test', 'subject' => 'Read: Your renewal offer',
        'automatic' => FetchedEmailData::automaticFrom($headers, 'lee@northwind.test'), 'report' => DeliveryReport::fromMime($mime),
    ]));

    $run = ($this->run)($enrollment);
    expect([$run['progress'], $enrollment->refresh()->ended_at])->toBe(['match_needed', null])
        ->and($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report'])
        ->and(($this->suppressions)())->toHaveCount(0)
        ->and(DB::table('sequence_signals')->pluck('kind')->all())->toBe(['bounce']);
});

it('lets an unprocessed delivery report hold only the run it belongs to', function (string $named, array $expected): void {
    Queue::fake([ProcessSignalJob::class]);
    $this->person->update(['custom_attributes' => ['emails' => ['lee@northwind.test', 'lee.park@northwind.test']]]);
    $first = ($this->ready)();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->expansion->id => 'opportunity'])
        ->call('recipient', $this->expansion->id, $this->person->id)->set("rows.{$this->expansion->id}.address", 'lee.park@northwind.test')
        ->call('start')->assertHasNoErrors();
    $second = Enrollment::query()->where('target_id', $this->expansion->id)->sole();
    if ($second->run->state === 'pending') {
        ($this->recipients)($second)->call('resolve', $second->id, true)->assertHasNoErrors();
    }
    ($this->linked)($first, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->report)('thread-renewal', [['recipient' => $named, 'action' => 'failed', 'status' => '5.1.1']]);
    expect(DB::table('sequence_signals')->whereNull('processed_at')->pluck('kind')->all())->toBe(['bounce']);

    ($this->due)();
    $state = fn (Enrollment $row): ?string => ($this->run)($row)['wait'] ?? ($this->held)($row);
    expect([$state($first), $state($second)])->toBe($expected[0]);

    DB::table('sequence_signals')->update(['attempts' => 6, 'attempted_at' => now()]);
    $this->travel(1)->minutes();
    ($this->due)();
    expect([$state($first), $state($second)])->toBe($expected[1]);
})->with([
    'a report that names the address of the linked run' => ['lee@northwind.test', [['signals', 'outbox'], ['signal_stalled', 'outbox']]],
    'a report in that conversation that names the address of another run' => ['lee.park@northwind.test', [['signals', 'signals'], ['signal_stalled', 'signal_stalled']]],
]);

it('looks up suppression once for a page of runs, however many of them have an address', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    $third = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind services', 'contact_id' => $this->person->id]);
    foreach ([$this->renewal, $this->expansion, $third] as $opportunity) {
        ($this->enroll)($opportunity);
    }
    ($this->suppress)();
    $list = fn (): array => json_decode(resolve(ListSequenceRunsTool::class)->handle(new Request(['sequence_id' => $this->sequence->id])), true, flags: JSON_THROW_ON_ERROR)['data'];

    $listed = [];
    $with = ($this->queries)(function () use ($list, &$listed): void {
        $listed = $list();
    })->count();
    DB::table('sequence_enrollments')->update(['address' => null]);
    $without = ($this->queries)(fn () => $list())->count();

    expect(array_column($listed, 'suppressed'))->toBe([true, true, true])
        ->and($with - $without)->toBe(1);
});

it('asks the owner when the status of a Microsoft delivery report cannot be fetched', function (Closure $failure): void {
    Sleep::fake();
    $this->account->update(['provider' => 'azure', 'access_token' => 'access', 'refresh_token' => 'refresh', 'token_expires_at' => now()->addHour()]);
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/mailFolders/inbox*' => Http::response(['id' => 'inbox-folder-id', 'displayName' => 'Inbox']),
        'https://graph.microsoft.com/v1.0/me/mailFolders/drafts*' => Http::response(['id' => 'drafts-folder-id', 'displayName' => 'Drafts']),
        'https://graph.microsoft.com/v1.0/me/mailFolders/sentitems*' => Http::response(['id' => 'sent-folder-id', 'displayName' => 'Sent Items']),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1/$value*' => $failure(),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1*' => Http::response([
            'id' => 'DSN1', 'internetMessageId' => '<dsn-1@outlook.test>', 'conversationId' => 'thread-renewal', 'subject' => 'Undeliverable: Your renewal offer',
            'bodyPreview' => 'Delivery has failed', 'receivedDateTime' => now()->toIso8601ZuluString(), 'isRead' => false, 'hasAttachments' => false,
            'parentFolderId' => 'inbox-folder-id', 'from' => ['emailAddress' => ['address' => 'postmaster@outlook.com', 'name' => null]],
            'toRecipients' => [['emailAddress' => ['address' => $this->account->email_address, 'name' => null]]], 'ccRecipients' => [], 'bccRecipients' => [],
            'body' => ['contentType' => 'html', 'content' => '<p>Delivery has failed.</p>'],
            'internetMessageHeaders' => [['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']],
        ]),
    ]);

    (new StoreEmailJob($this->account->refresh(), 'DSN1'))->handle(resolve(MailServiceFactoryInterface::class), resolve(StoreEmailAction::class));

    $run = ($this->run)($enrollment);
    expect(DB::table('emails')->where('provider_message_id', 'DSN1')->count())->toBe(1)
        ->and([$run['progress'], $enrollment->refresh()->ended_at])->toBe(['match_needed', null])
        ->and($run['match'])->toMatchArray(['kind' => 'bounce', 'doubt' => 'report'])
        ->and(($this->suppressions)())->toHaveCount(0);
    ($this->recipients)($enrollment)->assertSee(__('sequences::progress.match_bounce_report'));
})->with([
    'a throttled request' => [fn () => Http::response('', 429)],
    'a server error' => [fn () => Http::response('', 503)],
    'a timeout' => [fn () => Http::failedConnection()],
]);

it('ignores a delivery report outside the conversation of a linked message', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);

    ($this->report)('thread-other', [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]);

    expect(($this->suppressions)())->toHaveCount(0)
        ->and(DB::table('sequence_signals')->count())->toBe(0)
        ->and(($this->run)($enrollment)['progress'])->toBe('open');
});

it('lets an owner or admin lift a suppression, refuses a member and restarts nothing', function (): void {
    $enrollment = ($this->ready)();
    ($this->optOut)();
    ($this->due)();
    $id = ($this->suppressions)()->sole()->id;
    $member = ($this->member)(WorkspaceRole::Member, 'Tom Teammate');

    ($this->as)($member);
    livewire(Suppressions::class)->assertSee('lee@northwind.test')->assertDontSeeHtml('data-lift')->call('lift', $id)->assertForbidden();
    expect(($this->suppressions)()->sole()->lifted_at)->toBeNull();

    ($this->as)($this->owner);
    $this->travel(5)->minutes();
    livewire(Suppressions::class)->assertSeeHtml('data-lift')->call('lift', $id)->assertHasNoErrors()->assertDontSee('lee@northwind.test');

    $lifted = ($this->suppressions)()->sole();
    expect([$lifted->lifted_by, $lifted->lifted_at])->toBe([$this->owner->id, '2027-01-04 09:05:00'])
        ->and(($this->held)($enrollment))->toBe('suppressed');
    $this->account->update(['inbound_covered_at' => now()]);
    expect(($this->again)($enrollment))->toBeNull()
        ->and(($this->progress)($enrollment))->toBe('queued');
    ($this->optOut)();
    expect(($this->suppressions)())->toHaveCount(2)
        ->and(DB::table('emails')->where('status', EmailStatus::CANCELLED)->count())->toBe(1);
});

it('searches the suppressed addresses of the workspace', function (): void {
    ($this->suppress)('lee@northwind.test');
    ($this->suppress)('kim@harborline.test');

    livewire(Suppressions::class)->assertSee('lee@northwind.test')->assertSee('kim@harborline.test')
        ->set('search', 'harbor')->assertSee('kim@harborline.test')->assertDontSee('lee@northwind.test');
});

it('freezes the unsubscribe link into the message of a step that runs without a person only', function (): void {
    $enrollment = ($this->ready)();

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->auto);
    $again = resolve(PrepareStep::class)->execute($this->owner, $enrollment->refresh(), $this->auto);

    preg_match('#href="([^"]+/sequences/unsubscribe/[^"]+)"#', $prepared->body, $link);
    expect($link[1] ?? null)->not->toBeNull()
        ->and($again->body)->toBe($prepared->body)
        ->and(UnsubscribeLink::read(Str::afterLast($link[1], '/')))->toBe(['workspace_id' => $this->workspace->id, 'address' => 'lee@northwind.test']);
    $this->get($link[1])->assertOk()->assertSee('lee@northwind.test');

});

it('adds the real unsubscribe link exactly once to a step whose own text mentions the marker', function (string $body): void {
    $enrollment = ($this->ready)(($this->steps)(auto: ['body' => $body]));

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->auto);
    $again = resolve(PrepareStep::class)->execute($this->owner, $enrollment->refresh(), $this->auto);

    preg_match_all('#href="([^"]+/sequences/unsubscribe/[^"]+)"#', $prepared->body, $links);
    expect($links[1])->toHaveCount(1)
        ->and(UnsubscribeLink::read(Str::afterLast($links[1][0], '/')))->toBe(['workspace_id' => $this->workspace->id, 'address' => 'lee@northwind.test'])
        ->and($again->body)->toBe($prepared->body)
        ->and($again->revision)->toBe($prepared->revision);
})->with([
    'the marker as text' => ['<p>Reply data-sequence-unsubscribe to stop these emails.</p>'],
    'the marker as an attribute the author typed' => ['<p data-sequence-unsubscribe>No link here.</p>'],
]);

it('shows the assistant the notice of a suppressed address on the card of a start that only creates tasks', function (): void {
    ($this->publish)(($this->steps)(['manual']));
    ($this->suppress)();
    $preview = ($this->surface)('assistant', 'PreviewEnrollment', ($this->record)($this->renewal));
    expect($preview['notices'])->toBe([__('sequences::work.suppressed_notice')]);

    $result = json_decode(resolve(EnrollRecordsTool::class)->handle(new Request(['records' => [$preview['record']]])), true, flags: JSON_THROW_ON_ERROR);

    expect(collect(PendingAction::findOrFail($result['pending_action_id'])->display_data['fields'])->pluck('value')->all())
        ->toContain(__('sequences::work.suppressed_notice'));
});

it('asks for a click of its own before the assistant starts a run that sends without a person', function (string $mode, bool $alone): void {
    ($this->publish)(($this->steps)(auto: ['mode' => $mode]));
    ($this->activate)();
    ($this->consent)($this->account);
    $preview = ($this->surface)('assistant', 'PreviewEnrollment', ($this->record)($this->renewal));
    $result = json_decode(resolve(EnrollRecordsTool::class)->handle(new Request(['records' => [$preview['record']]])), true, flags: JSON_THROW_ON_ERROR);
    $card = livewire(ProposalCard::class)->call('setActive', $result['pending_action_id']);

    $card->dispatch('proposal:create-current');
    expect(Enrollment::query()->count())->toBe($alone ? 0 : 1);
    resolve(ProposalPlanService::class)->approveAll(PendingAction::findOrFail($result['pending_action_id']), $this->owner);
    expect(Enrollment::query()->count())->toBe($alone ? 0 : 1);

    if ($alone) {
        $card->assertSee(__('Own approval'))->call('createCurrent')->assertHasNoErrors();
        expect(Enrollment::query()->count())->toBe(1);
    }
})->with(['sends by itself' => ['automatic', true], 'a person approves each email' => ['draft', false]]);

it('tells the assistant that a run paused on a delivery report waits for its owner to read the report', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));
    ($this->due)();
    ($this->linked)($enrollment, 'thread-renewal', ['sent_at' => now()->subMinute()]);
    ($this->report)('thread-renewal', null);

    $result = ($this->surface)('assistant', 'UpdateSequenceRun', ($this->command)($enrollment, 'paused', ['reason' => 'Waiting']));

    expect($result['error'])->toContain('delivery report')->not->toContain('reply or meeting')->not->toContain('ends the run');
});

it('adds no unsubscribe link to the message of a reminder step', function (): void {
    $enrollment = ($this->ready)(($this->steps)(['manual', 'auto']));

    $prepared = resolve(PrepareStep::class)->execute($this->owner, $enrollment, $this->manual);

    expect($prepared->body)->toBe('<p>Hello again.</p>');
});

it('shows on each sending mailbox whether reply detection works, since when, and how to recover', function (): void {
    ($this->publish)();
    ($this->activate)();
    $row = fn (): array => collect(($this->editor)()->viewData('authority')['senders'])->firstWhere('mailbox_id', $this->account->id)['detection'];

    expect($row())->toMatchArray(['state' => 'working', 'reason' => null, 'action' => null]);
    ($this->editor)()->assertSee(__('sequences::authority.detection_working'));

    $this->travel(10)->minutes();
    expect($row())->toMatchArray(['state' => 'waiting', 'reason' => 'sync_stale', 'action' => null]);

    $this->account->update(['inbound_gap_reason' => InboundCoverage::FAILED_ITEMS, 'inbound_gap_at' => now(), 'inbound_gap_items' => ['M2']]);
    expect($row())->toMatchArray(['state' => 'gap', 'reason' => 'sync_failed_items', 'action' => 'confirm', 'canConfirm' => true]);
    ($this->editor)()->assertSee(__('sequences::authority.sync_failed_items'))->assertSeeHtml('data-confirm-mailbox');

    $admin = ($this->member)(WorkspaceRole::Admin, 'Ada Admin');
    ($this->as)($admin);
    expect($row()['canConfirm'])->toBeFalse();
    ($this->editor)()->assertDontSeeHtml('data-confirm-mailbox')->call('confirmMailbox', $this->account->id, (string) $row()['seen'])->assertForbidden();
    expect($this->account->refresh()->inbound_gap_reason)->toBe(InboundCoverage::FAILED_ITEMS);

    ($this->as)($this->owner);
    ($this->confirm)()->assertHasNoErrors();
    $checked = $this->account->refresh();
    expect([$checked->inbound_gap_reason, $checked->inbound_checked_by, $checked->inbound_checked_items])->toBe([null, $this->owner->id, ['M2']]);
});

it('keeps the suppression rules when email is switched off for the workspace', function (): void {
    $enrollment = ($this->ready)();
    ($this->suppress)();
    Feature::for(null)->deactivate(EmailIntegration::class);

    ($this->due)();

    expect(($this->held)($enrollment))->toBe('integration')
        ->and(DB::table('emails')->count())->toBe(0);
});
