<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\PeopleField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Relaticle\EmailIntegration\Actions\SaveComposerDraft;
use Relaticle\EmailIntegration\Actions\SaveEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SendComposedEmail;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerReplyController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerTemplateTextController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Services\ComposerFiles;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;
use Relaticle\EmailIntegration\Services\ComposerOpener;
use Relaticle\EmailIntegration\Services\ComposerRecipients;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Services\RecipientSuggestionService;
use Relaticle\EmailIntegration\Support\SignatureBlock;

use function Pest\Laravel\actingAs;

mutates(
    ComposerController::class,
    ComposerDraftController::class,
    ComposerReplyController::class,
    ComposerSendController::class,
    ComposerTemplateTextController::class,
    ComposerOpener::class,
    ComposerMailboxes::class,
    ComposerFiles::class,
    ComposerRecipients::class,
    RecipientSuggestionService::class,
    SaveComposerDraft::class,
    SendComposedEmail::class,
);

beforeEach(function (): void {
    Storage::fake(EmailAttachment::disk());
    $this->user = User::factory()->withWorkspace()->create();
    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'user_id' => $this->user->id,
        'workspace_id' => $this->user->current_workspace_id,
        'status' => 'active',
    ]));
    actingAs($this->user);
    $this->url = Str::beforeLast(route('app.companies.index', $this->user->currentWorkspace), '/').'/frame/composer';
});

/**
 * @param  list<UploadedFile>  $files
 */
function composerFrame(string $path, array $draft, array $files = []): TestResponse
{
    return test()->post(test()->url.$path, ['draft' => json_encode($draft), 'fileCount' => count($files), 'files' => $files], ['Accept' => 'application/json']);
}

/**
 * @return array<string, mixed>
 */
function composerOpened(array $start = []): array
{
    return composerFrame('', $start)->assertOk()->json('draft');
}

/**
 * @return array<string, mixed>
 */
function composerLetter(array $values = []): array
{
    return [
        'accountId' => (string) test()->account->getKey(),
        'to' => ['lead@example.com'],
        'subject' => 'Quarterly sync',
        'bodyHtml' => '<p>Hello there</p>',
        ...$values,
    ];
}

function composerSavedDraft(array $values = [], array $files = []): Email
{
    composerFrame('/drafts', composerLetter($values), $files)->assertOk();

    return Email::query()->where('status', EmailStatus::DRAFT)->latest()->firstOrFail();
}

function composerSignatureBlock(string $signatureId): string
{
    return '<div data-type="customBlock" data-id="'.SignatureBlock::ID.'" data-config="'.e(json_encode(['signature_id' => $signatureId])).'"></div>';
}

function composerSignatureOf(ConnectedAccount $mailbox, string $html, bool $isDefault = true): EmailSignature
{
    return EmailSignature::query()->create([
        'workspace_id' => $mailbox->workspace_id,
        'connected_account_id' => $mailbox->getKey(),
        'user_id' => $mailbox->user_id,
        'name' => Str::random(8),
        'content_html' => $html,
        'is_default' => $isDefault,
    ]);
}

function composerPersonEmail(People $person, array $addresses): void
{
    $attribute = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $person->workspace_id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $person->saveCustomAttributeValue($attribute, $addresses, $person->workspace);
}

function forwardedContract(User $user, ConnectedAccount $mailbox): Email
{
    $mailbox->update(['email_address' => 'me@example.com']);

    $inbound = Email::factory()->create([
        'workspace_id' => $user->current_workspace_id,
        'user_id' => $user->id,
        'connected_account_id' => $mailbox->id,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'provider_message_id' => 'provider-msg-1',
        'rfc_message_id' => '<original@example.com>',
        'subject' => 'Has a contract',
    ]);
    EmailParticipant::factory()->create(['email_id' => $inbound->id, 'email_address' => 'sender@contact.com', 'role' => EmailParticipantRole::FROM]);
    EmailAttachment::factory()->create([
        'email_id' => $inbound->getKey(),
        'filename' => 'contract.pdf',
        'storage_path' => null,
        'provider_attachment_id' => 'provider-att-1',
        'size' => 18,
        'is_inline' => false,
    ]);

    return $inbound;
}

/**
 * @param  list<string|Throwable>  $answers
 */
function mailboxDownloads(array $answers): void
{
    $mail = Mockery::mock(MailServiceInterface::class);
    $mail->shouldReceive('downloadAttachment')
        ->times(count($answers))
        ->with('provider-msg-1', 'provider-att-1')
        ->andReturnUsing(function () use (&$answers): string {
            $answer = array_shift($answers);

            throw_if($answer instanceof Throwable, $answer);

            return $answer;
        });

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->times(count($answers))->andReturn($mail);
    app()->instance(MailServiceFactoryInterface::class, $factory);
}

/**
 * @return array<string, mixed>
 */
function composerForward(Email $inbound, array $values = []): array
{
    return [...test()->postJson(test()->url."/replies/{$inbound->getKey()}", ['mode' => 'forward'])->assertOk()->json('draft'), 'to' => ['forward-to@example.com'], 'bodyHtml' => '<p>Passing this on</p>', ...$values];
}

/**
 * @return list<string>
 */
function composerRecipientSuggestions(): array
{
    return test()->getJson(test()->url)->assertOk()->json('suggestions');
}

/**
 * @return Collection<int, array<string, mixed>>
 */
function composerRecipientOptions(): Collection
{
    return collect(test()->getJson(test()->url)->assertOk()->json('people'));
}

