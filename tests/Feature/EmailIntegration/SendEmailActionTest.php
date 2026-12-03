<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use App\Support\PlainText;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Actions\LinkEmailAction;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\EmailThread;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\ConversationKeyResolver;
use Relaticle\EmailIntegration\Services\EmailInlineImageEmbedder;
use Relaticle\EmailIntegration\Services\EmailSendingService;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\EmailHtmlSanitizer;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(SendEmailAction::class, LinkEmailAction::class, EmailSendingService::class, ConnectedAccount::class, EmailInlineImageEmbedder::class, EmailAttachment::class, ForwardAttachmentCopyService::class, PlainText::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

    $this->account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'sender@example.com',
        'display_name' => 'Test Sender',
    ]));
});

it('persists a queued Email row for the outbox', function (): void {
    $sendData = [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello World',
        'body_html' => '<p>Test</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ];

    $email = app(SendEmailAction::class)->execute($this->user, $sendData);

    expect($email->status)->toBe(EmailStatus::QUEUED)
        ->and($email->direction)->toBe(EmailDirection::OUTBOUND)
        ->and($email->connected_account_id)->toBe($this->account->id)
        ->and($email->subject)->toBe('Hello World')
        ->and($email->batch_id)->toBeNull()
        // A stable Message-ID is stamped at queue time for retry de-duplication.
        ->and($email->rfc_message_id)->toMatch('/^<[0-9A-Za-z]+@.+>$/');
});

it('stores a readable text copy and snippet of the queued email', function (): void {
    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Partner program',
        'body_html' => '<p>Hi Kai,</p><p>I&#039;m Manuk &amp; I build Relaticle.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect($email->body->body_text)->toBe("Hi Kai,\n\nI'm Manuk & I build Relaticle.")
        ->and($email->snippet)->toBe("Hi Kai, I'm Manuk & I build Relaticle.");
});

it('stores the ticks of a checklist in the text copy of the queued email', function (): void {
    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Next steps',
        'body_html' => '<ul data-type="taskList"><li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li><li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li></ul>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect($email->body->body_text)->toBe("- [x] Call Bob\n- [ ] Send quote");
});

it('forbids queuing mail when the mailbox cannot send', function (): void {
    $this->account->update([
        'capabilities' => [
            'email' => true,
            'send' => false,
            'calendar' => false,
        ],
    ]);

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello World',
        'body_html' => '<p>Test</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]))->toThrow(HttpException::class);
});

it('forbids queuing mail when the mailbox is not active', function (EmailAccountStatus $status): void {
    $this->account->update(['status' => $status]);

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello World',
        'body_html' => '<p>Test</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]))->toThrow(HttpException::class);
})->with([
    'error' => EmailAccountStatus::ERROR,
    'reauth required' => EmailAccountStatus::REAUTH_REQUIRED,
]);

it('ignores an in_reply_to_email_id that belongs to another team', function (): void {
    // An email owned by a different tenant, with its own active connected account so
    // it is not filtered out by the ActiveAccountScope — only the workspace_id scope on
    // the reply lookup should exclude it.
    $otherUser = User::factory()->withWorkspace()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $otherUser->currentWorkspace->getKey(),
        'user_id' => $otherUser->getKey(),
    ]));
    $foreignEmail = Email::query()->create([
        'workspace_id' => $otherUser->currentWorkspace->getKey(),
        'user_id' => $otherUser->getKey(),
        'connected_account_id' => $otherAccount->getKey(),
        'rfc_message_id' => '<secret@other-team.com>',
        'provider_message_id' => 'provider-foreign',
        'thread_id' => 'foreign-thread-id',
        'subject' => 'Confidential',
        'snippet' => 'secret',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'status' => EmailStatus::SENT,
    ]);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: nothing',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => $foreignEmail->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    // The foreign thread_id / rfc_message_id must not leak into this tenant's email.
    expect($email->thread_id)->toBeNull()
        ->and($email->in_reply_to)->toBeNull();
});

it('does not thread onto a private teammate email', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $hidden = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->getKey(),
        'rfc_message_id' => '<private@example.com>',
        'provider_message_id' => 'provider-private',
        'thread_id' => 'private-thread',
        'subject' => 'Private',
        'snippet' => 'private',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'status' => EmailStatus::SENT,
    ]);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: nothing',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'in_reply_to_email_id' => $hidden->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->thread_id)->toBeNull()
        ->and($email->in_reply_to)->toBeNull();
});

