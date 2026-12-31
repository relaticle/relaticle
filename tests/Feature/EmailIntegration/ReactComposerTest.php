<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Features\EmailIntegration;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Actions\UndoQueuedSend;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerImageController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerRecipientController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerReplyController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSignatureController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateTextController;
use Relaticle\EmailIntegration\Http\Requests\ComposerRequest;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ComposerClient;

mutates(ComposerController::class, ComposerReplyController::class, ComposerRecipientController::class, ComposerDraftController::class, ComposerSendController::class, ComposerImageController::class, ComposerTemplateController::class, ComposerTemplateTextController::class, ComposerSignatureController::class, ComposerRequest::class, ComposerClient::class, UndoQueuedSend::class);

beforeEach(function (): void {
    Storage::fake(EmailAttachment::disk());
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = Str::beforeLast(CompanyResource::getUrl(tenant: $this->workspace), '/').'/frame/composer';
    $this->mailbox = composerMailbox($this->user);
});

function composerMailbox(User $user, array $values = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $user->getKey(), 'workspace_id' => $user->current_workspace_id, ...$values]));
}

function composerSignature(ConnectedAccount $mailbox, string $name, bool $isDefault = false): EmailSignature
{
    return EmailSignature::query()->create([
        'workspace_id' => $mailbox->workspace_id,
        'connected_account_id' => $mailbox->getKey(),
        'user_id' => $mailbox->user_id,
        'name' => $name,
        'content_html' => "<p>{$name}</p>",
        'is_default' => $isDefault,
    ]);
}

function postComposer(string $url, array $draft, array $rest = []): TestResponse
{
    $files = $rest['files'] ?? [];

    return test()->post($url, ['draft' => json_encode($draft), 'fileCount' => count($files), ...$rest], ['Accept' => 'application/json']);
}

function receivedEmail(User $user, ConnectedAccount $mailbox): Email
{
    $email = Email::factory()->create([
        'workspace_id' => $user->current_workspace_id,
        'user_id' => $user->getKey(),
        'connected_account_id' => $mailbox->getKey(),
        'subject' => 'Spring order',
        'direction' => EmailDirection::INBOUND,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'rfc_message_id' => '<spring@example.com>',
    ]);
    EmailBody::query()->create(['email_id' => $email->getKey(), 'body_html' => '<p>Is it ready?</p>', 'body_text' => 'Is it ready?']);
    EmailParticipant::query()->create(['email_id' => $email->getKey(), 'email_address' => 'buyer@example.com', 'name' => 'Buyer', 'role' => EmailParticipantRole::FROM]);
    EmailParticipant::query()->create(['email_id' => $email->getKey(), 'email_address' => 'boss@example.com', 'name' => 'Boss', 'role' => EmailParticipantRole::CC]);

    return $email;
}

function personWithEmail(User $user, string $name, string $email, ?Company $company = null): People
{
    $person = People::factory()->for($user->currentWorkspace)->create(['name' => $name, 'company_id' => $company?->getKey(), 'creator_id' => $user->getKey()]);
    $attribute = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $user->current_workspace_id)->where('entity_type', 'people')->where('code', PeopleField::EMAILS->value)->sole();
    $person->saveCustomAttributeValue($attribute, [$email], $user->currentWorkspace);

    return $person;
}

it('opens a new email with the address of the page, the first mailbox and its signature', function (): void {
    $signature = composerSignature($this->mailbox, 'Kind regards', isDefault: true);
    EmailTemplate::query()->create(['workspace_id' => $this->workspace->getKey(), 'created_by' => $this->user->getKey(), 'name' => 'Welcome', 'subject' => 'Hello', 'body_html' => '<p>Hi</p>', 'is_shared' => false]);

    $answer = postComposer($this->url, ['to' => ['buyer@example.com']])->assertOk();

    expect($answer->json('draft'))
        ->to->toBe(['buyer@example.com'])
        ->prefilledTo->toBe(['buyer@example.com'])
        ->accountId->toBe((string) $this->mailbox->getKey())
        ->signatureId->toBe((string) $signature->getKey())
        ->bodyHtml->toContain('data-id="signature"', (string) $signature->getKey())
        ->and($answer->json('choices.mailboxes.0'))->grantUrl->toBeNull()->email->toBe($this->mailbox->email_address)->signatureId->toBe((string) $signature->getKey())
        ->and($answer->json('choices.signatures.0'))->html->toBe('<p>Kind regards</p>')->mailboxId->toBe((string) $this->mailbox->getKey())
        ->and($answer->json('choices.templates.0.name'))->toBe('Welcome');
});