function teammateSentEmail(
    User $viewer,
    EmailPrivacyTier $privacyTier,
    string $address,
    EmailParticipantRole $role,
    bool $isInternal = false,
): Email {
    $teammate = User::factory()->create(['current_workspace_id' => $viewer->current_workspace_id]);

    $teammateAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'user_id' => $teammate->id,
        'workspace_id' => $viewer->current_workspace_id,
        'status' => 'active',
    ]));

    $email = Email::factory()->create([
        'workspace_id' => $viewer->current_workspace_id,
        'user_id' => $teammate->id,
        'connected_account_id' => $teammateAccount->id,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => $privacyTier,
        'is_internal' => $isInternal,
    ]);

    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => $address, 'role' => $role]);

    return $email;
}

it('starts from a mailbox that can send when the default one cannot', function (array $default): void {
    $this->account->update(['is_default' => true, ...$default]);
    $sendable = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'user_id' => $this->user->id,
        'workspace_id' => $this->user->current_workspace_id,
        'status' => 'active',
        'is_default' => false,
    ]));

    expect(composerOpened()['accountId'])->toBe((string) $sendable->getKey());
})->with([
    'it has no permission to send' => [['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'it has a sync error' => [fn (): array => ConnectedAccount::factory()->error()->make()->only(['status', 'last_error'])],
]);

it('opens on a mailbox that cannot send with the address that grants it, and sends nothing from it', function (array $state): void {
    $this->account->update($state);

    $answer = composerFrame('', [])->assertOk();

    expect($answer->json('draft.accountId'))->toBe((string) $this->account->getKey())
        ->and($answer->json('choices.mailboxes.0.grantUrl'))->toContain('email-accounts/redirect', 'gmail');

    composerFrame('/emails', composerLetter(['subject' => 'Should not send']))->assertForbidden();

    expect(Email::query()->where('subject', 'Should not send')->exists())->toBeFalse();
})->with([
    'no permission to send' => [['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'a sync error and no permission to send' => [['status' => EmailAccountStatus::ERROR, 'capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'a sync error' => [fn (): array => ConnectedAccount::factory()->error()->make()->only(['status', 'last_error'])],
]);

it('opens nothing for a member whose mailbox is disconnected', function (): void {
    $this->account->update(['status' => EmailAccountStatus::DISCONNECTED]);

    composerFrame('', [])->assertOk()->assertJsonPath('draft', null);
});

it('says the outbox is full and queues nothing', function (): void {
    config(['email-integration.outbox.max_queued_per_user' => 0]);

    composerFrame('/emails', composerLetter(['subject' => 'Cannot queue']))
        ->assertOk()
        ->assertJsonPath('isSent', false)
        ->assertJsonPath('notice.title', __('filament/emails/composer.notifications.outbox_full.title'));

    expect(Email::query()->where('subject', 'Cannot queue')->exists())->toBeFalse();
});

it('fills the variables from the first person in To when the email is linked to no record', function (): void {
    $person = People::factory()->for($this->user->currentWorkspace)->create(['name' => 'Laravel Projects', 'creator_id' => $this->user->getKey()]);
    composerPersonEmail($person, ['crm@example.com']);

    composerFrame('/emails', composerLetter([
        'to' => ['crm@example.com'],
        'subject' => 'Hi {{ full name }}',
        'bodyHtml' => '<p>Hello <span data-type="mergeTag" data-id="name">Full name</span></p>',
    ]))->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('subject', 'Hi Laravel Projects')->sole()->body?->body_html)->toContain('Hello Laravel Projects');
});

it('sends an image put in the text as an inline file', function (): void {
    $image = $this->post("{$this->url}/images", ['image' => UploadedFile::fake()->image('inline.jpg', 100, 100)], ['Accept' => 'application/json'])->assertCreated()->json();

    composerFrame('/emails', composerLetter([
        'subject' => 'Inline editor image',
        'bodyHtml' => '<p><img data-id="'.$image['id'].'" width="100" height="100"></p><p>Inline image body</p>',
    ]))->assertOk()->assertJsonPath('isSent', true);

    $email = Email::query()->where('subject', 'Inline editor image')->sole();

    expect($email->attachments)->toHaveCount(1)
        ->and($email->attachments->first()->is_inline)->toBeTrue()
        ->and($email->body?->body_html)->toContain('cid:')->not->toContain($image['id']);
});

it('shows a saved image again when its draft is reopened', function (): void {
    $image = $this->post("{$this->url}/images", ['image' => UploadedFile::fake()->image('inline.jpg', 100, 100)], ['Accept' => 'application/json'])->assertCreated()->json();
    $draft = composerSavedDraft(['subject' => 'Draft with inline image', 'bodyHtml' => '<p><img data-id="'.$image['id'].'"></p><p>Keep this image</p>']);

    expect((string) $draft->body?->body_html)->toContain('data-id="'.$image['id'].'"')->not->toContain('/storage/');

    $reopened = composerOpened(['draftId' => (string) $draft->getKey()]);
    preg_match('/src="([^"]+)"/', $reopened['bodyHtml'], $matches);

    $this->get(html_entity_decode($matches[1]))->assertSuccessful()->assertHeader('content-type', 'image/jpeg');
});

it('attaches no stored file that an image in the text points at', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('private.csv', 'secret,tenant,data');
    Storage::disk(EmailAttachment::disk())->put('private.csv', 'secret,tenant,data');

    composerFrame('/emails', composerLetter(['subject' => 'Composer image leak', 'bodyHtml' => '<p><img src="/storage/private.csv"></p><p>Hello</p>']))
        ->assertOk()->assertJsonPath('isSent', true);

    $email = Email::query()->where('subject', 'Composer image leak')->sole();

    expect($email->attachments)->toHaveCount(0)
        ->and($email->body?->body_html)->not->toContain('cid:')
        ->and(Storage::disk('public')->get('private.csv'))->toBe('secret,tenant,data');
});

it('links the sent email to the record it was written from, and never to a record of another workspace', function (): void {
    $person = People::factory()->recycle([$this->user, $this->user->currentWorkspace])->create();
    $foreigner = User::factory()->withWorkspace()->create();
    $foreign = People::factory()->recycle([$foreigner, $foreigner->currentWorkspace])->create();

    composerFrame('/emails', composerLetter(['subject' => 'Linked to person', 'linkRecordType' => People::class, 'linkRecordId' => (string) $person->getKey()]))->assertOk();
    composerFrame('/emails', composerLetter(['subject' => 'Should not link', 'linkRecordType' => People::class, 'linkRecordId' => (string) $foreign->getKey()]))->assertOk();

    expect($person->emails()->whereKey(Email::query()->where('subject', 'Linked to person')->sole()->getKey())->exists())->toBeTrue()
        ->and($foreign->emails()->whereKey(Email::query()->where('subject', 'Should not link')->sole()->getKey())->exists())->toBeFalse();
});

it('links no mass email to the record it was written from', function (): void {
    $person = People::factory()->for($this->user->currentWorkspace)->create(['name' => 'Ada Lovelace', 'creator_id' => $this->user->getKey()]);
    composerPersonEmail($person, ['ada@example.com']);
    $company = Company::factory()->for($this->user->currentWorkspace)->create(['creator_id' => $this->user->getKey()]);
    $recipients = $this->postJson("{$this->url}/recipients", ['addresses' => ['ada@example.com']])->assertOk()->json('recipients');

    composerFrame('/emails', composerLetter(['to' => [], 'isMassSend' => true, 'massRecipients' => $recipients, 'linkRecordType' => Company::class, 'linkRecordId' => (string) $company->getKey()]))
        ->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->count())->toBe(1)
        ->and($company->emails()->exists())->toBeFalse();
});

it('sends the signature its block names, from the mailbox the member picked', function (): void {
    composerSignatureOf($this->account, '<p>Best, Account A</p>');
    $second = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $this->user->id, 'workspace_id' => $this->user->current_workspace_id, 'status' => 'active']));
    $signature = composerSignatureOf($second, '<p>Best, Account B</p>');

    $opened = composerOpened(['to' => ['lead@example.com']]);
    composerFrame('/emails', [...$opened, 'subject' => 'Signature roundtrip'])->assertOk()->assertJsonPath('isSent', true);
    composerFrame('/emails', composerLetter(['accountId' => (string) $second->getKey(), 'subject' => 'Signature after account switch', 'bodyHtml' => '<p>Hi</p>'.composerSignatureBlock((string) $signature->getKey())]))
        ->assertOk()->assertJsonPath('isSent', true);

    $fromSecond = Email::query()->where('subject', 'Signature after account switch')->sole();

    expect(Email::query()->where('subject', 'Signature roundtrip')->sole()->body->body_html)->toContain('Best, Account A')
        ->and($fromSecond->connected_account_id)->toBe($second->id)
        ->and($fromSecond->body->body_html)->toContain('Best, Account B')->not->toContain('Best, Account A');
});