it('threads onto a teammate email the sender may view', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $visible = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->getKey(),
        'rfc_message_id' => '<shared-with-team@example.com>',
        'provider_message_id' => 'provider-team',
        'thread_id' => 'team-thread',
        'subject' => 'Shared',
        'snippet' => 'shared',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'status' => EmailStatus::SENT,
    ]);
    EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
        'email_id' => $visible->getKey(),
        'shared_with' => $this->user->getKey(),
        'shared_by' => $teammate->getKey(),
    ]);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Shared',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'in_reply_to_email_id' => $visible->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->in_reply_to)->toBe('<shared-with-team@example.com>');
});

it('threads onto a private teammate email shared with the sender', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $shared = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->getKey(),
        'rfc_message_id' => '<shared-with-me@example.com>',
        'provider_message_id' => 'provider-shared-with-me',
        'thread_id' => 'shared-with-me-thread',
        'subject' => 'Shared with me',
        'snippet' => 'shared',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'status' => EmailStatus::SENT,
    ]);
    EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
        'email_id' => $shared->getKey(),
        'shared_by' => $teammate->id,
        'shared_with' => $this->user->id,
    ]);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Shared with me',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'in_reply_to_email_id' => $shared->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->in_reply_to)->toBe('<shared-with-me@example.com>');
});

it('ignores a link_to record that belongs to another team', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $foreignPerson = People::factory()->create([
        'workspace_id' => $otherUser->currentWorkspace->getKey(),
        'creator_id' => $otherUser->getKey(),
    ]);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ], People::class, $foreignPerson->getKey());

    expect($foreignPerson->emails()->whereKey($email->getKey())->exists())->toBeFalse();
});

it('does not copy a provider thread id from a different sending mailbox', function (): void {
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'other@example.com',
        'display_name' => 'Other Mailbox',
    ]));
    $sharedEmail = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $otherAccount->getKey(),
        'rfc_message_id' => '<shared@example.com>',
        'provider_message_id' => 'provider-shared',
        'thread_id' => 'gmail-thread-from-other-mailbox',
        'subject' => 'Shared mail',
        'snippet' => 'Shared',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'status' => EmailStatus::SENT,
    ]);

    $reply = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Shared mail',
        'body_html' => '<p>Reply from my mailbox</p>',
        'to' => [['email' => 'someone@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => $sharedEmail->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($reply->thread_id)->toBeNull()
        ->and($reply->in_reply_to)->toBe('<shared@example.com>');

    $captured = null;
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->once()->andReturnUsing(function (array $payload) use (&$captured): array {
        $captured = $payload;

        return [
            'provider_message_id' => 'provider-cross-mailbox',
            'thread_id' => 'new-thread-in-sender-mailbox',
            'rfc_message_id' => $payload['rfc_message_id'] ?? '<reply@example.com>',
        ];
    });
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    app(EmailSendingService::class)->send($reply);

    expect($captured)->not->toHaveKey('thread_id')
        ->and($captured['in_reply_to'])->toBe('<shared@example.com>');
});

it('syncs the email thread aggregate when an outbound reply is sent', function (): void {
    $original = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
        'rfc_message_id' => '<original@example.com>',
        'provider_message_id' => 'provider-original',
        'thread_id' => 'thread-reply-1',
        'subject' => 'Original Subject',
        'snippet' => 'Original',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'status' => EmailStatus::SENT,
    ]);
    $original->participants()->create([
        'email_address' => 'recipient@example.com',
        'name' => 'Recipient',
        'role' => 'from',
    ]);

    $reply = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Original Subject',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => 'Recipient']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => $original->getKey(),
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->once()->andReturn([
        'provider_message_id' => 'provider-reply',
        'thread_id' => 'thread-reply-1',
        'rfc_message_id' => '<reply@example.com>',
    ]);

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    app(EmailSendingService::class)->send($reply);

    $thread = EmailThread::query()
        ->where('connected_account_id', $this->account->getKey())
        ->where('thread_id', 'thread-reply-1')
        ->first();

    expect($thread)->not->toBeNull()
        ->and($thread->email_count)->toBe(2)
        ->and($thread->last_email_at->greaterThan($thread->first_email_at))->toBeTrue();
});

it('links the queued email to a CRM record via emailables', function (): void {
    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
    ]);

    $sendData = [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'jane@example.com', 'name' => 'Jane']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ];

    $email = app(SendEmailAction::class)->execute($this->user, $sendData, People::class, $person->id);

    $this->assertDatabaseHas('emailables', [
        'email_id' => $email->getKey(),
        'emailable_type' => $person->getMorphClass(),
        'emailable_id' => $person->id,
        'link_source' => 'manual',
    ]);

    expect($person->emails()->whereKey($email->getKey())->exists())->toBeTrue();
});

