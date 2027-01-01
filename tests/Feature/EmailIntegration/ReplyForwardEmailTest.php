<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Relaticle\EmailIntegration\Actions\SaveComposerDraft;
use Relaticle\EmailIntegration\Actions\SaveEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SendComposedEmail;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerReplyController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Services\ComposerOpener;
use Relaticle\EmailIntegration\Services\ComposerSource;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;

mutates(
    ComposerController::class,
    ComposerReplyController::class,
    ComposerDraftController::class,
    ComposerSendController::class,
    ComposerOpener::class,
    ComposerSource::class,
    SendComposedEmail::class,
    SaveComposerDraft::class,
    Email::class,
    ConnectedAccount::class,
    SendEmailAction::class,
    SaveEmailDraftAction::class,
    ForwardAttachmentCopyService::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'me@example.com',
        'display_name' => 'Me',
    ]));

    $this->person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
    ]);

    $this->inboundEmail = Email::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'subject' => 'Original Subject',
        'sent_at' => now()->subHours(2),
        'direction' => EmailDirection::INBOUND,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'creation_source' => EmailCreationSource::SYNC,
        'rfc_message_id' => '<original@example.com>',
        'thread_id' => 'thread-abc',
    ]);

    EmailBody::create([
        'email_id' => $this->inboundEmail->id,
        'body_html' => '<p>Original body</p>',
        'body_text' => 'Original body',
    ]);

    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'sender@contact.com',
        'name' => 'Original Sender',
        'role' => EmailParticipantRole::FROM,
    ]);

    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'cc-person@contact.com',
        'name' => 'CC Person',
        'role' => EmailParticipantRole::CC,
    ]);
});

function composerRequest(string $path, array $draft, array $files = []): TestResponse
{
    return test()->post('/app/'.test()->workspace->slug."/frame/composer{$path}", ['draft' => json_encode($draft), 'fileCount' => count($files), ...$files === [] ? [] : ['files' => $files]], ['Accept' => 'application/json']);
}

function openedReply(Email $email, string $mode): array
{
    return test()->postJson('/app/'.test()->workspace->slug."/frame/composer/replies/{$email->getKey()}", ['mode' => $mode])->assertOk()->json('draft');
}

function sendComposed(array $draft, array $files = []): TestResponse
{
    return composerRequest('/emails', $draft, $files);
}

function saveComposed(array $draft): void
{
    composerRequest('/drafts', $draft)->assertOk();
}

function reopenedDraft(Email|string $draft): array
{
    return composerRequest('', ['draftId' => (string) ($draft instanceof Email ? $draft->getKey() : $draft)])->assertOk()->json('draft');
}

function sentOutbound(EmailCreationSource $source): Email
{
    return Email::query()->where('direction', EmailDirection::OUTBOUND)->where('status', '!=', EmailStatus::DRAFT)->where('creation_source', $source)->sole();
}

it('rejects a malformed cc recipient on a reply', function (): void {
    sendComposed([...openedReply($this->inboundEmail, 'reply'), 'cc' => ['john'], 'bodyHtml' => '<p>Reply body</p>'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cc.0');

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->exists())->toBeFalse();
});

it('reply_all recipients keep the original sender and drop the user\'s own address', function (): void {
    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'me@example.com',
        'name' => 'Me',
        'role' => EmailParticipantRole::TO,
    ]);

    $recipients = $this->inboundEmail->fresh('participants')->replyAllRecipients('me@example.com');

    expect($recipients)
        ->toContain('sender@contact.com')
        ->toContain('cc-person@contact.com')
        ->not->toContain('me@example.com');

    expect(openedReply($this->inboundEmail, 'reply_all')['to'])->toEqualCanonicalizing(['sender@contact.com', 'cc-person@contact.com']);
});

it('prefills the original subject only when the viewer may see it, and never quotes a body the viewer may not read', function (EmailPrivacyTier $tier, string $expectedSubject): void {
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => 'member']);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $viewer->id,
        'status' => 'active',
    ]));

    $this->inboundEmail->update(['privacy_tier' => $tier]);

    $this->actingAs($viewer);

    $draft = openedReply($this->inboundEmail, 'reply');
    expect($draft['subject'])->toBe($expectedSubject);

    sendComposed([...$draft, 'bodyHtml' => '<p>Thanks</p>'])->assertOk()->assertJsonPath('isSent', true);

    $reply = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('user_id', $viewer->id)
        ->sole();

    expect($reply->body->body_html)
        ->toContain('Thanks')
        ->not->toContain('Original body');
})->with([
    'metadata only' => [EmailPrivacyTier::METADATA_ONLY, 'Re: '],
    'subject line' => [EmailPrivacyTier::SUBJECT, 'Re: Original Subject'],
]);