it('opens nothing without a mailbox, and says where to allow sending when the mailbox may only read', function (): void {
    $this->mailbox->delete();
    postComposer($this->url, [])->assertOk()->assertJsonPath('draft', null);

    composerMailbox($this->user, ['capabilities' => ['email' => true, 'send' => false]]);
    composerMailbox($this->user, ['capabilities' => ['email' => true, 'send' => false]]);
    $answer = postComposer($this->url, [])->assertOk();

    expect($answer->json('choices.mailboxes.*.grantUrl'))->toHaveCount(2)->each->toContain('email-accounts/redirect');
    postComposer("{$this->url}/emails", ['accountId' => $answer->json('draft.accountId'), 'to' => ['buyer@example.com'], 'subject' => 'Hi', 'bodyHtml' => '<p>Hi</p>'])->assertForbidden();
});

it('addresses a reply, a reply to all and a forward', function (string $mode, array $to, string $subject): void {
    $email = receivedEmail($this->user, $this->mailbox);

    $this->postJson("{$this->url}/replies/{$email->getKey()}", ['mode' => $mode])
        ->assertOk()
        ->assertJsonPath('draft.to', $to)
        ->assertJsonPath('draft.subject', $subject)
        ->assertJsonPath('draft.replyMode', $mode)
        ->assertJsonPath('draft.sourceEmailId', (string) $email->getKey());
})->with([
    ['reply', ['buyer@example.com'], 'Re: Spring order'],
    ['reply_all', ['buyer@example.com', 'boss@example.com'], 'Re: Spring order'],
    ['forward', [], 'Fwd: Spring order'],
]);

it('finds the reply left unfinished under an email, and nothing under an email without one', function (): void {
    $email = receivedEmail($this->user, $this->mailbox);
    $replies = "{$this->url}/replies/{$email->getKey()}";

    $this->getJson($replies)->assertOk()->assertJsonPath('draft', null);

    $draft = $this->postJson($replies, ['mode' => 'reply'])->json('draft');
    postComposer("{$this->url}/drafts", [...$draft, 'bodyHtml' => '<p>Almost</p>'])->assertOk()->assertJsonPath('notices.0.title', 'Draft saved');

    $this->getJson($replies)->assertOk()
        ->assertJsonPath('draft.bodyHtml', '<p>Almost</p>')
        ->assertJsonPath('draft.replyMode', 'reply')
        ->assertJsonPath('draft.to', ['buyer@example.com']);
});

it('puts a template in the email above the signature it has', function (): void {
    composerSignature($this->mailbox, 'First', isDefault: true);
    $signature = composerSignature($this->mailbox, 'Second');
    $template = EmailTemplate::query()->create(['workspace_id' => $this->workspace->getKey(), 'created_by' => $this->user->getKey(), 'name' => 'Welcome', 'subject' => 'Hello', 'body_html' => '<p>Glad you are here</p>', 'is_shared' => false]);
    $draft = ['accountId' => (string) $this->mailbox->getKey(), 'signatureId' => (string) $signature->getKey(), 'subject' => 'Old', 'bodyHtml' => '<p>Text</p>', 'to' => ['buyer@example.com']];

    $text = postComposer("{$this->url}/templates/{$template->getKey()}/text", $draft)->assertOk()->json();

    expect($text)->toHaveKeys(['subject', 'bodyHtml'])->toHaveCount(2)
        ->and($text['subject'])->toBe('Hello')
        ->and($text['bodyHtml'])->toStartWith('<p>Glad you are here</p>')->toContain((string) $signature->getKey())->not->toContain('Text');
});

it('puts no private template of a teammate in the email', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $template = EmailTemplate::query()->create(['workspace_id' => $this->workspace->getKey(), 'created_by' => $teammate->getKey(), 'name' => 'Secret', 'subject' => 'Secret', 'body_html' => '<p>Secret</p>', 'is_shared' => false]);

    postComposer("{$this->url}/templates/{$template->getKey()}/text", ['accountId' => (string) $this->mailbox->getKey(), 'subject' => 'Mine', 'bodyHtml' => '<p>Mine</p>'])
        ->assertOk()->assertExactJson(['subject' => 'Mine', 'bodyHtml' => '<p>Mine</p>']);
});