it('updates record metrics after a manually linked queued send is delivered', function (): void {
    $this->account->update([
        'email_address' => 'sender@acmecorp.com',
        'display_name' => 'Test Sender',
    ]);

    $person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
        'email_count' => 0,
        'outbound_email_count' => 0,
    ]);

    $sendData = [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'jane@clientcorp.com', 'name' => 'Jane']],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ];

    $email = app(SendEmailAction::class)->execute($this->user, $sendData, People::class, $person->id);

    expect($person->fresh()->email_count)->toBe(0);

    $sentAt = now()->subHour();
    $email->update([
        'status' => EmailStatus::SENT,
        'sent_at' => $sentAt,
    ]);

    app(LinkEmailAction::class)->execute($email->fresh());

    $person->refresh();

    expect($person->email_count)->toBe(1)
        ->and($person->outbound_email_count)->toBe(1)
        ->and($person->last_email_at?->timestamp)->toBe($sentAt->timestamp)
        ->and($person->last_interaction_at?->timestamp)->toBe($sentAt->timestamp);
});

it('rejects sending through a connected account owned by another user', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();

    $foreignAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $otherUser->currentWorkspace->id,
        'user_id' => $otherUser->id,
        'email_address' => 'victim@example.com',
    ]));

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $foreignAccount->id,
        'subject' => 'Impersonation attempt',
        'body_html' => '<p>nope</p>',
        'to' => [['email' => 'x@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]))->toThrow(ModelNotFoundException::class);

    $this->assertDatabaseMissing('emails', ['subject' => 'Impersonation attempt']);
});

it('throws when the user has hit the max queued limit', function (): void {
    config(['email-integration.outbox.max_queued_per_user' => 1]);

    Email::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'subject' => 'Already queued',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::QUEUED,
    ]);

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Over limit',
        'body_html' => '<p>test</p>',
        'to' => [['email' => 'x@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]))->toThrow(RuntimeException::class, 'queued');
});

it('persists uploaded attachments and flags the email', function (): void {
    Storage::fake('local');

    $path = UploadedFile::fake()
        ->createWithContent('quarterly-report.pdf', '%PDF-1.4 fake pdf bytes')
        ->store('email-attachments', 'local');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Here is the report',
        'body_html' => '<p>See attached.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
        'attachments' => [$path],
        'attachment_file_names' => [$path => 'quarterly-report.pdf'],
    ]);

    $attachment = $email->attachments()->first();

    expect($email->has_attachments)->toBeTrue()
        ->and($email->attachments()->count())->toBe(1)
        ->and($attachment->filename)->toBe('quarterly-report.pdf')
        ->and($attachment->storage_path)->toBe($path)
        ->and($attachment->size)->toBeGreaterThan(0)
        ->and($attachment->mime_type)->not->toBeEmpty();
});

it('reads attachment bytes into the provider payload when sending', function (): void {
    Storage::fake('local');

    $path = UploadedFile::fake()
        ->createWithContent('notes.txt', 'attachment body')
        ->store('email-attachments', 'local');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'With file',
        'body_html' => '<p>hi</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
        'attachments' => [$path],
        'attachment_file_names' => [$path => 'notes.txt'],
    ]);

    $captured = null;
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->once()->andReturnUsing(function (array $payload) use (&$captured): array {
        $captured = $payload;

        return [
            'provider_message_id' => 'pm',
            'thread_id' => 'th',
            'rfc_message_id' => $payload['rfc_message_id'] ?? '<x@example.com>',
        ];
    });
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    app(EmailSendingService::class)->send($email->refresh());

    expect($captured['attachments'])->toHaveCount(1)
        ->and($captured['attachments'][0]['filename'])->toBe('notes.txt')
        ->and($captured['attachments'][0]['mime_type'])->not->toBeEmpty()
        ->and($captured['attachments'][0]['content'])->toBe('attachment body');
});

it('persists inline cid attachments and includes them in the provider payload', function (): void {
    Storage::fake('local');

    $path = UploadedFile::fake()
        ->createWithContent('logo.png', 'png-bytes')
        ->store('email-attachments', 'local');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Fwd with logo',
        'body_html' => '<p><img src="cid:logo@example.test"></p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::FORWARD,
        'batch_id' => null,
        'attachments' => [$path],
        'attachment_file_names' => [$path => 'logo.png'],
        'attachment_attributes' => [$path => [
            'is_inline' => true,
            'content_id' => 'logo@example.test',
        ]],
    ]);

    $attachment = $email->attachments()->first();

    expect($email->has_attachments)->toBeFalse()
        ->and($attachment->is_inline)->toBeTrue()
        ->and($attachment->content_id)->toBe('logo@example.test');

    $captured = null;
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('sendMessage')->once()->andReturnUsing(function (array $payload) use (&$captured): array {
        $captured = $payload;

        return [
            'provider_message_id' => 'pm',
            'thread_id' => 'th',
            'rfc_message_id' => $payload['rfc_message_id'] ?? '<x@example.com>',
        ];
    });
    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    app(EmailSendingService::class)->send($email->refresh());

    expect($captured['attachments'])->toHaveCount(1)
        ->and($captured['attachments'][0]['is_inline'])->toBeTrue()
        ->and($captured['attachments'][0]['content_id'])->toBe('logo@example.test')
        ->and($captured['attachments'][0]['content'])->toBe('png-bytes');
});