it('prefills a reply from the selected email and queues it threaded', function (): void {
    $draft = openedReply($this->inboundEmail, 'reply');

    expect($draft)
        ->replyMode->toBe('reply')
        ->to->toBe(['sender@contact.com'])
        ->subject->toBe('Re: Original Subject')
        ->sourceEmailId->toBe((string) $this->inboundEmail->id);

    sendComposed([...$draft, 'bodyHtml' => '<p>Reply via composer</p>'])->assertOk()->assertJsonPath('isSent', true);

    $reply = sentOutbound(EmailCreationSource::REPLY);

    expect($reply->status)->toBe(EmailStatus::QUEUED)
        ->and($reply->in_reply_to)->toBe($this->inboundEmail->rfc_message_id);
});

it('never threads or quotes an email of another workspace that a client names as the source', function (): void {
    $foreign = Email::factory()->inbound()->create([
        'privacy_tier' => EmailPrivacyTier::FULL,
        'rfc_message_id' => '<foreign@example.com>',
        'thread_id' => 'thread-foreign',
    ]);
    EmailBody::create(['email_id' => $foreign->id, 'body_html' => '<p>Foreign body</p>', 'body_text' => 'Foreign body']);

    $this->postJson("/app/{$this->workspace->slug}/frame/composer/replies/{$foreign->getKey()}", ['mode' => 'reply'])->assertOk()->assertJsonPath('draft', null);

    sendComposed([...openedReply($this->inboundEmail, 'reply'), 'sourceEmailId' => (string) $foreign->id, 'bodyHtml' => '<p>Reply via composer</p>'])->assertOk();

    $reply = Email::query()->where('user_id', $this->user->id)->where('direction', EmailDirection::OUTBOUND)->sole();

    expect($reply->in_reply_to)->toBeNull()
        ->and($reply->thread_id)->toBeNull()
        ->and($reply->body->body_html)->not->toContain('Foreign body');
});

it('addresses a reply and a reply-all to the Reply-To address instead of the sender', function (): void {
    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'visitor@lead.com',
        'name' => 'Visitor',
        'role' => EmailParticipantRole::REPLY_TO,
    ]);

    expect(openedReply($this->inboundEmail, 'reply')['to'])->toBe(['visitor@lead.com'])
        ->and(openedReply($this->inboundEmail, 'reply_all')['to'])->toEqualCanonicalizing(['visitor@lead.com', 'cc-person@contact.com']);
});

it('addresses a reply to an email the mailbox sent to that email\'s recipients', function (): void {
    $sent = Email::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'subject' => 'Proposal',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'creation_source' => EmailCreationSource::SYNC,
        'rfc_message_id' => '<sent@example.com>',
        'thread_id' => 'thread-sent',
    ]);

    foreach ([
        ['me@example.com', EmailParticipantRole::FROM],
        ['client@contact.com', EmailParticipantRole::TO],
        ['manager@contact.com', EmailParticipantRole::CC],
    ] as [$address, $role]) {
        EmailParticipant::create(['email_id' => $sent->id, 'email_address' => $address, 'role' => $role]);
    }

    expect(openedReply($sent, 'reply')['to'])->toBe(['client@contact.com'])
        ->and(openedReply($sent, 'reply_all')['to'])->toEqualCanonicalizing(['client@contact.com', 'manager@contact.com']);
});

