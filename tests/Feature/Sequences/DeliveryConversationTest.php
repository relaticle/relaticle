<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\Sequences\Actions\PrepareStep;
use Relaticle\Sequences\Data\Conversation;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\ConversationQuery;

mutates(Conversation::class, ConversationQuery::class, PrepareStep::class);

beforeEach(sequenceDeliveryFixture());

beforeEach(function (): void {
    $this->follow = (string) Str::ulid();
    $this->plan = function (array $first = [], array $follow = []): void {
        $this->steps = fn (string $mode = 'automatic', array $email = []): array => [
            ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the quote', 'mode' => $mode, 'subject' => 'Your quote', 'body' => '<p>Hello, here is the quote.</p>', 'gap' => 0, 'policy' => 'ask', ...$first, ...$email],
            ['id' => $this->call, 'kind' => 'task', 'title' => 'Call about the quote', 'gap' => 0, 'policy' => 'ask'],
            ['id' => $this->follow, 'kind' => 'email', 'title' => 'Ask about the price', 'mode' => 'automatic', 'subject' => 'A price nobody sees', 'body' => '<p>Shall I hold the price?</p>', 'gap' => 0, ...$follow],
        ];
    };
    $this->outcome = fn (Enrollment $row, string $outcome): mixed => ($this->controls)($row)->call('apply', $outcome)->assertHasNoErrors();
    $this->followUp = function (Enrollment $row): void {
        ($this->due)();
        ($this->outcome)($row, 'completed');
        $this->travel(1)->hours();
        ($this->covered)();
        ($this->due)();
        ($this->outbox)();
    };
    $this->byHand = fn (string $thread, string $subject = 'Quote for Omar', ?ConnectedAccount $mailbox = null, ?CarbonInterface $at = null): Email => resolve(StoreEmailAction::class)
        ->execute($mailbox ?? $this->account, new FetchedEmailData(
            providerMessageId: (string) Str::ulid(), rfcMessageId: "<$thread@mail.test>", threadId: $thread, inReplyTo: null, subject: $subject, snippet: 'Hello', sentAt: $at ?? now(),
            direction: EmailDirection::OUTBOUND, folder: EmailFolder::Sent, hasAttachments: false, isRead: true, bodyText: 'Hello', bodyHtml: null,
            participants: [
                ['email_address' => ($mailbox ?? $this->account)->email_address, 'name' => null, 'role' => 'from'],
                ['email_address' => 'lee@northwind.test', 'name' => null, 'role' => 'to'],
            ], attachments: [],
        ));
    $this->received = fn (string $thread, string $body, ?string $automatic = null): Email => resolve(StoreEmailAction::class)
        ->execute($this->account, new FetchedEmailData(
            providerMessageId: 'reply-1', rfcMessageId: '<reply-1@mail.test>', threadId: $thread, inReplyTo: null, subject: 'Re: Quote for Omar', snippet: $body, sentAt: now(),
            direction: EmailDirection::INBOUND, folder: EmailFolder::Inbox, hasAttachments: false, isRead: false, bodyText: $body, bodyHtml: null,
            participants: [['email_address' => 'lee@northwind.test', 'name' => null, 'role' => 'from'], ['email_address' => 'olivia@acme.test', 'name' => null, 'role' => 'to']],
            attachments: [], automatic: $automatic,
        ));
    $this->sentByHand = function (string $thread, string $subject = 'Quote for Omar', ?ConnectedAccount $mailbox = null): Enrollment {
        $row = ($this->ready)('reminder');
        ($this->due)();
        ($this->byHand)($thread, $subject, $mailbox);

        return $row;
    };
    $this->history = fn (Enrollment $row): array => array_values(array_filter(($this->run)($row)['details']));
});

it('answers in the conversation of the email it sent before, with the subject that email had', function (): void {
    ($this->plan)(['subject' => 'Your quote of {{date.today}}']);
    $row = ($this->ready)();
    ($this->due)();
    ($this->outbox)();
    $this->travel(2)->days();
    ($this->covered)();
    ($this->followUp)($row);

    [$first, $second] = $this->requests;
    expect($first)->not->toHaveKey('in_reply_to')
        ->and($first['subject'])->toContain('4, 2027')
        ->and($second)->toMatchArray(['subject' => 'Re: '.$first['subject'], 'in_reply_to' => $first['rfc_message_id'], 'thread_id' => 'thread-offer'])
        ->and(($this->history)($row))->toBe([]);
});