it('sends no signature of another workspace that the text names', function (): void {
    $other = User::factory()->withWorkspace()->create();
    $otherMailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $other->id, 'workspace_id' => $other->current_workspace_id, 'status' => 'active']));
    $signature = composerSignatureOf($otherMailbox, '<p>Confidential other-workspace signature</p>');

    composerFrame('/emails', composerLetter(['subject' => 'Foreign signature probe', 'bodyHtml' => '<p>hello</p>'.composerSignatureBlock((string) $signature->getKey())]))->assertOk();

    expect(Email::query()->where('subject', 'Foreign signature probe')->sole()->body->body_html)->not->toContain('Confidential other-workspace signature');
});

it('sends and saves nothing from a mailbox of another workspace', function (): void {
    $other = User::factory()->withWorkspace()->create();
    $otherMailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $other->id, 'workspace_id' => $other->current_workspace_id, 'status' => 'active']));

    composerFrame('/emails', composerLetter(['accountId' => (string) $otherMailbox->getKey()]))->assertForbidden();
    composerFrame('/drafts', composerLetter(['accountId' => (string) $otherMailbox->getKey()]))->assertOk()->assertExactJson(['notices' => []]);

    expect(Email::query()->count())->toBe(0);
});

it('sends to a typed address that belongs to no record', function (): void {
    composerFrame('/emails', composerLetter(['to' => ['random@example.com'], 'subject' => 'Random recipient']))->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('subject', 'Random recipient')->exists())->toBeTrue();
});

it('sends each kind of file the email may carry', function (string $name, string $kind): void {
    composerFrame('/emails', composerLetter(), [UploadedFile::fake()->createWithContent($name, emailAttachmentFixture($kind))])->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->sole()->attachments->pluck('filename')->all())->toBe([$name]);
})->with([
    'pdf' => ['quote.pdf', 'pdf'],
    'docx' => ['brief.docx', 'docx'],
    'xlsx' => ['sheet.xlsx', 'xlsx'],
    'doc' => ['legacy.doc', 'doc'],
    'odt' => ['brief.odt', 'odt'],
    'csv' => ['contacts.csv', 'csv'],
    'txt' => ['notes.txt', 'txt'],
    'txt that reads like source' => ['notes.txt', 'txt-source-like'],
    'ics' => ['invite.ics', 'ics'],
    'png' => ['pixel.png', 'png'],
    'jpg' => ['pixel.jpg', 'jpg'],
    'zip' => ['bundle.zip', 'zip'],
    'uppercase extension' => ['QUOTE.PDF', 'pdf'],
]);