it('forwards with the original body and without threading, and queues a reply to all', function (): void {
    $draft = openedReply($this->inboundEmail, 'forward');
    expect($draft)->subject->toBe('Fwd: Original Subject')->to->toBe([]);

    sendComposed([...$draft, 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>See below</p>'])->assertOk();

    $forward = sentOutbound(EmailCreationSource::FORWARD);

    expect($forward->body->body_html)->toContain('<p>Original body</p>')
        ->and($forward->in_reply_to)->toBeNull();

    sendComposed([...openedReply($this->inboundEmail, 'reply_all'), 'bodyHtml' => '<p>Reply all body</p>'])->assertOk();

    expect(sentOutbound(EmailCreationSource::REPLY_ALL)->status)->toBe(EmailStatus::QUEUED);
});

it('a reply saved as a draft still threads when it is sent later', function (): void {
    saveComposed([...openedReply($this->inboundEmail, 'reply'), 'bodyHtml' => '<p>Started, not finished</p>']);

    $draft = reopenedDraft(Email::query()->where('status', EmailStatus::DRAFT)->sole());
    expect($draft)->replyMode->toBe('reply')->sourceEmailId->toBe((string) $this->inboundEmail->id);

    sendComposed($draft)->assertOk()->assertJsonPath('isSent', true);

    $reply = sentOutbound(EmailCreationSource::REPLY);

    expect($reply->in_reply_to)->toBe($this->inboundEmail->rfc_message_id)
        ->and($reply->thread_id)->toBe($this->inboundEmail->thread_id);
});

it('resumes a reply draft on the sender own copy when a teammate holds a restricted copy of the message', function (): void {
    saveComposed([...openedReply($this->inboundEmail, 'reply'), 'bodyHtml' => '<p>Started, not finished</p>']);
    $draftId = Email::query()->where('status', EmailStatus::DRAFT)->sole()->getKey();

    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($teammate, ['role' => 'member']);

    $teammateAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));

    Email::factory()->inbound()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->id,
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'rfc_message_id' => $this->inboundEmail->rfc_message_id,
        'is_internal' => false,
    ]);

    $this->inboundEmail->touch();

    $draft = reopenedDraft($draftId);
    expect($draft['sourceEmailId'])->toBe((string) $this->inboundEmail->id);

    sendComposed($draft)->assertOk();

    expect(sentOutbound(EmailCreationSource::REPLY)->body->body_html)->toContain('Original body');
});

it('includes the original plain-text body when quoting a reply or forward', function (string $mode, string $marker): void {
    $this->inboundEmail->body->update([
        'body_html' => null,
        'body_text' => "Please review the invoice by Friday.\nThanks, Acme Billing",
    ]);

    $draft = [...openedReply($this->inboundEmail, $mode), 'bodyHtml' => '<p>FYI</p>'];

    if ($mode === 'forward') {
        $draft['to'] = ['forward-to@example.com'];
    }

    sendComposed($draft)->assertOk();

    $outbound = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->firstOrFail();

    expect($outbound->body->body_html)
        ->toContain('FYI')
        ->toContain('Please review the invoice by Friday.')
        ->toContain('Thanks, Acme Billing')
        ->toContain($marker);
})->with([
    'reply' => ['reply', 'blockquote'],
    'forward' => ['forward', '---------- Forwarded message ----------'],
]);

