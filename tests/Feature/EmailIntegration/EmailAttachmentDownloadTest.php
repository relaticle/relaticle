<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Relaticle\EmailIntegration\Controllers\EmailAttachmentController;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;

mutates(EmailAttachmentController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));
});

function makeAttachmentForUser(User $owner, Workspace $team, ConnectedAccount $account, array $emailOverrides = [], array $attachmentOverrides = []): EmailAttachment
{
    $email = Email::factory()->create(array_merge([
        'workspace_id' => $team->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->id,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'provider_message_id' => 'msg-test',
    ], $emailOverrides));

    return EmailAttachment::factory()->create(array_merge([
        'email_id' => $email->id,
        'provider_attachment_id' => 'attach-test',
        'mime_type' => 'text/html',
        'filename' => 'evil.html',
    ], $attachmentOverrides));
}

it('requires authentication', function (): void {
    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account);

    auth()->logout();

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertRedirect(route('login'));
});

it('aborts 403 when user belongs to a different team than the email', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherTeam = $otherUser->currentWorkspace;
    $otherAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $otherTeam->id,
        'user_id' => $otherUser->id,
    ]));

    $attachment = makeAttachmentForUser($otherUser, $otherTeam, $otherAccount);

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertForbidden();
});

it('streams a download when the viewer belongs to the email team but current_workspace_id is another workspace', function (): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/draft.pdf', 'locally stored bytes');

    $otherTeam = Workspace::factory()->create(['user_id' => $this->user->getKey()]);
    $this->user->workspaces()->attach($otherTeam, ['role' => 'admin']);
    $this->user->forceFill(['current_workspace_id' => $otherTeam->getKey()])->save();
    $this->actingAs($this->user->fresh());

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/draft.pdf',
        'filename' => 'draft.pdf',
    ]);

    $response = $this->get(route('email-attachments.download', ['attachment' => $attachment->id]));

    $response->assertOk();
    expect($response->streamedContent())->toBe('locally stored bytes');
});

it('aborts 403 when viewer has no body access (private privacy tier)', function (): void {
    $owner = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($owner, ['role' => 'member']);

    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $owner->id,
        'connected_account_id' => $this->account->id,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'provider_message_id' => 'msg-private',
    ]);
    $attachment = EmailAttachment::factory()->create([
        'email_id' => $email->id,
        'provider_attachment_id' => 'attach-x',
    ]);

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertForbidden();
});

it('aborts 404 when there is neither a provider id nor a stored file', function (): void {
    Storage::fake(EmailAttachment::disk());

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
    ]);

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertNotFound();
});

it('aborts 404 when a file the user attached has no stored path', function (): void {
    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => null,
    ]);

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertNotFound();
});

it('downloads a draft file from the current disk at its original path', function (): void {
    Storage::fake('local')->put('attachments/draft.pdf', 'locally stored bytes');
    config()->set('email-integration.attachments_disk', 'local');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/draft.pdf',
        'filename' => 'draft.pdf',
    ]);

    $url = route('email-attachments.download', ['attachment' => $attachment->id]);
    expect($this->get($url)->assertOk()->streamedContent())->toBe('locally stored bytes');

    $archive = Storage::fake('archive');
    config()->set('email-integration.attachments_disk', 'archive');
    $this->get($url)->assertNotFound();

    $archive->put('attachments/draft.pdf', 'moved bytes');
    expect($this->get($url)->assertOk()->streamedContent())->toBe('moved bytes');
});

it('downloads an attachment whose provider filename has no ASCII form', function (): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/invoice.pdf', 'bytes');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/invoice.pdf',
        'filename' => '請求書.pdf',
    ]);

    $response = $this->get(route('email-attachments.download', ['attachment' => $attachment->id]));

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))
        ->toContain('filename=download.pdf')
        ->toContain("filename*=utf-8''%E8%AB%8B%E6%B1%82%E6%9B%B8.pdf");
});