it('sends an email with its files, fills in the variables and lets the member take it back', function (): void {
    $person = personWithEmail($this->user, 'Ada Lovelace', 'ada@example.com');

    $answer = postComposer("{$this->url}/emails", [
        'accountId' => (string) $this->mailbox->getKey(),
        'to' => ['ada@example.com'],
        'subject' => 'Your order',
        'bodyHtml' => '<p>Hi <span data-type="mergeTag" data-id="name">Full name</span><script>alert(1)</script></p>',
        'linkRecordType' => People::class,
        'linkRecordId' => (string) $person->getKey(),
    ], ['files' => [fakePdf('invoice.pdf')]])->assertOk()->assertJsonPath('isSent', true)->assertJsonPath('notice.title', 'Email queued');

    $email = Email::query()->findOrFail($answer->json('emailId'));
    expect($answer->json('undoSeconds'))->toBe(config('email-integration.outbox.undo_send_window_seconds'))
        ->and($email->status)->toBe(EmailStatus::QUEUED)
        ->and($email->body->body_html)->toContain('Hi Ada Lovelace')->not->toContain('script')
        ->and($email->attachments->pluck('filename')->all())->toBe(['invoice.pdf']);

    $file = $this->getJson(Str::beforeLast($this->url, '/composer')."/emails/{$email->getKey()}")->assertOk()->json('files.0');
    expect($file['name'])->toBe('invoice.pdf')->and($file['size'])->not->toBeNull();
    $this->get($file['url'])->assertOk()->assertDownload('invoice.pdf');

    $this->deleteJson("{$this->url}/emails/{$email->getKey()}")->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('title', 'Send cancelled');
    expect($email->refresh()->status)->toBe(EmailStatus::CANCELLED);
});

it('sends nothing from the mailbox of a teammate', function (): void {
    $theirs = composerMailbox(User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]));
    personWithEmail($this->user, 'Ada Lovelace', 'ada@example.com');
    $people = $this->postJson("{$this->url}/recipients", ['addresses' => ['ada@example.com']])->assertOk()->json('recipients');
    $draft = ['accountId' => (string) $theirs->getKey(), 'subject' => 'Hi', 'bodyHtml' => '<p>Hi</p>'];

    postComposer("{$this->url}/emails", [...$draft, 'to' => ['ada@example.com']])->assertForbidden();
    postComposer("{$this->url}/emails", [...$draft, 'isMassSend' => true, 'massRecipients' => $people])->assertForbidden();

    expect(Email::query()->count())->toBe(0);
});

it('takes back no email of a teammate', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $theirs = Email::factory()->outbound()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $teammate->getKey(), 'connected_account_id' => composerMailbox($teammate)->getKey(), 'status' => EmailStatus::QUEUED, 'scheduled_for' => now()->addSeconds(5)]);

    $this->deleteJson("{$this->url}/emails/{$theirs->getKey()}")->assertOk()->assertJsonPath('status', 'danger');

    expect($theirs->refresh()->status)->toBe(EmailStatus::QUEUED);
});

it('says what is missing before it sends', function (array $change, array $files, string $error): void {
    $draft = ['accountId' => (string) $this->mailbox->getKey(), 'to' => ['ada@example.com'], 'subject' => 'Hi', 'bodyHtml' => '<p>Hi</p>', ...$change];

    postComposer("{$this->url}/emails", $draft, ['files' => $files])->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(Email::query()->count())->toBe(0);
})->with([
    'nobody to send to' => [['to' => []], [], 'to'],
    'an address that is none' => [['to' => ['ada']], [], 'to.0'],
    'no subject' => [['subject' => null], [], 'subject'],
    'an empty text' => [['bodyHtml' => '<p></p>'], [], 'bodyHtml'],
    'nobody in a mass email' => [['to' => [], 'isMassSend' => true], [], 'massRecipients'],
    'a file that may not be sent' => [[], fn (): array => [UploadedFile::fake()->createWithContent('run.exe', 'MZ')], 'attachments'],
]);

it('takes a text that holds nothing to show for an empty one', function (string $bodyHtml): void {
    postComposer("{$this->url}/drafts", ['accountId' => (string) $this->mailbox->getKey(), 'bodyHtml' => $bodyHtml])->assertOk()->assertExactJson(['notices' => []]);
})->with(['', '<script>alert(1)</script>', '<!-- nothing -->']);

it('refuses an email when a file got lost on the way', function (): void {
    postComposer("{$this->url}/emails", ['accountId' => (string) $this->mailbox->getKey(), 'to' => ['ada@example.com'], 'subject' => 'Hi', 'bodyHtml' => '<p>Hi</p>'], ['files' => [fakePdf('one.pdf')], 'fileCount' => 2])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('files');
});

it('finds the people of a mass email and writes to each of them', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['creator_id' => $this->user->getKey()]);
    $ada = personWithEmail($this->user, 'Ada Lovelace', 'ada@example.com', $company);
    $alan = personWithEmail($this->user, 'Alan Turing', 'alan@example.com', $company);
    personWithEmail($this->user, 'Grace Hopper', 'grace@example.com');

    $team = $this->postJson("{$this->url}/recipients", ['company' => (string) $company->getKey()])->assertOk()->json('recipients');
    expect(collect($team)->pluck('personId')->sort()->values()->all())->toBe(collect([$ada, $alan])->map(fn (People $person): string => (string) $person->getKey())->sort()->values()->all());

    $this->postJson("{$this->url}/recipients", ['addresses' => ['grace@example.com', 'nobody@example.com']])->assertOk()
        ->assertJsonCount(1, 'recipients')
        ->assertJsonPath('recipients.0.name', 'Grace Hopper');

    postComposer("{$this->url}/emails", ['accountId' => (string) $this->mailbox->getKey(), 'isMassSend' => true, 'massRecipients' => $team, 'subject' => 'News', 'bodyHtml' => '<p>Hi <span data-type="mergeTag" data-id="name"></span></p>'])
        ->assertOk()
        ->assertJsonPath('notice.body', 'Sending to 2 recipients.')
        ->assertJsonMissingPath('emailId');

    expect(Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->count())->toBe(2);
});