it('answers in the conversation of an email the owner sent by hand, and shows its subject only to people who may see it', function (): void {
    ($this->plan)([], ['mode' => 'draft']);
    $row = ($this->sentByHand)('thread-hand');
    ($this->followUp)($row);

    expect(($this->message)($row)['subject'])->toBe('Re: Quote for Omar');
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    expect([$draft->thread_id, $draft->in_reply_to])->toBe(['thread-hand', '<thread-hand@mail.test>']);

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => WorkspaceRole::Member->value]);
    ($this->as)($teammate);
    ($this->recipients)($row)->assertDontSee('Quote for Omar')->assertSee(__('sequences::progress.subject_hidden'));
    ($this->as)($this->owner);

    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'in_reply_to' => '<thread-hand@mail.test>', 'thread_id' => 'thread-hand']);
});

it('never answers an invoice the owner sent between two steps, and one that comes later changes no approved draft', function (string $mode): void {
    ($this->plan)([], ['mode' => $mode]);
    $row = ($this->sentByHand)('thread-hand');
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->byHand)('thread-invoice', 'Invoice 1042');
    ($this->followUp)($row);
    if ($mode === 'draft') {
        $revision = ($this->message)($row)['revision'];
        ($this->byHand)('thread-invoice-2', 'Invoice 1043');
        $this->travel(5)->minutes();
        ($this->covered)();
        ($this->due)();
        expect(($this->message)($row)['revision'])->toBe($revision);
        ($this->approve)($row, $revision)->assertHasNoErrors();
        ($this->outbox)();
    }

    expect(DB::table('sequence_run_messages')->where('run_id', $row->run_id)->where('source', 'linked')->count())->toBe($mode === 'draft' ? 3 : 2)
        ->and($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'thread_id' => 'thread-hand', 'in_reply_to' => '<thread-hand@mail.test>']);
})->with(['automatic', 'draft']);

it('answers an email that synced only after its step was ticked and the run had moved on', function (): void {
    ($this->plan)([], ['gap' => 2]);
    $row = ($this->ready)('reminder');
    ($this->due)();
    $this->travel(10)->minutes();
    $sentAt = now();
    $this->travel(5)->minutes();
    ($this->outcome)($row, 'sent');
    ($this->due)();
    ($this->outcome)($row, 'completed');
    $this->travel(1)->hours();
    ($this->byHand)('thread-invoice', 'Invoice 1042');
    ($this->byHand)('thread-hand', at: $sentAt);

    $this->travelTo('2027-01-06 10:00:00');
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'thread_id' => 'thread-hand']);
});

it('answers the email that did the step when an invoice from the same time is found after it', function (): void {
    ($this->plan)();
    $row = ($this->ready)('reminder');
    ($this->due)();
    $this->travel(10)->minutes();
    $invoiceAt = now();
    $this->travel(10)->minutes();
    ($this->byHand)('thread-hand');
    ($this->byHand)('thread-invoice', 'Invoice 1042', at: $invoiceAt);
    ($this->followUp)($row);

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'thread_id' => 'thread-hand']);
});

it('answers no other email when the one of the earlier step was deleted', function (): void {
    ($this->plan)();
    $row = ($this->sentByHand)('thread-hand');
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->byHand)('thread-invoice', 'Invoice 1042');
    Email::query()->where('thread_id', 'thread-hand')->sole()->delete();
    ($this->followUp)($row);

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['subject'])->toBe('Your quote')
        ->and($this->requests[0])->not->toHaveKeys(['in_reply_to', 'thread_id'])
        ->and(($this->history)($row))->toContain(__('sequences::mail.new_unavailable'));
});

