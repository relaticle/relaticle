<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Http\Controllers\ComposerRecipientController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;

mutates(ComposerController::class, ComposerRecipientController::class);

const SUBJECT_FIELD = '#email-composer-subject';

const OPEN_COMPOSER = '[data-composer-window=open]';

beforeEach(function (): void {
    $this->withVite();

    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $this->owner->id,
        'workspace_id' => $this->workspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
});

function openNewEmail(int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs(test()->owner, '/app/'.test()->workspace->slug.'/email', $width, $height)
        ->click(byRole('button', 'Compose').' >> nth=0')
        ->assertVisible(byRole('dialog', 'New email'))
        ->assertVisible(SUBJECT_FIELD);
}

function toField(string $inside = OPEN_COMPOSER): string
{
    return "{$inside} >> ".byRole('combobox', 'To');
}

function personWithAddress(string $name, string $address): People
{
    $workspace = test()->workspace;
    $person = People::factory()->for($workspace)->create(['name' => $name, 'creator_id' => test()->owner->id]);
    $attribute = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->sole();
    $person->saveCustomAttributeValue($attribute, [$address], $workspace);

    return $person;
}

it('turns any typed email address into a recipient chip and keeps invalid text editable', function (): void {
    openNewEmail()
        ->fill(toField(), 'new.lead@globex.example')
        ->keys(toField(), 'Enter')
        ->assertVisible(byRole('button', 'Remove: new.lead@globex.example'))
        ->assertValue(toField(), '')
        ->fill(toField(), 'not-an-address')
        ->keys(toField(), 'Enter')
        ->assertValue(toField(), 'not-an-address')
        ->assertMissing(byRole('button', 'Remove: not-an-address'))
        ->assertNoJavaScriptErrors();
});

it('lists a CRM person once when they are also a recent correspondent', function (): void {
    personWithAddress('Dana Globex', 'dana@globex.example');
    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->mailbox->id,
        'status' => EmailStatus::SYNCED,
        'sent_at' => now()->subHour(),
    ]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'dana@globex.example', 'role' => EmailParticipantRole::FROM]);

    openNewEmail()
        ->fill(toField(), 'dana@globex')
        ->assertScript(visibleNamesOf('option', 'To'), ['Dana Globex dana@globex.example'])
        ->assertNoJavaScriptErrors();
});

it('opens the composer from a record emails tab addressed to the person with the caret on the subject', function (): void {
    $person = personWithAddress('Jane Customer', 'jane@acme-customer.example');

    visitAs($this->owner, "/app/{$this->workspace->slug}/people/{$person->getKey()}", 1440, 900)
        ->click('[role=tab]:has-text("Emails")')
        ->click(tabPanel('Emails', byRole('button', 'Compose').' >> nth=0'))
        ->assertVisible(OPEN_COMPOSER.' .ei-recipient-chip[title="Jane Customer · jane@acme-customer.example"]')
        ->assertVisible(SUBJECT_FIELD.':focus')
        ->click(OPEN_COMPOSER.' >> '.byRole('button', 'Close'))
        ->assertMissing(SUBJECT_FIELD)
        ->assertNoJavaScriptErrors();
});

it('closes the composer with escape and keeps the draft', function (): void {
    openNewEmail()
        ->fill(toField(), 'half-typed')
        ->keys(toField(), 'Escape')
        ->assertValue(toField(), '')
        ->assertVisible(SUBJECT_FIELD)
        ->fill(SUBJECT_FIELD, 'Escape keeps this draft')
        ->keys(SUBJECT_FIELD, 'Escape')
        ->assertMissing(SUBJECT_FIELD)
        ->assertSeeIn('[data-slot=email-lists]', 'Escape keeps this draft')
        ->assertNoJavaScriptErrors();

    expect(Email::query()->where('status', EmailStatus::DRAFT)->where('subject', 'Escape keeps this draft')->exists())->toBeTrue();
});

it('puts the caret on the recipient in a new email and on the message in an addressed draft', function (): void {
    $draft = Email::query()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->mailbox->id,
        'subject' => 'Addressed and titled',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::DRAFT,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);
    EmailParticipant::factory()->create(['email_id' => $draft->id, 'email_address' => 'jane@acme-customer.example', 'role' => EmailParticipantRole::TO]);

    openNewEmail()
        ->assertScript(focusedName(), 'To')
        ->keys(':focus', 'Escape')
        ->assertMissing(SUBJECT_FIELD)
        ->click('Addressed and titled')
        ->assertValue(SUBJECT_FIELD, 'Addressed and titled')
        ->assertScript(focusedName(), 'Message')
        ->assertNoJavaScriptErrors();
});

it('keeps mass sending in reach on a phone and picks its recipients in a step of their own', function (): void {
    $recipients = byRole('combobox', 'Add recipients');

    openNewEmail(393, 852)
        ->assertMissing(OPEN_COMPOSER.' >> '.byRole('button', 'Exit full screen'))
        ->click(byRole('switch', 'Mass sending'))
        ->assertVisible(byRole('dialog', 'New mass email'))
        ->assertMissing($recipients)
        ->assertScript("document.querySelector('".OPEN_COMPOSER." [role=textbox][aria-label=Message]').getBoundingClientRect().width >= 300", true)
        ->click(byRole('button', 'Add recipients'))
        ->assertVisible($recipients)
        ->assertScript("(() => { const { width, height } = document.querySelector('".OPEN_COMPOSER." aside').getBoundingClientRect(); return [width === innerWidth, height === innerHeight]; })()", [true, true])
        ->click(byRole('button', 'Back'))
        ->assertMissing($recipients)
        ->assertVisible(SUBJECT_FIELD)
        ->assertNoJavaScriptErrors();
});