it('keeps an image by its place on the disk and shows it with a fresh address', function (): void {
    $image = $this->post("{$this->url}/images", ['image' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertCreated()->json();
    $body = "<p>Our logo</p><p><img data-id=\"{$image['id']}\" src=\"https://elsewhere.test/spy.png\"></p>";
    $replies = "{$this->url}/replies/".receivedEmail($this->user, $this->mailbox)->getKey();

    postComposer("{$this->url}/drafts", [...$this->postJson($replies, ['mode' => 'reply'])->json('draft'), 'bodyHtml' => $body])->assertOk();

    expect(Email::query()->draftedBy($this->user)->sole()->body->body_html)->toContain($image['id'])->not->toContain('elsewhere.test', 'src=');

    expect($this->getJson($replies)->json('draft.bodyHtml'))->toContain(e($image['url']))->not->toContain('elsewhere.test');
});

it('takes an image only from a member with a mailbox', function (): void {
    $this->mailbox->update(['status' => EmailAccountStatus::DISCONNECTED]);

    $this->post("{$this->url}/images", ['image' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertForbidden();
});

it('saves nothing when nothing was written, and deletes a draft with its files', function (): void {
    $start = postComposer($this->url, ['to' => ['ada@example.com']])->json('draft');
    postComposer("{$this->url}/drafts", $start)->assertOk()->assertExactJson(['notices' => []]);
    expect(Email::query()->count())->toBe(0);

    postComposer("{$this->url}/drafts", [...$start, 'subject' => 'Later'], ['files' => [fakePdf('one.pdf'), fakePdf('two.pdf')]])->assertOk();
    $draft = Email::query()->sole();
    $this->deleteJson("{$this->url}/drafts/{$draft->getKey()}/files/{$draft->attachments()->where('filename', 'one.pdf')->value('id')}")->assertOk();
    expect($draft->attachments()->pluck('filename')->all())->toBe(['two.pdf']);

    $this->deleteJson("{$this->url}/drafts/{$draft->getKey()}")->assertOk();
    expect(Email::query()->count())->toBe(0);
});

it('saves the text as a template without its signature, and adds a signature to the mailbox', function (): void {
    $signature = $this->postJson("{$this->url}/signatures", ['mailbox' => (string) $this->mailbox->getKey(), 'name' => 'Work', 'content_html' => '<p>Ada<script>alert(1)</script></p>', 'is_default' => true])
        ->assertCreated()->assertJsonPath('choices.signatures.0.name', 'Work')->json('id');
    expect(EmailSignature::query()->findOrFail($signature))->content_html->toBe('<p>Ada</p>')->is_default->toBeTrue();

    $body = '<p>Hi</p><div data-type="customBlock" data-id="signature" data-config="'.e(json_encode(['signature_id' => $signature])).'"></div>';
    $this->postJson("{$this->url}/templates", ['name' => 'Hello', 'subject' => 'Hello', 'body_html' => $body, 'is_shared' => true])
        ->assertCreated()->assertJsonPath('choices.templates.0.name', 'Hello');
    expect(EmailTemplate::query()->sole())->body_html->toBe('<p>Hi</p>')->is_shared->toBeTrue();

    $this->postJson("{$this->url}/templates", ['name' => '', 'subject' => 'Hello', 'body_html' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name', 'body_html']);
});

it('adds no signature to the mailbox of a teammate', function (): void {
    $theirs = composerMailbox(User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]));

    $this->postJson("{$this->url}/signatures", ['mailbox' => (string) $theirs->getKey(), 'name' => 'Work', 'content_html' => '<p>Ada</p>'])->assertNotFound();

    expect(EmailSignature::query()->count())->toBe(0);
});

it('answers nobody while email is off or the workspace has no React pages', function (): void {
    $this->getJson($this->url)->assertOk()->assertJsonPath('variables.name', 'Full name');

    Feature::deactivate(EmailIntegration::class);
    $this->getJson($this->url)->assertBadRequest();
    Feature::activate(EmailIntegration::class);

    config()->set('relaticle.features.react_pages', []);
    Feature::flushCache();
    $this->getJson($this->url)->assertGone();
});
