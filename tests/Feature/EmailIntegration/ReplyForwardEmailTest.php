<?php

declare(strict_types=1);

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\EmailsRelationManager;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Relaticle\EmailIntegration\Actions\SaveEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SendEmailAction;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\QueuedSendNotifier;

mutates(EmailsRelationManager::class, EmailComposer::class, Email::class, ConnectedAccount::class, QueuedSendNotifier::class, SendEmailAction::class, SaveEmailDraftAction::class, ForwardAttachmentCopyService::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);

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

it('rejects a malformed cc recipient on an inline reply', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->set('cc', ['john'])
        ->set('bodyHtml', '<p>Reply body</p>')
        ->call('send')
        ->assertHasErrors(['cc.0'])
        ->assertSet('isOpen', true);

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->exists())->toBeFalse();
});

it('renders an email body in a sandboxed iframe with sanitized content', function (): void {
    $this->inboundEmail->body->update([
        'body_html' => '<style>body{background:#fff}</style><p>Body</p><script>alert(1)</script>',
    ]);

    $this->person->emails()->attach($this->inboundEmail->getKey());

    $page = livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->call('selectEmail', $this->inboundEmail->id)
        // The script tag is stripped by the sanitizer before it ever reaches the frame.
        ->assertDontSee('alert(1)', escape: false);

    // `allow-same-origin` is present so the page can measure the frame and size it to
    // its content. `allow-scripts` must NOT be — together they let a script inside the
    // frame strip its own sandbox, which is the whole reason the frame exists.
    $html = $page->html();
    $sandbox = str($html)->after('<iframe')->after('sandbox="')->before('"')->toString();

    expect($sandbox)
        ->toContain('allow-same-origin')
        ->not->toContain('allow-scripts');
});

it('reply_all recipients keep the original sender and drop the user\'s own address', function (): void {
    // The user's own address appears as a To recipient on the original — it must be
    // filtered out of a reply-all, while the original sender (FROM) must be kept.
    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'me@example.com',
        'name' => 'Me',
        'role' => EmailParticipantRole::TO,
    ]);

    $recipients = $this->inboundEmail->fresh('participants')->replyAllRecipients('me@example.com');

    expect($recipients)
        ->toContain('sender@contact.com')      // original sender is NOT dropped
        ->toContain('cc-person@contact.com')   // cc recipients included
        ->not->toContain('me@example.com');    // self excluded
});

it('inline composer prefills the original subject only when the viewer may see it', function (EmailPrivacyTier $tier, string $expectedSubject): void {
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => 'member']);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $viewer->id,
        'status' => 'active',
    ]));

    $this->inboundEmail->update(['privacy_tier' => $tier]);
    $this->person->emails()->attach($this->inboundEmail->id);

    $this->actingAs($viewer);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', true)
        ->assertSet('subject', $expectedSubject)
        ->set('bodyHtml', '<p>Thanks</p>')
        ->call('send')
        ->assertHasNoErrors();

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

it('inline composer prefills a reply from the selected email and queues it', function (): void {
    // The reply icons carry the target email, and the docked composer answers
    // `composer:reply` only — the floating window keeps Compose to itself.
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', true)
        ->assertSet('replyMode', 'reply')
        ->assertSet('to', ['sender@contact.com'])
        ->assertSet('subject', 'Re: Original Subject')
        ->assertSet('inReplyToEmailId', $this->inboundEmail->id)
        ->set('bodyHtml', '<p>Reply via composer</p>')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('isOpen', false);

    $reply = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::REPLY)
        ->firstOrFail();

    expect($reply->status)->toBe(EmailStatus::QUEUED)
        ->and($reply->in_reply_to)->toBe($this->inboundEmail->rfc_message_id);
});

it('refuses a client that sets the reply target directly', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->set('inReplyToEmailId', $this->inboundEmail->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('addresses a reply and a reply-all to the Reply-To address instead of the sender', function (): void {
    EmailParticipant::create([
        'email_id' => $this->inboundEmail->id,
        'email_address' => 'visitor@lead.com',
        'name' => 'Visitor',
        'role' => EmailParticipantRole::REPLY_TO,
    ]);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('to', ['visitor@lead.com']);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply_all')
        ->assertSet('to', ['visitor@lead.com'])
        ->assertSet('cc', ['cc-person@contact.com']);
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

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $sent->id, 'reply')
        ->assertSet('to', ['client@contact.com']);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $sent->id, 'reply_all')
        ->assertSet('to', ['client@contact.com'])
        ->assertSet('cc', ['manager@contact.com']);
});

