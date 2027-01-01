<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Presenters\RecordTableProps;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SaveMailboxSharingTier;
use Relaticle\EmailIntegration\Actions\SendComposedBatch;
use Relaticle\EmailIntegration\Actions\SendEmailBatchAction;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerDraftController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\RecordMassSendController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBatch;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;
use Relaticle\EmailIntegration\Services\MassSendRecipientResolver;
use Relaticle\EmailIntegration\Services\OpenMassSendComposer;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;

mutates(
    RecordMassSendController::class,
    RecordTableProps::class,
    ComposerController::class,
    ComposerDraftController::class,
    ComposerSendController::class,
    SendComposedBatch::class,
    DeleteEmailDraftAction::class,
    SendEmailBatchAction::class,
    MassSendRecipientResolver::class,
    OpenMassSendComposer::class,
    PersonRecipientFormatter::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'email_address' => 'sender@example.com',
        'display_name' => 'Test Sender',
    ]));
});

function massRecipientPayload(People $person, string $email): array
{
    return [[
        'personId' => (string) $person->getKey(),
        'email' => $email,
        'name' => (string) $person->name,
    ]];
}

function setPersonEmail(People $person, string $emailAddress): void
{
    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $person->workspace_id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $person->saveCustomAttributeValue($emailsField, [$emailAddress], $person->workspace);
}

function massComposer(string $path, array $draft): TestResponse
{
    return test()->post('/app/'.test()->workspace->slug."/frame/composer{$path}", ['draft' => json_encode($draft), 'fileCount' => 0], ['Accept' => 'application/json']);
}

function sendMass(array $recipients, string $subject = 'Hello', string $bodyHtml = '<p>Hi</p>', array $values = []): TestResponse
{
    return massComposer('/emails', ['accountId' => (string) test()->account->getKey(), 'isMassSend' => true, 'massRecipients' => $recipients, 'subject' => $subject, 'bodyHtml' => $bodyHtml, ...$values]);
}

function namedPerson(string $name, ?string $email = null, ?Company $company = null): People
{
    $person = People::create([
        'workspace_id' => test()->workspace->id,
        'name' => $name,
        'company_id' => $company?->id,
        'creator_id' => test()->user->id,
    ]);

    if ($email !== null) {
        setPersonEmail($person, $email);
    }

    return $person;
}

function massSendPerson(): People
{
    return namedPerson('Person', 'person@example.com');
}