it('refuses a file the email may not carry and sends nothing', function (array $files, string $reason): void {
    $refused = composerFrame('/emails', composerLetter(), $files)->assertUnprocessable()->assertJsonValidationErrors('attachments');

    expect($refused->json('errors.attachments.0'))->toBe(__("filament/emails/composer.notifications.{$reason}.body", [
        'files' => $files[array_key_last($files)]->getClientOriginalName(),
        'max' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES),
        'total' => Number::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES),
    ]));
    expect(Email::query()->count())->toBe(0);
})->with([
    'an empty file' => [fn (): array => [UploadedFile::fake()->createWithContent('empty.txt', '')], 'attachment_empty'],
    'svg' => [fn (): array => [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], 'attachment_type_not_allowed'],
    'html' => [fn (): array => [UploadedFile::fake()->createWithContent('page.html', '<html><body><script>alert(1)</script></body></html>')], 'attachment_type_not_allowed'],
    'exe' => [fn (): array => [UploadedFile::fake()->createWithContent('setup.exe', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00")], 'attachment_type_not_allowed'],
    'html renamed to txt' => [fn (): array => [UploadedFile::fake()->createWithContent('notes.txt', '<!doctype html><html><body><script>alert(1)</script></body></html>')], 'attachment_type_not_allowed'],
    'svg renamed to csv' => [fn (): array => [UploadedFile::fake()->createWithContent('data.csv', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')], 'attachment_type_not_allowed'],
    'pdf renamed to png' => [fn (): array => [UploadedFile::fake()->createWithContent('photo.png', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n")], 'attachment_type_not_allowed'],
    'an allowed file beside one that is not' => [fn (): array => [fakePdf('quote.pdf'), UploadedFile::fake()->createWithContent('setup.exe', 'MZ'.str_repeat("\x00", 64))], 'attachment_type_not_allowed'],
    'a file over the size cap' => [fn (): array => [fakePdf('small.pdf', 100), fakePdf('huge.pdf', 11 * 1024)], 'attachment_too_large'],
    'files over the total cap' => [fn (): array => [fakePdf('big-a.pdf', 9 * 1024), fakePdf('big-b.pdf', 9 * 1024)], 'attachment_too_large'],
]);

it('counts the files saved on a draft against the total size cap', function (): void {
    $draft = composerSavedDraft(['subject' => 'Saved plus pending'], [fakePdf('saved.pdf', 9 * 1024)]);
    $draft->attachments()->firstOrFail()->update(['size' => 9 * 1024 * 1024]);
    $reopened = composerOpened(['draftId' => (string) $draft->getKey()]);

    composerFrame('/emails', [...$reopened, 'to' => ['lead@example.com'], 'bodyHtml' => '<p>Body</p>'], [fakePdf('too-much.pdf', 9 * 1024)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attachments');

    composerFrame('/emails', [...$reopened, 'to' => ['lead@example.com'], 'bodyHtml' => '<p>Body</p>'])->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('status', EmailStatus::QUEUED)->sole()->attachments->pluck('filename')->all())->toBe(['saved.pdf']);
});

it('opens a saved draft that has no text', function (): void {
    $draft = Email::query()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'subject' => 'Subject only',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::DRAFT,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    expect(composerOpened(['draftId' => (string) $draft->getKey()]))
        ->draftId->toBe((string) $draft->getKey())
        ->subject->toBe('Subject only');
});

it('deletes the draft once it is sent', function (): void {
    $draft = composerSavedDraft(['subject' => 'From draft']);

    composerFrame('/emails', composerOpened(['draftId' => (string) $draft->getKey()]))->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->withTrashed()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(Email::query()->where('subject', 'From draft')->where('status', EmailStatus::QUEUED)->exists())->toBeTrue();
});

it('queues the email once when its draft was already deleted', function (): void {
    $draft = composerSavedDraft(['subject' => 'Racing draft']);
    $reopened = composerOpened(['draftId' => (string) $draft->getKey()]);
    Email::query()->whereKey($draft->id)->forceDelete();

    composerFrame('/emails', $reopened)->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('status', EmailStatus::QUEUED)->where('subject', 'Racing draft')->count())->toBe(1);
});

it('saves no draft of an email opened with a signature and an address and left untouched', function (): void {
    composerSignatureOf($this->account, '<p>Jane, Acme</p>');
    $opened = composerOpened(['to' => ['jane@example.com']]);

    expect($opened['bodyHtml'])->toContain('data-id="signature"');

    composerFrame('/drafts', $opened)->assertOk()->assertExactJson(['notices' => []]);

    expect(Email::query()->where('status', EmailStatus::DRAFT)->exists())->toBeFalse();
});

it('saves a draft once the member adds something to an email opened with an address', function (array $changes): void {
    composerFrame('/drafts', [...composerOpened(['to' => ['jane@example.com']]), ...$changes])
        ->assertOk()
        ->assertJsonPath('notices.0.title', __('filament/emails/composer.notifications.draft_saved.title'));

    expect(Email::query()->where('status', EmailStatus::DRAFT)->count())->toBe(1);
})->with([
    'a subject' => [['subject' => 'Pricing']],
    'a message' => [['bodyHtml' => '<p>Hi Jane</p>']],
    'an image' => [['bodyHtml' => '<p><img src="https://example.com/chart.png"></p>']],
    'an image and no recipient' => [['to' => [], 'bodyHtml' => '<p><img src="https://example.com/chart.png"></p>']],
    'a second recipient' => [['to' => ['jane@example.com', 'sam@example.com']]],
    'a copy' => [['cc' => ['sam@example.com']]],
    'a hidden copy' => [['bcc' => ['sam@example.com']]],
]);

it('saves no draft of a reply or forward left untouched', function (string $mode): void {
    $email = Email::factory()->inbound()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'subject' => 'Contract',
    ]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'sender@contact.com', 'role' => EmailParticipantRole::FROM]);
    EmailAttachment::factory()->create(['email_id' => $email->id, 'filename' => 'contract.pdf', 'size' => 18, 'is_inline' => false]);

    $opened = $this->postJson("{$this->url}/replies/{$email->getKey()}", ['mode' => $mode])->assertOk()->json('draft');

    composerFrame('/drafts', $opened)->assertOk()->assertExactJson(['notices' => []]);

    expect(Email::query()->where('status', EmailStatus::DRAFT)->exists())->toBeFalse();
})->with(['reply', 'reply_all', 'forward']);

it('keeps a saved draft when the member clears its subject', function (): void {
    composerFrame('/drafts', [...composerOpened(['to' => ['jane@example.com']]), 'subject' => 'Pricing'])->assertOk();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();

    composerFrame('/drafts', [...composerOpened(['draftId' => (string) $draft->getKey()]), 'subject' => null])
        ->assertOk()
        ->assertJsonPath('notices.0.title', __('filament/emails/composer.notifications.draft_saved.title'));

    expect(Email::query()->where('status', EmailStatus::DRAFT)->sole()->subject)->toBeNull();
});

it('opens no draft of another member, nor one of the member in another workspace', function (): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $otherUser->id, 'workspace_id' => $otherUser->current_workspace_id, 'status' => 'active']));
    $theirs = resolve(SaveEmailDraftAction::class)->execute($otherUser, ['connected_account_id' => $otherAccount->id, 'subject' => 'Confidential draft', 'body_html' => '<p>secret</p>', 'to' => ['victim@example.com'], 'cc' => [], 'bcc' => []]);

    $otherWorkspace = Workspace::factory()->create(['user_id' => $this->user->getKey()]);
    $this->user->workspaces()->attach($otherWorkspace, ['role' => 'admin']);
    $elsewhere = Email::factory()->create([
        'workspace_id' => $otherWorkspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $this->user->id, 'workspace_id' => $otherWorkspace->id, 'status' => 'active']))->id,
        'status' => EmailStatus::DRAFT,
        'direction' => EmailDirection::OUTBOUND,
        'folder' => EmailFolder::Drafts,
        'sent_at' => null,
        'subject' => 'Other-workspace draft',
    ]);

    foreach ([$theirs, $elsewhere] as $draft) {
        $answer = composerFrame('', ['draftId' => (string) $draft->getKey()])->assertOk()
            ->assertDontSee('Confidential draft')->assertDontSee('secret')->assertDontSee('victim@example.com')->assertDontSee('Other-workspace draft');

        expect($answer->json('draft'))->subject->toBeNull()->to->toBe([])->accountId->toBe((string) $this->account->getKey());
    }
});