it('inline composer prefills reply-all and forward from their modes', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply_all')
        ->assertSet('subject', 'Re: Original Subject')
        ->assertSet('to', ['sender@contact.com'])
        ->assertSet('cc', ['cc-person@contact.com'])
        ->assertSet('showCc', true)
        ->assertSeeHtml('data-composer-reply-only')
        ->call('replyOnly')
        ->assertSet('replyMode', 'reply')
        ->assertSet('to', ['sender@contact.com'])
        ->assertSet('cc', [])
        ->assertDontSeeHtml('data-composer-reply-only');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertSet('subject', 'Fwd: Original Subject')
        // A forward has no recipient yet, and does not thread against the original.
        ->assertSet('to', [])
        ->assertSet('inReplyToEmailId', null)
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>See below</p>')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();

    expect($forward->body->body_html)->toContain('<p>Original body</p>');
});

it('keeps a prefix the subject already carries instead of adding a second', function (string $mode, string $subject, string $expected): void {
    $this->inboundEmail->update(['subject' => $subject]);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, $mode)
        ->assertSet('subject', $expected);
})->with([
    'reply to Re' => ['reply', 'Re: Pricing', 'Re: Pricing'],
    'reply to RE' => ['reply', 'RE: Pricing', 'RE: Pricing'],
    'reply all to Aw' => ['reply_all', 'Aw: Angebot', 'Aw: Angebot'],
    'reply to SV' => ['reply', 'SV: Offert', 'SV: Offert'],
    'reply to a forward' => ['reply', 'Fwd: Pricing', 'Re: Fwd: Pricing'],
    'forward a Fwd' => ['forward', 'Fwd: Pricing', 'Fwd: Pricing'],
    'forward a FW' => ['forward', 'FW: Pricing', 'FW: Pricing'],
    'forward a WG' => ['forward', 'WG: Angebot', 'WG: Angebot'],
    'forward a reply' => ['forward', 'Re: Pricing', 'Fwd: Re: Pricing'],
    'a word that starts with re' => ['reply', 'Renewal terms', 'Re: Renewal terms'],
    'reply to a bracket-counted Re' => ['reply', 'Re[2]: Pricing', 'Re[2]: Pricing'],
    'reply to a parenthesis-counted RE' => ['reply', 'RE(3): Pricing', 'RE(3): Pricing'],
    'reply all to a counted Aw' => ['reply_all', 'Aw[2]: Angebot', 'Aw[2]: Angebot'],
    'forward a bracket-counted Fwd' => ['forward', 'Fwd[2]: Pricing', 'Fwd[2]: Pricing'],
    'forward a parenthesis-counted FW' => ['forward', 'FW(2): Pricing', 'FW(2): Pricing'],
    'reply to an unclosed count' => ['reply', 'Re[2 Pricing', 'Re: Re[2 Pricing'],
]);

it('sends a reply to a Re subject with a single prefix', function (): void {
    $this->inboundEmail->update(['subject' => 'Re: Pricing for 40 seats']);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->set('bodyHtml', '<p>Works for us</p>')
        ->call('send')
        ->assertHasNoErrors();

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->sole()->subject)
        ->toBe('Re: Pricing for 40 seats');
});

it('a reply saved as a draft still threads when it is sent later', function (): void {
    // The draft used to be stored with no link to the message it answered, so
    // reopening it resumed a plain new email and sending it threaded nowhere.
    $composer = livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->set('bodyHtml', '<p>Started, not finished</p>')
        ->call('close');

    $draftId = Email::query()->where('status', EmailStatus::DRAFT)->sole()->getKey();

    livewire(EmailComposer::class)
        ->call('open', [], $draftId)
        ->assertSet('replyMode', 'reply')
        ->assertSet('inReplyToEmailId', $this->inboundEmail->id)
        ->call('send')
        ->assertHasNoErrors();

    $reply = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::REPLY)
        ->sole();

    expect($reply->in_reply_to)->toBe($this->inboundEmail->rfc_message_id)
        ->and($reply->thread_id)->toBe($this->inboundEmail->thread_id);
});