it('escapes html in a plain-text original when quoting a forward', function (): void {
    $this->inboundEmail->body->update([
        'body_html' => null,
        'body_text' => '<script>alert(1)</script>Please pay',
    ]);

    sendComposed([...openedReply($this->inboundEmail, 'forward'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>FYI</p>'])->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->body->body_html)
        ->toContain('Please pay')
        ->toContain('alert(1)')
        ->not->toContain('<script>alert(1)</script>');
});

it('restores the plain-text original when a saved forward is reopened', function (): void {
    $this->inboundEmail->body->update([
        'body_html' => null,
        'body_text' => 'Please review the invoice by Friday.',
    ]);

    saveComposed([...openedReply($this->inboundEmail, 'forward'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>FYI</p>']);

    sendComposed(reopenedDraft(Email::query()->where('status', EmailStatus::DRAFT)->sole()))->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->body->body_html)->toContain('Please review the invoice by Friday.');
});

it('a forward saved as a draft keeps its source without threading against it', function (): void {
    saveComposed([...openedReply($this->inboundEmail, 'forward'), 'bodyHtml' => '<p>Passing this on</p>']);

    $draft = reopenedDraft(Email::query()->where('status', EmailStatus::DRAFT)->sole());
    expect($draft)->replyMode->toBe('forward')->sourceEmailId->toBe((string) $this->inboundEmail->id);

    sendComposed([...$draft, 'to' => ['forward-to@example.com']])->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->in_reply_to)->toBeNull();
});

it('lists and sends the original attachments when forwarding', function (): void {
    Storage::fake(EmailAttachment::disk());

    $attachment = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    $draft = openedReply($this->inboundEmail, 'forward');
    expect($draft['savedAttachments'])->toBe([[
        'id' => (string) $attachment->getKey(),
        'filename' => 'contract.pdf',
        'size' => 15,
    ]]);

    sendComposed([...$draft, 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>See attached contract</p>'])->assertOk();

    $sentAttachment = sentOutbound(EmailCreationSource::FORWARD)->attachments->sole();

    expect($sentAttachment->filename)->toBe('contract.pdf')
        ->and($sentAttachment->storage_path)->not->toBe($attachment->storage_path);

    Storage::disk(EmailAttachment::disk())->assertExists((string) $attachment->storage_path);
    Storage::disk(EmailAttachment::disk())->assertExists((string) $sentAttachment->storage_path);
    expect(Storage::disk(EmailAttachment::disk())->get((string) $sentAttachment->storage_path))->toBe('signed-contract');
});

it('forwards a received attachment whatever its type', function (): void {
    Storage::fake(EmailAttachment::disk());

    $attachment = inboundStoredAttachment($this->inboundEmail, 'original.eml', "From: a@example.com\nSubject: Hi\n\nBody\n");

    sendComposed([...openedReply($this->inboundEmail, 'forward'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>See attached</p>'])->assertOk();

    $forward = sentOutbound(EmailCreationSource::FORWARD);

    expect($forward->attachments->sole()->filename)->toBe('original.eml')
        ->and($forward->attachments->sole()->storage_path)->not->toBe($attachment->storage_path);
});

it('does not attach the original files when replying', function (): void {
    Storage::fake(EmailAttachment::disk());

    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    $draft = openedReply($this->inboundEmail, 'reply');
    expect($draft['savedAttachments'])->toBe([]);

    sendComposed([...$draft, 'bodyHtml' => '<p>Thanks</p>'])->assertOk();

    expect(sentOutbound(EmailCreationSource::REPLY)->attachments)->toHaveCount(0);
});

it('sends no original file the member names on a reply', function (): void {
    Storage::fake(EmailAttachment::disk());

    $file = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    sendComposed([...openedReply($this->inboundEmail, 'reply'), 'savedAttachments' => [['id' => (string) $file->getKey(), 'filename' => 'contract.pdf', 'size' => 15]], 'bodyHtml' => '<p>Thanks</p>'])->assertOk();

    expect(sentOutbound(EmailCreationSource::REPLY)->attachments)->toHaveCount(0);
});

it('omits a forwarded attachment the user removes before sending', function (): void {
    Storage::fake(EmailAttachment::disk());

    $keep = inboundStoredAttachment($this->inboundEmail, 'keep.pdf', 'keep-bytes');
    $drop = inboundStoredAttachment($this->inboundEmail, 'drop.pdf', 'drop-bytes');

    $draft = openedReply($this->inboundEmail, 'forward');
    expect(array_column($draft['savedAttachments'], 'filename'))->toEqualCanonicalizing(['keep.pdf', 'drop.pdf']);

    $kept = array_values(array_filter($draft['savedAttachments'], fn (array $file): bool => $file['id'] !== (string) $drop->getKey()));
    sendComposed([...$draft, 'savedAttachments' => $kept, 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>Only keep.pdf</p>'])->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->attachments->pluck('filename')->all())->toBe(['keep.pdf']);

    Storage::disk(EmailAttachment::disk())->assertExists((string) $drop->storage_path);
    expect($this->inboundEmail->refresh()->attachments)->toHaveCount(2)
        ->and($keep->refresh()->storage_path)->not->toBeNull();
});

it('saves forwarded attachments onto a draft and sends those copies', function (): void {
    Storage::fake(EmailAttachment::disk());

    $attachment = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    saveComposed([...openedReply($this->inboundEmail, 'forward'), 'bodyHtml' => '<p>Passing this on</p>']);

    $saved = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $draftAttachment = $saved->attachments->sole();

    expect($draftAttachment->filename)->toBe('contract.pdf')
        ->and($draftAttachment->storage_path)->not->toBe($attachment->storage_path);

    $draft = reopenedDraft($saved);
    expect(array_column($draft['savedAttachments'], 'filename'))->toBe(['contract.pdf']);

    sendComposed([...$draft, 'to' => ['forward-to@example.com']])->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->attachments->sole()->filename)->toBe('contract.pdf');

    Storage::disk(EmailAttachment::disk())->assertExists((string) $attachment->storage_path);
    Storage::disk(EmailAttachment::disk())->assertMissing((string) $draftAttachment->storage_path);
});

it('neither lists nor sends the original attachments when the viewer cannot read the body', function (): void {
    Storage::fake(EmailAttachment::disk());

    $file = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => 'member']);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $viewer->id,
        'status' => 'active',
    ]));

    $this->inboundEmail->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

    $this->actingAs($viewer);

    $draft = openedReply($this->inboundEmail, 'forward');
    expect($draft['savedAttachments'])->toBe([]);

    sendComposed([...$draft, 'savedAttachments' => [['id' => (string) $file->getKey(), 'filename' => 'contract.pdf', 'size' => 15]], 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>FYI</p>'])->assertOk();

    $forward = Email::query()->where('user_id', $viewer->id)->where('direction', EmailDirection::OUTBOUND)->sole();

    expect($forward->attachments)->toHaveCount(0)
        ->and($forward->body->body_html)->not->toContain('Original body');
});

it('does not list inline images as forwarded attachments', function (): void {
    Storage::fake(EmailAttachment::disk());

    inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');
    $file = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    expect(openedReply($this->inboundEmail, 'forward')['savedAttachments'])->toBe([[
        'id' => (string) $file->getKey(),
        'filename' => 'contract.pdf',
        'size' => 15,
    ]]);
});

it('sends quoted inline images with the forwarded message', function (): void {
    Storage::fake(EmailAttachment::disk());

    $this->inboundEmail->body->update([
        'body_html' => '<p>See logo</p><img src="cid:logo@example.test">',
    ]);

    $inline = inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');
    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    sendComposed([...openedReply($this->inboundEmail, 'forward'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>Passing this on</p>'])->assertOk();

    $forward = sentOutbound(EmailCreationSource::FORWARD);
    $sentInline = $forward->attachments->firstWhere('is_inline', true);
    $sentFile = $forward->attachments->firstWhere('is_inline', false);

    expect($forward->body->body_html)->toContain('cid:logo@example.test')
        ->and($forward->has_attachments)->toBeTrue()
        ->and($sentInline)->not->toBeNull()
        ->and($sentInline->filename)->toBe('logo.png')
        ->and($sentInline->content_id)->toBe('logo@example.test')
        ->and($sentInline->storage_path)->not->toBe($inline->storage_path)
        ->and($sentFile?->filename)->toBe('contract.pdf');

    expect(Storage::disk(EmailAttachment::disk())->get((string) $sentInline->storage_path))->toBe('png-bytes');
});

it('saves quoted inline images onto a forward draft and sends those copies', function (): void {
    Storage::fake(EmailAttachment::disk());

    $this->inboundEmail->body->update([
        'body_html' => '<p>See logo</p><img src="cid:logo@example.test">',
    ]);

    $inline = inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');

    saveComposed([...openedReply($this->inboundEmail, 'forward'), 'bodyHtml' => '<p>Passing this on</p>']);

    $saved = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $draftInline = $saved->attachments->sole();

    expect($draftInline->is_inline)->toBeTrue()
        ->and($draftInline->content_id)->toBe('logo@example.test')
        ->and($draftInline->storage_path)->not->toBe($inline->storage_path)
        ->and($saved->has_attachments)->toBeFalse();

    $draft = reopenedDraft($saved);
    expect($draft['savedAttachments'])->toBe([]);

    sendComposed([...$draft, 'to' => ['forward-to@example.com']])->assertOk();

    $forward = sentOutbound(EmailCreationSource::FORWARD);
    $sentInline = $forward->attachments->sole();

    expect($sentInline->is_inline)->toBeTrue()
        ->and($sentInline->content_id)->toBe('logo@example.test')
        ->and($forward->body->body_html)->toContain('cid:logo@example.test');

    Storage::disk(EmailAttachment::disk())->assertExists((string) $inline->storage_path);
    Storage::disk(EmailAttachment::disk())->assertMissing((string) $draftInline->storage_path);
});

it('includes a newly uploaded file alongside the original attachments on a forward', function (): void {
    Storage::fake(EmailAttachment::disk());

    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    sendComposed([...openedReply($this->inboundEmail, 'forward'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>Contract plus note</p>'], [fakePdf('cover-note.pdf', 12)])->assertOk();

    expect(sentOutbound(EmailCreationSource::FORWARD)->attachments->pluck('filename')->all())->toEqualCanonicalizing(['contract.pdf', 'cover-note.pdf']);
});

it('sends no reply from a mailbox that cannot send or is not active, and offers to grant sending', function (array $values): void {
    $this->account->update($values);

    $draft = openedReply($this->inboundEmail, 'reply');

    sendComposed([...$draft, 'bodyHtml' => '<p>Reply body</p>'])->assertForbidden();

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->exists())->toBeFalse();
})->with([
    'cannot send' => [['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'error' => [['status' => EmailAccountStatus::ERROR]],
    'reauth required' => [['status' => EmailAccountStatus::REAUTH_REQUIRED]],
]);

function inboundStoredAttachment(Email $email, string $filename, string $contents, bool $inline = false, ?string $contentId = null): EmailAttachment
{
    $path = 'email-attachments/'.$filename;

    Storage::disk(EmailAttachment::disk())->put($path, $contents);

    return EmailAttachment::factory()->create([
        'email_id' => $email->getKey(),
        'filename' => $filename,
        'storage_path' => $path,
        'size' => strlen($contents),
        'is_inline' => $inline,
        'content_id' => $inline ? ($contentId ?? 'cid-'.$filename) : null,
        'mime_type' => $inline ? 'image/png' : 'application/pdf',
    ]);
}