it('embeds rich editor inline images from data-id paths when queuing send', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $editorPath = EmailAttachment::composeImagesDirectory((string) $this->user->current_workspace_id).'/editor-image.png';
    Storage::disk('local')->put($editorPath, 'png-bytes');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Inline image',
        'body_html' => '<p>See below</p><img data-id="'.$editorPath.'" src="">',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    $attachment = $email->attachments()->first();

    expect($email->attachments)->toHaveCount(1)
        ->and($attachment->is_inline)->toBeTrue()
        ->and($attachment->content_id)->not->toBeEmpty()
        ->and($email->body?->body_html)->toContain('cid:'.$attachment->content_id)
        ->and($email->body?->body_html)->not->toContain('data-id');

    $sanitized = EmailHtmlSanitizer::sanitize($email->body?->body_html, $email->inlineAttachments());

    expect($sanitized)
        ->toContain(route('email-attachments.inline', ['attachment' => $attachment->getKey()]))
        ->not->toContain('cid:'.$attachment->content_id);
});

it('does not attach a storage file referenced by a composer image url', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    Storage::disk('public')->put('private.csv', 'secret,tenant,data');
    Storage::disk('local')->put('private.csv', 'secret,tenant,data');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Inline image',
        'body_html' => '<p>See below</p><img src="/storage/private.csv">',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->attachments)->toHaveCount(0)
        ->and($email->body?->body_html)->toContain('/storage/private.csv')
        ->and($email->body?->body_html)->not->toContain('cid:');
});

it('does not attach another tenant image named in composer html', function (): void {
    Storage::fake('local');

    $otherUser = User::factory()->withWorkspace()->create();
    $foreignPath = EmailAttachment::composeImagesDirectory((string) $otherUser->current_workspace_id).'/secret.png';
    Storage::disk('local')->put($foreignPath, 'png-bytes-from-other-tenant');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Inline image',
        'body_html' => '<p>See below</p><img data-id="'.$foreignPath.'" src="">',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->attachments)->toHaveCount(0)
        ->and($email->body?->body_html)->toContain($foreignPath)
        ->and(Storage::disk('local')->get($foreignPath))->toBe('png-bytes-from-other-tenant');
});

it('does not attach a non-image file from the tenant compose directory', function (): void {
    Storage::fake('local');

    $path = EmailAttachment::composeImagesDirectory((string) $this->user->current_workspace_id).'/notes.csv';
    Storage::disk('local')->put($path, 'secret,csv,contents');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Inline image',
        'body_html' => '<p>See below</p><img data-id="'.$path.'" src="">',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->attachments)->toHaveCount(0)
        ->and($email->body?->body_html)->toContain($path);
});

it('does not follow path traversal in composer image data-id', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('private.csv', 'secret,tenant,data');

    $path = EmailAttachment::composeImagesDirectory((string) $this->user->current_workspace_id).'/../../private.csv';

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Inline image',
        'body_html' => '<p>See below</p><img data-id="'.$path.'" src="">',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->attachments)->toHaveCount(0)
        ->and(Storage::disk('local')->get('private.csv'))->toBe('secret,tenant,data');
});

it('rejects a Graph attachment that exceeds the inline JSON file cap', function (): void {
    Storage::fake('local');

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->azure()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'outlook@example.com',
        'display_name' => 'Outlook Sender',
    ]));

    $path = UploadedFile::fake()
        ->createWithContent('huge.bin', str_repeat('a', (3 * 1024 * 1024) + 1))
        ->store('email-attachments', 'local');

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $account->id,
        'subject' => 'Too large for Graph',
        'body_html' => '<p>See attached.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
        'attachments' => [$path],
        'attachment_file_names' => [$path => 'huge.bin'],
    ]))->toThrow(ValidationException::class);

    expect(Email::query()->count())->toBe(0);
});