it('saves the files of a draft, lists them when it is reopened, and keeps each one once', function (): void {
    $draft = composerSavedDraft(['subject' => 'Has an attachment'], [fakePdf('quote.pdf', 12)]);
    $file = $draft->attachments->sole();

    expect($draft->has_attachments)->toBeTrue()->and($file->filename)->toBe('quote.pdf');
    Storage::disk(EmailAttachment::disk())->assertExists((string) $file->storage_path);

    $reopened = composerOpened(['draftId' => (string) $draft->getKey()]);
    expect($reopened['savedAttachments'])->toBe([['id' => (string) $file->getKey(), 'filename' => 'quote.pdf', 'size' => (int) $file->size]]);

    composerFrame('/drafts', [...$reopened, 'subject' => 'Saved twice'])->assertOk();

    expect($draft->refresh()->attachments)->toHaveCount(1);
});

it('removes a file of a draft from the disk, and every file when the draft is deleted', function (): void {
    $draft = composerSavedDraft(['subject' => 'Drop the file'], [fakePdf('oops.pdf', 10), fakePdf('gone.pdf', 10)]);
    $oops = $draft->attachments->firstWhere('filename', 'oops.pdf');
    $gone = $draft->attachments->firstWhere('filename', 'gone.pdf');

    $this->deleteJson("{$this->url}/drafts/{$draft->getKey()}/files/{$oops->getKey()}")->assertOk();

    Storage::disk(EmailAttachment::disk())->assertMissing((string) $oops->storage_path);
    expect($draft->refresh()->attachments->pluck('filename')->all())->toBe(['gone.pdf']);

    $this->deleteJson("{$this->url}/drafts/{$draft->getKey()}")->assertOk();

    Storage::disk(EmailAttachment::disk())->assertMissing((string) $gone->storage_path);
    expect(EmailAttachment::query()->where('email_id', $draft->getKey())->exists())->toBeFalse();
});

it('sends a reopened draft with its own copy of each saved file and leaves none behind', function (): void {
    $draft = composerSavedDraft(['subject' => 'Send with attachment'], [fakePdf('contract.pdf', 30)]);
    $draftPath = (string) $draft->attachments->sole()->storage_path;

    composerFrame('/emails', [...composerOpened(['draftId' => (string) $draft->getKey()]), 'to' => ['lead@example.com'], 'bodyHtml' => '<p>Signed copy attached</p>'])
        ->assertOk()->assertJsonPath('isSent', true);

    $sentAttachment = Email::query()->where('subject', 'Send with attachment')->where('status', EmailStatus::QUEUED)->sole()->attachments->sole();

    expect($sentAttachment->filename)->toBe('contract.pdf')
        ->and($sentAttachment->storage_path)->not->toBe($draftPath);
    Storage::disk(EmailAttachment::disk())->assertExists((string) $sentAttachment->storage_path);
    Storage::disk(EmailAttachment::disk())->assertMissing($draftPath);
    expect(Email::query()->whereKey($draft->getKey())->exists())->toBeFalse();
});