it('is not delayed by an invoice Outlook has not named, and starts new when the earlier step was skipped', function (): void {
    ($this->plan)();
    $row = ($this->ready)('reminder');
    ($this->due)();
    ($this->outcome)($row, 'skipped');
    ($this->byHand)(MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc', 'Invoice 1042');
    ($this->followUp)($row);

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['subject'])->toBe('Your quote')
        ->and($this->requests[0])->not->toHaveKeys(['in_reply_to', 'thread_id'])
        ->and(($this->message)($row))->toBeNull();
});

it('answers an email that is found while a question or an absence holds the run, and not one found while a person paused it', function (string $hold, array $expected): void {
    ($this->plan)();
    $row = ($this->ready)('reminder');
    ($this->due)();
    $this->travel(1)->hours();
    match ($hold) {
        'question' => ($this->received)('thread-other', 'Do you have a brochure?'),
        'absence' => ($this->received)('thread-hand', 'I am out of the office until January 11.', FetchedEmailData::AUTOMATIC_REPLY),
        'person' => ($this->controls)($row)->set('reason', 'Customer is away')->call('apply', 'paused')->assertHasNoErrors(),
    };
    ($this->byHand)('thread-hand', at: now()->subMinutes(30));
    ($this->byHand)('thread-invoice', 'Invoice 1042', at: now()->subMinutes(40));

    if ($hold === 'question') {
        ($this->recipients)($row)->call('declineMatch', $row->id, (string) $row->fresh(['run'])->pendingSignal())->assertHasNoErrors();
        $this->travel(5)->minutes();
    } elseif ($hold === 'absence') {
        $this->travelTo('2027-01-12 09:00:00');
        ($this->due)();
        $this->travel(5)->minutes();
    } else {
        ($this->controls)($row)->set('date', now()->addHour()->format('Y-m-d\TH:i'))->call('apply', 'resumed')->assertHasNoErrors();
        $this->travel(2)->hours();
        ($this->due)();
        ($this->outcome)($row, 'skipped');
    }
    ($this->covered)();
    ($this->due)();
    ($this->followUp)($row);

    expect($this->requests)->toHaveCount(1)
        ->and([$this->requests[0]['subject'], $this->requests[0]['thread_id'] ?? null])->toBe($expected);
})->with([
    ['question', ['Re: Quote for Omar', 'thread-hand']],
    ['absence', ['Re: Quote for Omar', 'thread-hand']],
    ['person', ['Your quote', null]],
]);

it('sends each email with its own subject when one conversation is off', function (): void {
    $this->settings = ['one_conversation' => false];
    ($this->plan)();
    $row = ($this->ready)();
    ($this->due)();
    ($this->outbox)();
    ($this->followUp)($row);

    expect($this->requests[1]['subject'])->toBe('A price nobody sees')
        ->and($this->requests[1])->not->toHaveKeys(['in_reply_to', 'thread_id']);
});

it('waits until Outlook has named the conversation, then answers in it', function (): void {
    ($this->plan)();
    $row = ($this->sentByHand)(MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc');
    ($this->followUp)($row);

    expect($this->requests)->toBe([])
        ->and(($this->run)($row)['wait'])->toBe(ConversationQuery::WAIT);
    ($this->recipients)($row)->assertSee(__('sequences::authority.wait_conversation'));

    Email::query()->where('thread_id', 'like', MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'%')->update(['thread_id' => 'conversation-1']);
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'thread_id' => 'conversation-1']);
});

it('starts a new conversation with the first subject once Outlook has not named it for a day, and says so', function (): void {
    ($this->plan)();
    $row = ($this->sentByHand)(MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc');
    ($this->followUp)($row);
    $this->travelTo('2027-01-05 08:59:00');
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();
    expect($this->requests)->toBe([]);

    $this->travelTo('2027-01-05 09:16:00');
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['subject'])->toBe('Your quote')
        ->and($this->requests[0])->not->toHaveKeys(['in_reply_to', 'thread_id'])
        ->and(($this->history)($row))->toContain(__('sequences::mail.new_unnamed'));
});