it('resumes a reply draft on the sender own copy when a teammate holds a restricted copy of the message', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->set('bodyHtml', '<p>Started, not finished</p>')
        ->call('close');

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

    livewire(EmailComposer::class)
        ->call('open', [], $draftId)
        ->assertSet('inReplyToEmailId', $this->inboundEmail->id)
        ->call('send')
        ->assertHasNoErrors();

    $reply = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::REPLY)
        ->sole();

    expect($reply->body->body_html)->toContain('Original body');
});

it('includes the original plain-text body when quoting a reply or forward', function (string $mode, string $marker): void {
    $this->inboundEmail->body->update([
        'body_html' => null,
        'body_text' => "Please review the invoice by Friday.\nThanks, Acme Billing",
    ]);

    $composer = livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, $mode)
        ->set('bodyHtml', '<p>FYI</p>');

    if ($mode === 'forward') {
        $composer->set('to', ['forward-to@example.com']);
    }

    $composer->call('send')->assertHasNoErrors();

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

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>FYI</p>')
        ->call('send')
        ->assertHasNoErrors();

    $html = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->firstOrFail()
        ->body
        ->body_html;

    expect($html)
        ->toContain('Please pay')
        ->toContain('alert(1)')
        ->not->toContain('<script>alert(1)</script>');
});

it('restores the plain-text original when a saved forward is reopened', function (): void {
    $this->inboundEmail->body->update([
        'body_html' => null,
        'body_text' => 'Please review the invoice by Friday.',
    ]);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>FYI</p>')
        ->call('close');

    $draftId = Email::query()->where('status', EmailStatus::DRAFT)->sole()->getKey();

    $composer = livewire(EmailComposer::class)
        ->call('open', [], $draftId);

    $composer->assertSee('Please review the invoice by Friday.')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('status', '!=', EmailStatus::DRAFT)
        ->sole();

    expect($forward->body->body_html)->toContain('Please review the invoice by Friday.');
});

it('a forward saved as a draft keeps its source without threading against it', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('bodyHtml', '<p>Passing this on</p>')
        ->call('close');

    $draftId = Email::query()->where('status', EmailStatus::DRAFT)->sole()->getKey();

    livewire(EmailComposer::class)
        ->call('open', [], $draftId)
        ->assertSet('replyMode', 'forward')
        // The source is kept so the composer can show what is being forwarded...
        ->assertSet('sourceEmailId', $this->inboundEmail->id)
        // ...but a forward is a new message, so it must not thread against it.
        ->assertSet('inReplyToEmailId', null);
});

it('lists and sends the original attachments when forwarding', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $attachment = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertSet('savedAttachments', [[
            'id' => (string) $attachment->getKey(),
            'filename' => 'contract.pdf',
            'size' => 15,
        ]])
        ->assertSee('contract.pdf')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>See attached contract</p>')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();
    $sentAttachment = $forward->attachments->sole();

    expect($sentAttachment->filename)->toBe('contract.pdf')
        ->and($sentAttachment->storage_path)->not->toBe($attachment->storage_path);

    Storage::disk(EmailAttachment::DISK)->assertExists((string) $attachment->storage_path);
    Storage::disk(EmailAttachment::DISK)->assertExists((string) $sentAttachment->storage_path);
    expect(Storage::disk(EmailAttachment::DISK)->get((string) $sentAttachment->storage_path))->toBe('signed-contract');
});

it('forwards a received attachment whatever its type', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $attachment = inboundStoredAttachment($this->inboundEmail, 'original.eml', "From: a@example.com\nSubject: Hi\n\nBody\n");

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>See attached</p>')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();

    expect($forward->attachments->sole()->filename)->toBe('original.eml')
        ->and($forward->attachments->sole()->storage_path)->not->toBe($attachment->storage_path);
});

it('does not attach the original files when replying', function (): void {
    Storage::fake(EmailAttachment::DISK);

    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('savedAttachments', [])
        ->assertDontSee('contract.pdf')
        ->set('bodyHtml', '<p>Thanks</p>')
        ->call('send')
        ->assertHasNoErrors();

    $reply = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::REPLY)
        ->sole();

    expect($reply->attachments)->toHaveCount(0);
});