it('keeps a minimized email open from page to page on a phone', function (): void {
    openNewEmail(393, 852)
        ->fill(SUBJECT_FIELD, 'Half-written plan')
        ->click(byRole('button', 'Minimize'))
        ->assertVisible('[data-composer-window=minimized]')
        ->click('[data-slot=bottom-tabs] >> '.byRole('link', 'Tasks'))
        ->assertPathIs("/app/{$this->workspace->slug}/tasks")
        ->click('[data-composer-window=minimized] >> text="Half-written plan"')
        ->assertValue(SUBJECT_FIELD, 'Half-written plan')
        ->assertVisible(OPEN_COMPOSER)
        ->assertNoJavaScriptErrors();
});

it('adds mass send recipients from the search without a script error', function (): void {
    personWithAddress('Dana Globex', 'dana@globex.example');
    personWithAddress('Dara Initech', 'dara@initech.example');
    $recipients = byRole('combobox', 'Add recipients');

    openNewEmail()
        ->click(byRole('switch', 'Mass sending'))
        ->fill($recipients, 'dana@globex')
        ->click(byRole('option', 'Dana Globex dana@globex.example'))
        ->assertVisible(byRole('button', 'Send emails (1)'))
        ->fill($recipients, 'dara@initech')
        ->click(byRole('option', 'Dara Initech dara@initech.example'))
        ->assertVisible(byRole('button', 'Send emails (2)'))
        ->assertSeeIn(OPEN_COMPOSER.' aside', 'dana@globex.example')
        ->assertSeeIn(OPEN_COMPOSER.' aside', 'dara@initech.example')
        ->assertNoJavaScriptErrors();
});

it('fits a shrunk composer onto a phone screen with every field on it', function (): void {
    openNewEmail()
        ->click(byRole('button', 'Exit full screen'))
        ->assertVisible(byRole('button', 'Full screen'))
        ->resize(393, 852)
        ->wait(0.5)
        ->assertScript("[...document.querySelectorAll('".OPEN_COMPOSER.' :is([role=combobox], [role=textbox], '.SUBJECT_FIELD.")')].map((field) => { const { left, right } = field.getBoundingClientRect(); return left >= 0 && right <= innerWidth; })", [true, true, true])
        ->assertNoJavaScriptErrors();
});

it('sets composer fields at 16px on a touch screen so iOS does not zoom into them', function (): void {
    $this->actingAs($this->owner);

    $this->visit("/app/{$this->workspace->slug}/email")->on()->mobile()
        ->click(byRole('button', 'Compose').' >> nth=0')
        ->assertVisible(SUBJECT_FIELD)
        ->assertScript("[...document.querySelectorAll('".OPEN_COMPOSER.' :is([role=combobox], [role=textbox], '.SUBJECT_FIELD.")')].map((field) => getComputedStyle(field).fontSize)", ['16px', '16px', '16px'])
        ->assertNoJavaScriptErrors();
});

it('keeps the recipient suggestions under the field while a forwarded email scrolls', function (): void {
    $email = Email::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->mailbox->id,
        'status' => EmailStatus::SYNCED,
        'sent_at' => now()->subHour(),
        'privacy_tier' => EmailPrivacyTier::FULL,
    ]);
    EmailParticipant::factory()->create(['email_id' => $email->id, 'email_address' => 'dana@globex.example', 'role' => EmailParticipantRole::FROM]);
    EmailBody::factory()->create(['email_id' => $email->id, 'body_html' => str_repeat('<p>The renewal covers every site in the region.</p>', 60)]);
    $requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($requester, ['role' => 'member']);
    EmailAccessRequest::factory()->pending()->create(['owner_id' => $this->owner->id, 'requester_id' => $requester->id, 'email_id' => $email->id]);

    $reader = '[data-slot=email-reader]';
    $place = "(() => {
        const field = document.querySelector('{$reader} [role=combobox]').getBoundingClientRect();
        const list = [...document.querySelectorAll('[role=listbox]')].find((listbox) => listbox.checkVisibility()).getBoundingClientRect();

        return { field: Math.round(field.top), gap: Math.round(list.top - field.bottom) };
    })()";

    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/workspace/email/access-requests", 393, 852)
        ->click(byRole('button', 'Review email'))
        ->click("{$reader} >> ".byRole('button', 'Forward'))
        ->fill(toField($reader), 'dana')
        ->assertVisible(byRole('option', 'dana@globex.example'))
        ->wait(1.5);
    $typed = $page->script($place);

    $page->script("(() => { for (const box of document.querySelectorAll('{$reader} .ei-reader-scroll, [data-email-scroll-region]')) box.scrollBy({ top: -60, behavior: 'instant' }); })()");
    $page->wait(0.3);
    $scrolled = $page->script($place);

    expect($typed['gap'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(8)
        ->and($scrolled['field'])->not->toBe($typed['field'])
        ->and($scrolled['gap'])->toBe($typed['gap']);
    $page->assertNoJavaScriptErrors();
});

it('starts the message from a click anywhere below the text of the composer window', function (): void {
    $page = openNewEmail()->assertScript(focusedName(), 'To');
    $send = boxOf($page, byRole('button', 'Send email'));

    $page->page()->locator('html')->click(['position' => ['x' => 720, 'y' => $send['y'] - 40], 'force' => true]);
    $page->assertScript(focusedName(), 'Message')->assertNoJavaScriptErrors();
});