it('offers mass send on the people list only while email is on and a mailbox can send', function (string $case, bool $isOffered): void {
    match ($case) {
        'email off' => Feature::deactivate(EmailIntegration::class),
        'no mailbox can send' => $this->account->update(['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]),
        default => null,
    };

    $this->get(route('app.people.index', $this->workspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('bulk', fn (Collection $actions): bool => $actions->pluck('name')->contains('massSend') === $isOffered));

    $person = namedPerson('Person', 'person@example.com');
    $this->postJson(route('app.records.mass-send.store', ['workspace' => $this->workspace, 'records' => 'people']), ['ids' => [$person->id]])
        ->assertStatus($isOffered ? 200 : 403);
})->with([
    'with a sending mailbox' => ['sending', true],
    'not while email is off' => ['email off', false],
    'not when no mailbox can send' => ['no mailbox can send', false],
]);

it('says who was skipped or that nobody can be written to when mass send opens', function (string $records, string $case, ?string $title, int $recipients): void {
    $company = Company::create(['workspace_id' => $this->workspace->id, 'name' => 'Acme Corp', 'creator_id' => $this->user->id]);
    $withEmail = namedPerson('Has Email', 'has@example.com', $company);
    $withoutEmail = namedPerson('No Email', null, $company);
    $ids = match ($records) {
        'companies' => [$company->id],
        default => $case === 'nobody' ? [$withoutEmail->id] : [$withEmail->id, $withoutEmail->id],
    };

    $answer = $this->postJson(route('app.records.mass-send.store', ['workspace' => $this->workspace, 'records' => $records]), ['ids' => $ids])
        ->assertOk()
        ->assertJsonPath('notice.title', $title);

    expect(count($answer->json('draft.recipients') ?? []))->toBe($recipients)
        ->and(EmailBatch::count())->toBe(0);
})->with([
    'people, some without email' => ['people', 'some', 'Some recipients skipped', 1],
    'people, none with email' => ['people', 'nobody', 'No valid recipients', 0],
    'a company, some people without email' => ['companies', 'some', 'Some recipients skipped', 1],
]);

it('writes the address when a person name looks like an empty json array', function (): void {
    $person = namedPerson('[""]', 'broken-name@example.com');

    $result = resolve(MassSendRecipientResolver::class)->resolveFromPeople(new EloquentCollection([$person]));

    expect($result->recipients)->toHaveCount(1)
        ->and($result->recipients[0]['email'])->toBe('broken-name@example.com');

    $this->postJson(route('app.records.mass-send.store', ['workspace' => $this->workspace, 'records' => 'people']), ['ids' => [$person->id]])
        ->assertOk()
        ->assertJsonPath('draft.recipients.0.name', 'broken-name@example.com');
});

it('creates an EmailBatch and persists one Email row per recipient', function (): void {
    $people = collect(range(1, 3))->map(fn (int $i): People => namedPerson("Person {$i}", "person{$i}@example.com"));
    $recipients = $people->flatMap(fn (People $person, int $index): array => massRecipientPayload($person, 'person'.($index + 1).'@example.com'))->all();

    sendMass($recipients, 'Hello everyone', '<p>Mass email body</p>')->assertOk()->assertJsonPath('isSent', true);

    $batch = EmailBatch::where('workspace_id', $this->workspace->id)->sole();
    expect($batch->total_recipients)->toBe(3)
        ->and($batch->status->value)->toBe('queued')
        ->and(Email::where('batch_id', $batch->id)->where('status', EmailStatus::QUEUED)->count())->toBe(3);
});

it('stamps mass-send emails with the sender sharing default', function (EmailPrivacyTier $tier): void {
    $this->account->forceFill(['sharing_tier' => $tier])->save();
    $this->workspace->update(['default_email_sharing_tier' => EmailPrivacyTier::SUBJECT]);

    sendMass(massRecipientPayload(massSendPerson(), 'person@example.com'))->assertOk();

    expect(Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->sole()->privacy_tier)->toBe($tier);
})->with([
    'private' => EmailPrivacyTier::PRIVATE,
    'metadata-only' => EmailPrivacyTier::METADATA_ONLY,
]);

it('stamps a batch queued through the action with the sender sharing default', function (EmailPrivacyTier $tier): void {
    $this->account->forceFill(['sharing_tier' => $tier])->save();
    $this->workspace->update(['default_email_sharing_tier' => EmailPrivacyTier::SUBJECT]);

    resolve(SendEmailBatchAction::class)->execute(
        user: $this->user,
        recipients: [['person' => massSendPerson(), 'email' => 'person@example.com']],
        payload: [
            'connected_account_id' => $this->account->id,
            'subject' => 'Hello',
            'body_html' => '<p>Hi</p>',
        ],
    );

    expect(Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->sole()->privacy_tier)->toBe($tier);
})->with([
    'private' => EmailPrivacyTier::PRIVATE,
    'metadata-only' => EmailPrivacyTier::METADATA_ONLY,
]);

it('keeps a mass send on its mailbox level when the owner lowers it later', function (string $through): void {
    $this->account->forceFill(['sharing_tier' => EmailPrivacyTier::FULL])->save();
    $person = massSendPerson();

    if ($through === 'action') {
        resolve(SendEmailBatchAction::class)->execute(
            user: $this->user,
            recipients: [['person' => $person, 'email' => 'person@example.com']],
            payload: ['connected_account_id' => $this->account->id, 'subject' => 'Hello', 'body_html' => '<p>Hi</p>'],
        );
    } else {
        sendMass(massRecipientPayload($person, 'person@example.com'))->assertOk();
    }

    resolve(SaveMailboxSharingTier::class)->execute($this->user, $this->account->fresh(), EmailPrivacyTier::PRIVATE);

    $sent = Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->sole();

    expect($sent->privacy_tier)->toBe(EmailPrivacyTier::PRIVATE)
        ->and($sent->privacy_tier_customized)->toBeFalse();
})->with(['action', 'composer']);

it('queues a person whose email is only in the custom attribute with no prior correspondence', function (): void {
    $person = namedPerson('Never Emailed', 'never@example.com');

    sendMass(massRecipientPayload($person, 'never@example.com'))->assertOk();

    $batch = EmailBatch::where('workspace_id', $this->workspace->id)->firstOrFail();
    expect($batch->total_recipients)->toBe(1);

    $this->assertDatabaseHas('email_participants', [
        'email_id' => Email::where('batch_id', $batch->id)->firstOrFail()->getKey(),
        'email_address' => 'never@example.com',
        'role' => 'to',
    ]);
});

it('sends a personalized subject as plain text when no template is saved', function (): void {
    $person = namedPerson('Smith & Sons', 'smith@example.com');

    sendMass(massRecipientPayload($person, 'smith@example.com'), 'Hello {name}', '<p>Hi {name}</p>')->assertOk();

    $email = Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->sole();

    expect($email->subject)->toBe('Hello Smith & Sons')
        ->and($email->body->body_html)->toBe('<p>Hi Smith &amp; Sons</p>');
});

it('applies template variables per recipient', function (): void {
    $alice = namedPerson('Alice', 'alice@example.com');
    $bob = namedPerson('Bob', 'bob@example.com');

    sendMass([...massRecipientPayload($alice, 'alice@example.com'), ...massRecipientPayload($bob, 'bob@example.com')], 'Hi {name}', '<p>Hello {name}!</p>')->assertOk();

    expect(Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->pluck('subject')->sort()->values()->all())->toBe(['Hi Alice', 'Hi Bob']);
});

it('tells the user when a mass send would pass the outbox cap and queues nothing', function (): void {
    config(['email-integration.outbox.max_queued_per_user' => 1]);

    $alice = namedPerson('Alice', 'alice@example.com');
    $bob = namedPerson('Bob', 'bob@example.com');

    sendMass([...massRecipientPayload($alice, 'alice@example.com'), ...massRecipientPayload($bob, 'bob@example.com')], 'Over the cap')
        ->assertOk()
        ->assertJsonPath('isSent', false)
        ->assertJsonPath('notice.title', __('filament/emails/composer.notifications.outbox_full.title'));

    expect(EmailBatch::query()->where('workspace_id', $this->workspace->id)->exists())->toBeFalse()
        ->and(Email::query()->where('subject', 'Over the cap')->exists())->toBeFalse();
});

it('sends one email to everyone in To when mass sending is off', function (): void {
    namedPerson('Alice', 'alice@example.com');
    namedPerson('Bob', 'bob@example.com');

    massComposer('/emails', ['accountId' => (string) $this->account->getKey(), 'to' => ['alice@example.com', 'bob@example.com'], 'subject' => 'One email', 'bodyHtml' => '<p>Hello both</p>'])->assertOk();

    expect(EmailBatch::count())->toBe(0)
        ->and(Email::where('subject', 'One email')->count())->toBe(1);
});

it('expands signatures and resolves merge tags per recipient on mass send', function (): void {
    $signature = EmailSignature::withoutEvents(fn () => EmailSignature::factory()->create([
        'connected_account_id' => $this->account->id,
        'content_html' => '<p>Best regards</p>',
        'is_default' => true,
    ]));

    $alice = namedPerson('Alice', 'alice@example.com');
    $bob = namedPerson('Bob', 'bob@example.com');

    $bodyHtml = resolve(EmailTemplateRenderService::class)->applySignatureBlock('<p>Hello {name}</p>', $signature);

    sendMass([...massRecipientPayload($alice, 'alice@example.com'), ...massRecipientPayload($bob, 'bob@example.com')], 'Hi {name}', $bodyHtml, ['signatureId' => (string) $signature->getKey()])->assertOk();

    $emails = Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->with('body')->get();
    $aliceEmail = $emails->first(fn (Email $email): bool => $email->subject === 'Hi Alice');
    $bobEmail = $emails->first(fn (Email $email): bool => $email->subject === 'Hi Bob');

    expect($emails)->toHaveCount(2)
        ->and($aliceEmail->body->body_html)->toContain('Hello Alice')->toContain('Best regards')->not->toContain('data-id="signature"')
        ->and($bobEmail->body->body_html)->toContain('Hello Bob')->toContain('Best regards');
});

it('resolves merge tag nodes per recipient on mass send', function (): void {
    $person = namedPerson('Alice', 'alice@example.com');

    sendMass(massRecipientPayload($person, 'alice@example.com'), 'Hi {name}', '<p>Hello <span data-type="mergeTag" data-id="name">Full name</span></p>')->assertOk();

    $email = Email::query()->where('creation_source', EmailCreationSource::MASS_SEND)->sole();

    expect($email->subject)->toBe('Hi Alice')
        ->and($email->body->body_html)->toContain('Alice')
        ->and($email->body->body_html)->not->toContain('data-type="mergeTag"');
});

it('ignores a tampered mass recipient email and sends to the CRM address', function (): void {
    $person = namedPerson('Trusted Person', 'real@example.com');

    sendMass([['personId' => (string) $person->getKey(), 'email' => 'attacker@evil.com', 'name' => 'Trusted Person']], 'Tampered address')->assertOk();

    $email = Email::query()->where('subject', 'Tampered address')->sole();

    $this->assertDatabaseHas('email_participants', ['email_id' => $email->getKey(), 'email_address' => 'real@example.com', 'role' => 'to']);
    $this->assertDatabaseMissing('email_participants', ['email_id' => $email->getKey(), 'email_address' => 'attacker@evil.com']);
});

it('sends nothing to a person of another workspace named as a mass recipient', function (): void {
    $elsewhere = User::factory()->withWorkspace()->create();
    $stranger = People::create(['workspace_id' => $elsewhere->current_workspace_id, 'name' => 'Stranger', 'creator_id' => $elsewhere->id]);
    setPersonEmail($stranger, 'stranger@example.com');

    sendMass(massRecipientPayload($stranger, 'stranger@example.com'), 'Not yours');

    $this->assertDatabaseMissing('email_participants', ['email_address' => 'stranger@example.com']);
});

it('saves a mass send draft and reopens it with its recipients', function (): void {
    $person = namedPerson('Alice', 'alice@example.com');

    massComposer('/drafts', ['accountId' => (string) $this->account->getKey(), 'isMassSend' => true, 'massRecipients' => massRecipientPayload($person, 'alice@example.com'), 'subject' => 'Mass draft'])
        ->assertOk()
        ->assertJsonPath('notices.0.title', __('filament/emails/composer.notifications.draft_saved.title'));

    $draft = Email::query()->where('status', EmailStatus::DRAFT)->where('subject', 'Mass draft')->sole();
    expect($draft->creation_source)->toBe(EmailCreationSource::MASS_SEND);

    $reopened = massComposer('', ['draftId' => (string) $draft->id])->assertOk()->json('draft');

    expect($reopened)
        ->isMassSend->toBeTrue()
        ->subject->toBe('Mass draft')
        ->and($reopened['massRecipients'])->toHaveCount(1)
        ->and($reopened['massRecipients'][0]['email'])->toBe('alice@example.com');
});

it('deletes a reopened mass send draft after a successful send', function (): void {
    $person = namedPerson('Alice', 'alice@example.com');

    massComposer('/drafts', ['accountId' => (string) $this->account->getKey(), 'isMassSend' => true, 'massRecipients' => massRecipientPayload($person, 'alice@example.com'), 'subject' => 'Mass draft', 'bodyHtml' => '<p>Hi</p>'])->assertOk();
    $draft = Email::query()->where('status', EmailStatus::DRAFT)->where('subject', 'Mass draft')->sole();

    massComposer('/emails', massComposer('', ['draftId' => (string) $draft->id])->json('draft'))->assertOk()->assertJsonPath('isSent', true);

    expect(Email::query()->withTrashed()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(EmailBatch::where('workspace_id', $this->workspace->id)->count())->toBe(1);
});

it('queues an email at the level of the mailbox the sender switched to', function (): void {
    $second = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'sharing_tier' => EmailPrivacyTier::FULL,
    ]));

    massComposer('/emails', ['accountId' => (string) $second->getKey(), 'to' => ['person@example.com'], 'subject' => 'Hello', 'bodyHtml' => '<p>Hi</p>'])->assertOk();

    $queued = Email::query()->where('status', EmailStatus::QUEUED)->sole();

    expect($queued->connected_account_id)->toBe($second->getKey())
        ->and($queued->privacy_tier)->toBe(EmailPrivacyTier::FULL)
        ->and($queued->privacy_tier_customized)->toBeFalse();
});