it('copies no file of another member\'s draft or email that the browser names', function (array $values): void {
    $otherUser = User::factory()->withWorkspace()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $otherUser->id, 'workspace_id' => $otherUser->current_workspace_id, 'status' => 'active']));
    $theirs = Email::factory()->create([
        'workspace_id' => $otherUser->current_workspace_id,
        'user_id' => $otherUser->id,
        'connected_account_id' => $otherAccount->id,
        'privacy_tier' => EmailPrivacyTier::FULL,
        ...$values['email'],
    ]);
    Storage::disk(EmailAttachment::disk())->put('email-attachments/secret.pdf', 'secret');
    $secret = EmailAttachment::factory()->create(['email_id' => $theirs->getKey(), 'filename' => 'secret.pdf', 'storage_path' => 'email-attachments/secret.pdf', 'size' => 6]);

    composerFrame('/emails', composerLetter([
        'subject' => 'Forged attachment',
        $values['key'] => (string) $theirs->getKey(),
        ...$values['draft'],
        'savedAttachments' => [['id' => (string) $secret->getKey(), 'filename' => 'secret.pdf', 'size' => 6]],
    ]))->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('subject', 'Forged attachment')->where('status', EmailStatus::QUEUED)->sole()->attachments)->toHaveCount(0);
})->with([
    'a draft' => [['email' => ['status' => EmailStatus::DRAFT, 'direction' => EmailDirection::OUTBOUND, 'folder' => EmailFolder::Drafts], 'key' => 'draftId', 'draft' => []]],
    'a forwarded email' => [['email' => ['status' => EmailStatus::SYNCED], 'key' => 'sourceEmailId', 'draft' => ['replyMode' => 'forward']]],
]);

it('fetches a file the mailbox keeps when an email is forwarded', function (): void {
    $inbound = forwardedContract($this->user, $this->account);
    mailboxDownloads(['gmail-contract-bytes']);
    $forward = composerForward($inbound);

    expect($forward['savedAttachments'])->toBe([['id' => (string) $inbound->attachments->sole()->getKey(), 'filename' => 'contract.pdf', 'size' => 18]]);

    composerFrame('/emails', $forward)->assertOk()->assertJsonPath('isSent', true);

    $sentPath = (string) Email::query()->where('direction', EmailDirection::OUTBOUND)->where('creation_source', EmailCreationSource::FORWARD)->sole()->attachments->sole()->storage_path;
    expect(Storage::disk(EmailAttachment::disk())->get($sentPath))->toBe('gmail-contract-bytes');
});

it('queues no forward while a file the mailbox keeps cannot be fetched', function (): void {
    mailboxDownloads([new RuntimeException('provider unavailable')]);

    composerFrame('/emails', composerForward(forwardedContract($this->user, $this->account)))
        ->assertOk()
        ->assertJsonPath('isSent', false)
        ->assertJsonPath('notice.title', __('filament/emails/composer.notifications.send_attachment_unavailable.title'));

    expect(Email::query()->where('direction', EmailDirection::OUTBOUND)->where('creation_source', EmailCreationSource::FORWARD)->exists())->toBeFalse();
});

it('keeps a file that could not be fetched on the saved forward, and sends it only once it can be fetched', function (): void {
    $inbound = forwardedContract($this->user, $this->account);
    mailboxDownloads([new RuntimeException('provider unavailable'), new RuntimeException('provider unavailable'), 'gmail-contract-bytes']);

    composerFrame('/drafts', composerForward($inbound))->assertOk()->assertJsonPath('notices.0.title', __('filament/emails/composer.notifications.attachment_unavailable.title'));

    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    expect($draft->has_attachments)->toBeTrue()
        ->and($draft->attachments->sole())->filename->toBe('contract.pdf')->storage_path->toBeNull()->provider_attachment_id->toBe('provider-att-1');

    $reopened = composerOpened(['draftId' => (string) $draft->getKey()]);
    expect($reopened['savedAttachments'][0]['filename'])->toBe('contract.pdf');

    composerFrame('/emails', $reopened)->assertOk()->assertJsonPath('isSent', false)
        ->assertJsonPath('notice.title', __('filament/emails/composer.notifications.send_attachment_unavailable.title'));
    expect(Email::query()->where('status', EmailStatus::QUEUED)->exists())->toBeFalse();

    composerFrame('/emails', $reopened)->assertOk()->assertJsonPath('isSent', true);

    $sentPath = (string) Email::query()->where('direction', EmailDirection::OUTBOUND)->where('creation_source', EmailCreationSource::FORWARD)->sole()->attachments->sole()->storage_path;
    expect(Storage::disk(EmailAttachment::disk())->get($sentPath))->toBe('gmail-contract-bytes');
});

it('fetches a file of a reopened forward through the member\'s own copy when a teammate holds a restricted one', function (): void {
    $inbound = forwardedContract($this->user, $this->account);
    mailboxDownloads([new RuntimeException('provider unavailable'), 'gmail-contract-bytes']);
    composerFrame('/drafts', composerForward($inbound))->assertOk();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();

    $teammate = User::factory()->create(['current_workspace_id' => $this->user->current_workspace_id]);
    $this->user->currentWorkspace->users()->attach($teammate, ['role' => 'member']);
    Email::factory()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $teammate->id,
        'connected_account_id' => ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $teammate->id, 'workspace_id' => $this->user->current_workspace_id]))->id,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::METADATA_ONLY,
        'provider_message_id' => 'teammate-msg-1',
        'rfc_message_id' => '<original@example.com>',
        'is_internal' => false,
    ]);
    $inbound->touch();

    composerFrame('/emails', composerOpened(['draftId' => (string) $draft->getKey()]))->assertOk()->assertJsonPath('isSent', true);

    $sentPath = (string) Email::query()->where('direction', EmailDirection::OUTBOUND)->where('creation_source', EmailCreationSource::FORWARD)->sole()->attachments->sole()->storage_path;
    expect(Storage::disk(EmailAttachment::disk())->get($sentPath))->toBe('gmail-contract-bytes');
});

it('reopens a draft on another mailbox and says so when its own mailbox is disconnected', function (): void {
    $draft = composerSavedDraft(['subject' => 'Stale account draft']);
    $fallback = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $this->user->id, 'workspace_id' => $this->user->current_workspace_id, 'status' => 'active']));
    $this->account->update(['status' => EmailAccountStatus::DISCONNECTED]);

    composerFrame('', ['draftId' => (string) $draft->getKey()])
        ->assertOk()
        ->assertJsonPath('draft.draftId', (string) $draft->getKey())
        ->assertJsonPath('draft.subject', 'Stale account draft')
        ->assertJsonPath('draft.accountId', (string) $fallback->getKey())
        ->assertJsonPath('notices.0.title', __('filament/emails/composer.notifications.draft_account_disconnected.title'));

    expect($draft->refresh()->connected_account_id)->toBe($this->account->id);
});