it('rejects Graph attachments whose combined encoded size exceeds the JSON request cap', function (): void {
    Storage::fake('local');

    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->azure()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'outlook@example.com',
        'display_name' => 'Outlook Sender',
    ]));

    $first = UploadedFile::fake()
        ->createWithContent('one.bin', str_repeat('a', 2_000_000))
        ->store('email-attachments', 'local');
    $second = UploadedFile::fake()
        ->createWithContent('two.bin', str_repeat('b', 2_000_000))
        ->store('email-attachments', 'local');

    expect(fn () => app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $account->id,
        'subject' => 'Too large together',
        'body_html' => '<p>See attached.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
        'attachments' => [$first, $second],
        'attachment_file_names' => [
            $first => 'one.bin',
            $second => 'two.bin',
        ],
    ]))->toThrow(ValidationException::class);

    expect(Email::query()->count())->toBe(0);
});

it('still queues a Gmail attachment that would exceed Graph inline limits', function (): void {
    Storage::fake('local');

    $path = UploadedFile::fake()
        ->createWithContent('report.bin', str_repeat('a', (3 * 1024 * 1024) + 1))
        ->store('email-attachments', 'local');

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Gmail sized file',
        'body_html' => '<p>See attached.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
        'attachments' => [$path],
        'attachment_file_names' => [$path => 'report.bin'],
    ]);

    expect($email->status)->toBe(EmailStatus::QUEUED)
        ->and($email->has_attachments)->toBeTrue()
        ->and($this->account->provider)->toBe(EmailProvider::GMAIL);
});

it('queues from the mailbox of the user it is given, not the signed-in one', function (): void {
    $someoneElse = User::factory()->withWorkspace()->create();
    $this->actingAs($someoneElse);

    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Hello',
        'body_html' => '<p>Test</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'cc' => [],
        'bcc' => [],
        'in_reply_to_email_id' => null,
        'creation_source' => EmailCreationSource::COMPOSE,
        'batch_id' => null,
    ]);

    expect($email->user_id)->toBe($this->user->id)
        ->and($email->connected_account_id)->toBe($this->account->id);
});

it('gives a queued reply the conversation key of the email it answers', function (): void {
    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammateMailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $original = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateMailbox->id,
        'thread_id' => null,
        'conversation_key' => str_repeat('a', 64),
    ]);
    EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
        'email_id' => $original->getKey(),
        'shared_with' => $this->user->getKey(),
        'shared_by' => $teammate->getKey(),
    ]);

    $reply = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Pricing',
        'body_html' => '<p>Thanks</p>',
        'to' => [['email' => 'ana@acme.example', 'name' => null]],
        'in_reply_to_email_id' => $original->id,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect($reply->thread_id)->toBeNull()
        ->and($reply->conversation_key)->toBe(str_repeat('a', 64));
});

it('keeps a reply from another mailbox in the conversation of a parent with no Message-ID', function (): void {
    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'admin']);
    $teammateMailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $original = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateMailbox->id,
        'rfc_message_id' => null,
        'thread_id' => 'teammate-thread',
        'conversation_key' => str_repeat('c', 64),
    ]);
    EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
        'email_id' => $original->getKey(),
        'shared_with' => $this->user->getKey(),
        'shared_by' => $teammate->getKey(),
    ]);

    $reply = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Re: Pricing',
        'body_html' => '<p>Thanks</p>',
        'to' => [['email' => 'ana@acme.example', 'name' => null]],
        'in_reply_to_email_id' => $original->id,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect($reply->in_reply_to)->toBeNull()
        ->and($reply->conversation_key)->toBe(str_repeat('c', 64));
});

it('starts a new conversation for a new queued email', function (): void {
    $email = app(SendEmailAction::class)->execute($this->user, [
        'connected_account_id' => $this->account->id,
        'subject' => 'Intro',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'ana@acme.example', 'name' => null]],
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect($email->conversation_key)->toBe(ConversationKeyResolver::keyFor($this->workspace->id, $email->rfc_message_id));
});

it('refuses unresolved variables before queuing mail from any caller', function (string $field): void {
    $data = [
        'connected_account_id' => $this->account->id,
        'subject' => 'Renewal',
        'body_html' => '<p>Tuesday works.</p>',
        'to' => [['email' => 'ana@example.test', 'name' => 'Ana']],
        'creation_source' => EmailCreationSource::CHAT,
    ];
    $data[$field] = '{{ person.unknown | fallback }}';

    expect(fn (): Email => resolve(SendEmailAction::class)->execute($this->user, $data))
        ->toThrow(ValidationException::class);
    expect(Email::query()->count())->toBe(0);
})->with(['subject', 'body_html']);