it('omits a forwarded attachment the user removes before sending', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $keep = inboundStoredAttachment($this->inboundEmail, 'keep.pdf', 'keep-bytes');
    $drop = inboundStoredAttachment($this->inboundEmail, 'drop.pdf', 'drop-bytes');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertSee('keep.pdf')
        ->assertSee('drop.pdf')
        ->call('removeSavedAttachment', (string) $drop->getKey())
        ->assertSee('keep.pdf')
        ->assertDontSee('drop.pdf')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>Only keep.pdf</p>')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();

    expect($forward->attachments->pluck('filename')->all())->toBe(['keep.pdf']);

    Storage::disk(EmailAttachment::DISK)->assertExists((string) $drop->storage_path);
    expect($this->inboundEmail->refresh()->attachments)->toHaveCount(2)
        ->and($keep->refresh()->storage_path)->not->toBeNull();
});

it('saves forwarded attachments onto a draft and sends those copies', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $attachment = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('bodyHtml', '<p>Passing this on</p>')
        ->call('close');

    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $draftAttachment = $draft->attachments->sole();

    expect($draftAttachment->filename)->toBe('contract.pdf')
        ->and($draftAttachment->storage_path)->not->toBe($attachment->storage_path);

    livewire(EmailComposer::class)
        ->call('open', [], (string) $draft->getKey())
        ->assertSee('contract.pdf')
        ->set('to', ['forward-to@example.com'])
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();

    expect($forward->attachments->sole()->filename)->toBe('contract.pdf');

    Storage::disk(EmailAttachment::DISK)->assertExists((string) $attachment->storage_path);
    Storage::disk(EmailAttachment::DISK)->assertMissing((string) $draftAttachment->storage_path);
});

it('does not list original attachments when the viewer cannot read the body', function (): void {
    Storage::fake(EmailAttachment::DISK);

    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($viewer, ['role' => 'member']);

    ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $viewer->id,
        'status' => 'active',
    ]));

    $this->inboundEmail->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

    $this->actingAs($viewer);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertSet('savedAttachments', [])
        ->assertDontSee('contract.pdf');
});

it('does not list inline images as forwarded attachments', function (): void {
    Storage::fake(EmailAttachment::DISK);

    inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');
    $file = inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertSet('savedAttachments', [[
            'id' => (string) $file->getKey(),
            'filename' => 'contract.pdf',
            'size' => 15,
        ]])
        ->assertSee('contract.pdf')
        ->assertDontSee('logo.png');
});

it('sends quoted inline images with the forwarded message', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $this->inboundEmail->body->update([
        'body_html' => '<p>See logo</p><img src="cid:logo@example.test">',
    ]);

    $inline = inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');
    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->assertDontSee('logo.png')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>Passing this on</p>')
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();
    $sentInline = $forward->attachments->firstWhere('is_inline', true);
    $sentFile = $forward->attachments->firstWhere('is_inline', false);

    expect($forward->body->body_html)->toContain('cid:logo@example.test')
        ->and($forward->has_attachments)->toBeTrue()
        ->and($sentInline)->not->toBeNull()
        ->and($sentInline->filename)->toBe('logo.png')
        ->and($sentInline->content_id)->toBe('logo@example.test')
        ->and($sentInline->storage_path)->not->toBe($inline->storage_path)
        ->and($sentFile?->filename)->toBe('contract.pdf');

    expect(Storage::disk(EmailAttachment::DISK)->get((string) $sentInline->storage_path))->toBe('png-bytes');
});

it('saves quoted inline images onto a forward draft and sends those copies', function (): void {
    Storage::fake(EmailAttachment::DISK);

    $this->inboundEmail->body->update([
        'body_html' => '<p>See logo</p><img src="cid:logo@example.test">',
    ]);

    $inline = inboundStoredAttachment($this->inboundEmail, 'logo.png', 'png-bytes', inline: true, contentId: 'logo@example.test');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('bodyHtml', '<p>Passing this on</p>')
        ->call('close');

    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $draftInline = $draft->attachments->sole();

    expect($draftInline->is_inline)->toBeTrue()
        ->and($draftInline->content_id)->toBe('logo@example.test')
        ->and($draftInline->storage_path)->not->toBe($inline->storage_path)
        ->and($draft->has_attachments)->toBeFalse();

    livewire(EmailComposer::class)
        ->call('open', [], (string) $draft->getKey())
        ->assertDontSee('logo.png')
        ->set('to', ['forward-to@example.com'])
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();
    $sentInline = $forward->attachments->sole();

    expect($sentInline->is_inline)->toBeTrue()
        ->and($sentInline->content_id)->toBe('logo@example.test')
        ->and($forward->body->body_html)->toContain('cid:logo@example.test');

    Storage::disk(EmailAttachment::DISK)->assertExists((string) $inline->storage_path);
    Storage::disk(EmailAttachment::DISK)->assertMissing((string) $draftInline->storage_path);
});