it('sends a reopened draft or reply draft at the sharing level of the mailbox it was saved on', function (bool $isReply): void {
    $this->user->currentWorkspace->update(['default_email_sharing_tier' => EmailPrivacyTier::PRIVATE]);
    $second = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'user_id' => $this->user->id,
        'workspace_id' => $this->user->current_workspace_id,
        'status' => 'active',
        'sharing_tier' => EmailPrivacyTier::FULL,
        'created_at' => now()->addMinute(),
    ]));
    $inbound = Email::factory()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::FULL,
        'rfc_message_id' => '<original@example.com>',
    ]);
    EmailParticipant::factory()->create(['email_id' => $inbound->id, 'email_address' => 'sender@contact.com', 'role' => EmailParticipantRole::FROM]);
    $replies = "{$this->url}/replies/{$inbound->getKey()}";

    $started = $isReply ? $this->postJson($replies, ['mode' => 'reply'])->json('draft') : composerOpened(['to' => ['x@example.com']]);
    composerFrame('/drafts', [...$started, 'accountId' => (string) $second->getKey(), 'subject' => 'Second mailbox draft', 'bodyHtml' => '<p>On my way</p>'])->assertOk();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->sole();
    $reopened = $isReply ? $this->getJson($replies)->json('draft') : composerOpened(['draftId' => (string) $draft->getKey()]);

    expect($reopened['accountId'])->toBe((string) $second->getKey());

    composerFrame('/emails', $reopened)->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->where('status', EmailStatus::QUEUED)->sole())
        ->connected_account_id->toBe($second->id)
        ->privacy_tier->toBe(EmailPrivacyTier::FULL)
        ->privacy_tier_customized->toBeFalse();
})->with(['a new email' => false, 'a reply' => true]);

it('puts no template of another workspace in the email', function (): void {
    $foreign = EmailTemplate::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'is_shared' => true, 'subject' => 'Not yours']);

    composerFrame("/templates/{$foreign->getKey()}/text", ['accountId' => (string) $this->account->getKey(), 'subject' => null, 'bodyHtml' => '<p>Mine</p>'])
        ->assertOk()
        ->assertExactJson(['subject' => null, 'bodyHtml' => '<p>Mine</p>']);
});

it('suggests no address from a teammate\'s unsent draft', function (): void {
    $teammate = User::factory()->create(['current_workspace_id' => $this->user->current_workspace_id]);
    $teammateAccount = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['user_id' => $teammate->id, 'workspace_id' => $this->user->current_workspace_id, 'status' => 'active']));

    resolve(SaveEmailDraftAction::class)->execute($teammate, ['connected_account_id' => $teammateAccount->id, 'subject' => 'Teammate secret draft', 'body_html' => '<p>hi</p>', 'to' => ['hidden-recipient@example.com'], 'cc' => [], 'bcc' => []]);

    expect(composerRecipientSuggestions())->not->toContain('hidden-recipient@example.com');
});

it('suggests the most recent correspondents first', function (): void {
    foreach (['aaron@older.example' => now()->subDays(3), 'zoe@newer.example' => now()->subHour()] as $address => $sentAt) {
        $email = Email::factory()->create([
            'workspace_id' => $this->user->current_workspace_id,
            'user_id' => $this->user->id,
            'connected_account_id' => $this->account->id,
            'status' => EmailStatus::SYNCED,
            'sent_at' => $sentAt,
        ]);
        EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => $address, 'role' => EmailParticipantRole::FROM]);
    }

    $suggestions = composerRecipientSuggestions();

    expect(array_search('zoe@newer.example', $suggestions, true))->toBeLessThan(array_search('aaron@older.example', $suggestions, true));
});

it('reads the suggestions and the people offered once when the composer loads', function (): void {
    $suggestionQueries = 0;
    $optionQueries = 0;

    DB::listen(function (QueryExecuted $query) use (&$suggestionQueries, &$optionQueries): void {
        $suggestionQueries += (int) str_contains($query->sql, 'recent_emails');
        $optionQueries += (int) (str_contains($query->sql, 'from "people"') && str_contains($query->sql, 'limit 300'));
    });

    $this->getJson($this->url)->assertOk();

    expect($suggestionQueries)->toBe(1)->and($optionQueries)->toBe(1);
});

it('keeps suggesting the member\'s correspondents when a teammate\'s private mail is newer', function (): void {
    $email = Email::factory()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'status' => EmailStatus::SYNCED,
        'sent_at' => now()->subDays(2),
    ]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'old-friend@client.example', 'role' => EmailParticipantRole::FROM]);

    $privateEmail = teammateSentEmail($this->user, EmailPrivacyTier::PRIVATE, 'secret@teammate.example', EmailParticipantRole::TO);

    collect(range(1, 1000))
        ->map(fn (int $index): array => [
            'id' => (string) Str::ulid(),
            'workspace_id' => $privateEmail->workspace_id,
            'user_id' => $privateEmail->user_id,
            'connected_account_id' => $privateEmail->connected_account_id,
            'rfc_message_id' => "<private-{$index}@teammate.example>",
            'provider_message_id' => "private-{$index}",
            'thread_id' => "private-thread-{$index}",
            'subject' => 'Private',
            'sent_at' => now()->subMinutes($index),
            'direction' => EmailDirection::INBOUND->value,
            'folder' => EmailFolder::Inbox->value,
            'privacy_tier' => EmailPrivacyTier::PRIVATE->value,
            'status' => EmailStatus::SYNCED->value,
            'created_at' => now(),
            'updated_at' => now(),
        ])
        ->chunk(250)
        ->each(fn (Collection $rows) => DB::table('emails')->insert($rows->values()->all()));

    expect(composerRecipientSuggestions())->toContain('old-friend@client.example')->not->toContain('secret@teammate.example');
});