it('sends nothing when the person answers before Outlook has named the conversation', function (): void {
    ($this->plan)();
    $row = ($this->sentByHand)(MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX.'abc');
    ($this->followUp)($row);

    ($this->received)('conversation-1', 'Yes');
    $this->travelTo('2027-01-06 10:00:00');
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();

    expect(($this->run)($row)['progress'])->toBe('match_needed')
        ->and($this->requests)->toBe([])
        ->and(($this->mail)())->toBeNull();
});

it('asks for a new approval when an approved reply can no longer be one', function (): void {
    ($this->plan)([], ['mode' => 'draft']);
    $row = ($this->sentByHand)('thread-hand');
    ($this->followUp)($row);
    ($this->approve)($row)->assertHasNoErrors();
    expect(($this->state)($row)[2])->toBe('queued');

    Email::query()->where('rfc_message_id', '<thread-hand@mail.test>')->sole()->delete();
    ($this->outbox)();
    ($this->due)();

    $message = ($this->message)($row);
    expect($this->requests)->toBe([])
        ->and([$message['state'], $message['subject']])->toBe(['review', 'Your quote'])
        ->and($message['newConversation'])->toBe(__('sequences::mail.new_unavailable'));

    ($this->approve)($row)->assertHasNoErrors();
    ($this->outbox)();
    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['subject'])->toBe('Your quote')
        ->and($this->requests[0])->not->toHaveKey('in_reply_to');
});

it('starts a new conversation when the earlier email left another mailbox', function (): void {
    ($this->plan)();
    $other = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'email_address' => 'olivia.other@acme.test', 'is_default' => false,
    ])->refresh());
    $row = ($this->sentByHand)('thread-other', mailbox: $other);
    ($this->followUp)($row);

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0]['subject'])->toBe('Your quote')
        ->and($this->requests[0])->not->toHaveKeys(['in_reply_to', 'thread_id'])
        ->and(($this->history)($row))->toContain(__('sequences::mail.new_unavailable'));
});

it('holds a later email while a variable of the first subject is empty', function (): void {
    ($this->plan)(['subject' => 'Your quote for {{opportunity.amount}}']);
    $row = ($this->ready)('reminder', values: ['amount' => 100]);
    ($this->due)();
    ($this->byHand)('thread-hand');
    $this->renewal->update(['custom_attributes' => ['amount' => null]]);
    ($this->followUp)($row);

    expect(($this->run)($row)['progress'])->toBe('review_needed')
        ->and($this->requests)->toBe([])
        ->and(($this->mail)())->toBeNull();
});

it('keeps the conversation when a refused email is sent again', function (): void {
    ($this->plan)();
    $row = ($this->sentByHand)('thread-hand');
    ($this->due)();
    ($this->outcome)($row, 'completed');
    $this->travel(1)->hours();
    ($this->covered)();
    ($this->due)();
    $queued = ($this->mail)();
    ($this->controls)($row)->set('reason', 'Wait')->call('apply', 'paused')->assertHasNoErrors();
    expect($queued->refresh()->status)->toBe(EmailStatus::CANCELLED);
    DB::table('emails')->where('id', $queued->id)->update(['thread_id' => 'thread-wrong', 'in_reply_to' => null]);
    ($this->controls)($row)->set('date', now()->addHour()->format('Y-m-d\TH:i'))->call('apply', 'resumed')->assertHasNoErrors();
    $this->travel(2)->hours();
    ($this->covered)();
    ($this->due)();
    ($this->outbox)();

    expect($this->requests)->toHaveCount(1)
        ->and($this->requests[0])->toMatchArray(['subject' => 'Re: Quote for Omar', 'thread_id' => 'thread-hand', 'in_reply_to' => '<thread-hand@mail.test>']);
});

it('shows the subject of the conversation in the preview and in the plan before anything is sent', function (): void {
    ($this->plan)();
    $row = ($this->ready)('draft');

    $previews = ($this->run)($row)['previews'];
    $terms = collect(($this->editor)()->viewData('authority')['terms']->steps);
    expect($previews[$this->follow]->subject)->toBe('Re: Your quote')
        ->and($terms->firstWhere('id', $this->follow)['subject'])->toBe('Re: Your quote');
    ($this->recipients)($row)->assertDontSee('A price nobody sees');
});