it('downloads an attachment whose provider filename contains path separators', function (): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/report.pdf', 'bytes');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/report.pdf',
        'filename' => 'reports\\2024/q1.pdf',
    ]);

    $response = $this->get(route('email-attachments.download', ['attachment' => $attachment->id]));

    $response->assertOk();
    expect($response->headers->get('Content-Disposition'))->toContain('filename=reports-2024-q1.pdf');
});

it('serves inline image attachments for email body cid references', function (): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/logo.png', 'png-bytes');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/logo.png',
        'filename' => 'logo.png',
        'mime_type' => 'image/png',
        'is_inline' => true,
        'content_id' => 'logo@example.test',
    ]);

    $response = $this->get(route('email-attachments.inline', ['attachment' => $attachment->id]));

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    expect($response->content())->toBe('png-bytes');
});

it('serves inline images with no-store', function (): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/logo.png', 'png-bytes');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/logo.png',
        'filename' => 'logo.png',
        'mime_type' => 'image/png',
        'is_inline' => true,
        'content_id' => 'logo@example.test',
    ]);

    $cacheControl = (string) $this->get(route('email-attachments.inline', ['attachment' => $attachment->id]))
        ->assertOk()
        ->headers->get('Cache-Control');

    expect($cacheControl)->toContain('no-store')->toContain('private');
});

it('serves declared raster aliases inline under their canonical type', function (string $declared, string $served): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/pic.bin', 'image-bytes');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/pic.bin',
        'filename' => 'pic.bin',
        'mime_type' => $declared,
        'is_inline' => true,
        'content_id' => 'pic@example.test',
    ]);

    $this->get(route('email-attachments.inline', ['attachment' => $attachment->id]))
        ->assertOk()
        ->assertHeader('Content-Type', $served);
})->with([
    'jpg' => ['image/jpg', 'image/jpeg'],
    'pjpeg' => ['image/pjpeg', 'image/jpeg'],
    'x-png' => ['image/x-png', 'image/png'],
    'uppercase' => ['IMAGE/PNG', 'image/png'],
]);

it('serves a non-raster inline image as a download instead of inline', function (string $mimeType): void {
    Storage::fake(EmailAttachment::disk());
    Storage::disk(EmailAttachment::disk())->put('attachments/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'provider_attachment_id' => null,
        'storage_path' => 'attachments/logo.svg',
        'filename' => 'logo.svg',
        'mime_type' => $mimeType,
        'is_inline' => true,
        'content_id' => 'logo@example.test',
    ]);

    $response = $this->get(route('email-attachments.inline', ['attachment' => $attachment->id]));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/octet-stream')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('attachment');
})->with(['image/svg+xml', 'image/svg+xml; charset=utf-8', 'image/x-unknown']);

it('does not serve non-inline attachments through the inline image route', function (): void {
    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account, attachmentOverrides: [
        'mime_type' => 'image/png',
        'is_inline' => false,
    ]);

    $this->get(route('email-attachments.inline', ['attachment' => $attachment->id]))
        ->assertNotFound();
});

it('aborts 404 when the connected account is missing', function (): void {
    $attachment = makeAttachmentForUser($this->user, $this->workspace, $this->account);
    $this->account->delete();

    $this->get(route('email-attachments.download', ['attachment' => $attachment->id]))
        ->assertNotFound();
});

it('streams attachment bytes for a Microsoft Graph account', function (): void {
    config()->set('services.azure.client_id', 'azure-client-id');
    config()->set('services.azure.client_secret', 'azure-client-secret');
    config()->set('services.azure.tenant', 'common');

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->azure()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'access_token' => 'access',
        'refresh_token' => 'refresh',
        'token_expires_at' => now()->addHour(),
    ]));

    $attachment = makeAttachmentForUser(
        $this->user,
        $this->workspace,
        $account,
        ['provider_message_id' => 'ms-msg-1'],
        ['provider_attachment_id' => 'ms-att-1'],
    );

    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages/ms-msg-1/attachments/ms-att-1' => Http::response([
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'contentBytes' => base64_encode('hello bytes'),
        ]),
    ]);

    $response = $this->get(route('email-attachments.download', ['attachment' => $attachment->id]));

    $response->assertOk();
    expect($response->streamedContent())->toBe('hello bytes');
});