it('suggests an address from a teammate\'s email only when the member may see who it went to', function (EmailPrivacyTier $tier, EmailParticipantRole $role, bool $isInternal, bool $isSuggested): void {
    teammateSentEmail($this->user, $tier, 'teammate-address@example.com', $role, $isInternal);

    expect(in_array('teammate-address@example.com', composerRecipientSuggestions(), true))->toBe($isSuggested);
})->with([
    'private mail' => [EmailPrivacyTier::PRIVATE, EmailParticipantRole::TO, false, false],
    'a hidden copy' => [EmailPrivacyTier::FULL, EmailParticipantRole::BCC, false, false],
    'internal mail' => [EmailPrivacyTier::FULL, EmailParticipantRole::TO, true, false],
    'mail the workspace may see' => [EmailPrivacyTier::METADATA_ONLY, EmailParticipantRole::TO, false, true],
]);

it('suggests no address from mail a teammate made private for the member', function (): void {
    $email = teammateSentEmail($this->user, EmailPrivacyTier::FULL, 'hidden-by-private-share@example.com', EmailParticipantRole::TO);

    EmailShare::factory()->tier(EmailPrivacyTier::PRIVATE)->create([
        'workspace_id' => $this->user->current_workspace_id,
        'email_id' => $email->id,
        'shared_by' => $email->user_id,
        'shared_with' => $this->user->id,
    ]);

    expect(composerRecipientSuggestions())->not->toContain('hidden-by-private-share@example.com');
});

it('suggests no protected address', function (): void {
    WorkspaceEmailBlocklist::factory()->protected()->email('vip@protected.example')->create(['workspace_id' => $this->user->current_workspace_id, 'created_by' => $this->user->id]);
    teammateSentEmail($this->user, EmailPrivacyTier::FULL, 'vip@protected.example', EmailParticipantRole::TO);

    expect(composerRecipientSuggestions())->not->toContain('vip@protected.example');
});

it('suggests the member\'s own private and hidden copy addresses', function (): void {
    $email = Email::factory()->create([
        'workspace_id' => $this->user->current_workspace_id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
        'status' => EmailStatus::SYNCED,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'is_internal' => false,
    ]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'own-private@example.com', 'role' => EmailParticipantRole::TO]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'own-bcc@example.com', 'role' => EmailParticipantRole::BCC]);

    expect(composerRecipientSuggestions())->toContain('own-private@example.com', 'own-bcc@example.com');
});

it('offers each company with the first address of each person at it, also past the first page of people', function (): void {
    $earlyCompany = Company::factory()->for($this->user->currentWorkspace)->create(['name' => 'Alpha']);
    $company = Company::factory()->for($this->user->currentWorkspace)->create(['name' => 'Zephyr']);

    People::factory()
        ->count(300)
        ->for($this->user->currentWorkspace)
        ->for($earlyCompany)
        ->sequence(fn (Sequence $sequence): array => ['name' => sprintf('A Person %03d', $sequence->index)])
        ->create();

    $people = People::factory()->count(2)->for($this->user->currentWorkspace)->for($company)->sequence(['name' => 'Zoe Late'], ['name' => 'Zack Later'])->create();
    $emailField = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->user->current_workspace_id)->where('entity_type', 'people')->where('code', 'emails')->sole();

    foreach ([['zoe@example.com', 'zoe.personal@example.com'], ['zack@example.com']] as $index => $addresses) {
        CustomAttributeValue::query()->create([
            'custom_attribute_id' => $emailField->id,
            'entity_type' => 'people',
            'entity_id' => $people[$index]->id,
            'tenant_id' => $this->user->current_workspace_id,
            'json_value' => $addresses,
        ]);
    }

    $option = composerRecipientOptions()->first(fn (array $option): bool => $option['type'] === 'company_team' && $option['label'] === 'Zephyr');

    expect($option['count'])->toBe(2)
        ->and($option['emails'])->toEqualCanonicalizing(['zoe@example.com', 'zack@example.com']);
});

it('offers people and companies with their own look', function (): void {
    $company = Company::factory()->for($this->user->currentWorkspace)->create(['name' => 'Northwind']);
    $person = People::factory()->for($this->user->currentWorkspace)->for($company)->create(['name' => 'Ada Lovelace', 'creator_id' => $this->user->getKey()]);
    composerPersonEmail($person, ['ada@northwind.test']);

    $options = composerRecipientOptions();

    expect($options->firstWhere('email', 'ada@northwind.test'))->toMatchArray([
        'type' => 'person',
        'label' => 'Ada Lovelace',
        'circular' => true,
        'avatarUrl' => null,
        'iconPath' => CrmEntity::People->iconPath(),
    ])->and($options->first(fn (array $option): bool => $option['type'] === 'company_team' && $option['label'] === 'Northwind'))->toMatchArray([
        'circular' => false,
        'iconPath' => CrmEntity::Company->iconPath(),
        'avatarUrl' => null,
    ]);
});

it('loads the photos of the people offered in one query', function (): void {
    Storage::fake('local');
    $people = People::factory(3)->for($this->user->currentWorkspace)->withAvatar()->create();
    $people->each(fn (People $person, int $index) => composerPersonEmail($person, ["person{$index}@example.test"]));
    $photo = $people->first()->getFilamentAvatarUrl();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $options = composerRecipientOptions();
    $mediaQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], '"media"'))->count();
    DB::disableQueryLog();

    expect($options->pluck('avatarUrl'))->toContain($photo)
        ->and($mediaQueries)->toBeLessThanOrEqual(1);
});