it('includes a newly uploaded file alongside the original attachments on a forward', function (): void {
    Storage::fake(EmailAttachment::DISK);

    inboundStoredAttachment($this->inboundEmail, 'contract.pdf', 'signed-contract');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'forward')
        ->set('to', ['forward-to@example.com'])
        ->set('bodyHtml', '<p>Contract plus note</p>')
        ->set('attachments', [fakePdf('cover-note.pdf', 12)])
        ->call('send')
        ->assertHasNoErrors();

    $forward = Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::FORWARD)
        ->sole();

    expect($forward->attachments->pluck('filename')->all())->toEqualCanonicalizing(['contract.pdf', 'cover-note.pdf']);
});

it('the docked composer closes when the reader moves to another email', function (): void {
    $other = Email::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'subject' => 'Another Subject',
        'sent_at' => now()->subHour(),
        'direction' => EmailDirection::INBOUND,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'creation_source' => EmailCreationSource::SYNC,
        'rfc_message_id' => '<other@example.com>',
        'thread_id' => 'thread-def',
    ]);

    $this->person->emails()->attach([$this->inboundEmail->getKey(), $other->getKey()]);

    livewire(EmailsRelationManager::class, [
        'ownerRecord' => $this->person,
        'pageClass' => ViewPeople::class,
    ])
        ->set('selectedEmailId', $this->inboundEmail->id)
        ->call('selectEmail', $other->id)
        ->assertDispatched('composer:dismiss-inline');

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', true)
        ->call('dismissInline')
        ->assertSet('isOpen', false);

    // The floating window is not dismissed by the reader moving on.
    livewire(EmailComposer::class)
        ->call('open')
        ->assertSet('isOpen', true)
        ->call('dismissInline')
        ->assertSet('isOpen', true);
});

it('the floating composer ignores reply events, and the docked one ignores compose', function (): void {
    livewire(EmailComposer::class)
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', false);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('open')
        ->assertSet('isOpen', false);
});

it('reply_all persists a queued Email with REPLY_ALL creation_source', function (): void {
    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply_all')
        ->set('bodyHtml', '<p>Reply all body</p>')
        ->call('send')
        ->assertHasNoErrors();

    expect(Email::query()
        ->where('direction', EmailDirection::OUTBOUND)
        ->where('creation_source', EmailCreationSource::REPLY_ALL)
        ->exists())->toBeTrue();
});

it('opens the grant permission empty state when replying from a mailbox that cannot send', function (): void {
    $this->account->update([
        'capabilities' => [
            'email' => true,
            'send' => false,
            'calendar' => false,
        ],
    ]);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', true)
        ->assertSee(__('filament/emails/composer.grant_send.description'))
        ->call('send')
        ->assertSet('isOpen', true);

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->exists())->toBeFalse();
});

it('opens the grant permission empty state when replying from a mailbox that is not active', function (EmailAccountStatus $status): void {
    $this->account->update(['status' => $status]);

    livewire(EmailComposer::class, ['dock' => 'inline'])
        ->call('openReply', $this->inboundEmail->id, 'reply')
        ->assertSet('isOpen', true)
        ->assertSee(__('filament/emails/composer.grant_send.description'))
        ->set('bodyHtml', '<p>Reply body</p>')
        ->call('send')
        ->assertSet('isOpen', true);

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->exists())->toBeFalse();
})->with([
    'error' => EmailAccountStatus::ERROR,
    'reauth required' => EmailAccountStatus::REAUTH_REQUIRED,
]);

function inboundStoredAttachment(Email $email, string $filename, string $contents, bool $inline = false, ?string $contentId = null): EmailAttachment
{
    $path = 'email-attachments/'.$filename;

    Storage::disk(EmailAttachment::DISK)->put($path, $contents);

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
