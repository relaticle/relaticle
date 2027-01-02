<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;

mutates(EmailComposer::class);

it('turns any typed email address into a recipient chip and keeps invalid text editable', function (string $theme): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));

    $page = loginViaBrowser($user, $theme)
        ->assertPathIs("/app/{$workspace->slug}")
        ->navigate("/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->type('[aria-controls="to-suggestions"]', 'new.lead@globex.example')
        ->keys('[aria-controls="to-suggestions"]', ['Enter'])
        ->assertSee('new.lead@globex.example')
        ->type('[aria-controls="to-suggestions"]', 'not-an-address')
        ->keys('[aria-controls="to-suggestions"]', ['Enter'])
        ->assertValue('[aria-controls="to-suggestions"]', 'not-an-address')
        ->assertNoJavaScriptErrors();

    $page->screenshot(filename: "composer-recipients-{$theme}");
})->with(['inLightMode', 'inDarkMode']);

it('lists a CRM person once when they are also a recent correspondent', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));

    $person = People::factory()->for($workspace)->create(['name' => 'Dana Globex', 'creator_id' => $user->id]);
    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();
    $person->saveCustomAttributeValue($emailsField, ['dana@globex.example'], $workspace);

    $email = Email::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'status' => EmailStatus::SYNCED,
        'sent_at' => now()->subHour(),
    ]);
    EmailParticipant::factory()->create([
        'email_id' => $email->id,
        'email_address' => 'dana@globex.example',
        'role' => EmailParticipantRole::FROM,
    ]);

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->type('[aria-controls="to-suggestions"]', 'dana@globex')
        ->assertScript('Array.from(document.querySelectorAll("[role=option]")).filter((option) => option.offsetParent !== null && option.textContent.includes("dana@globex.example")).length', 1)
        ->assertNoJavaScriptErrors();
});

it('opens the composer from a record emails tab addressed to the person with the caret on the subject', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));

    $person = People::factory()->for($workspace)->create(['name' => 'Jane Customer', 'creator_id' => $user->id]);
    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();
    $person->saveCustomAttributeValue($emailsField, ['jane@acme-customer.example'], $workspace);

    $floatingComposer = 'Livewire.all().map((component) => Livewire.find(component.id)).find((component) => component.get("dock") === "floating")';

    visitAs($user, "/app/{$workspace->slug}/people/{$person->getKey()}")
        ->click('[role="tab"]:has-text("Emails")')
        ->click('button[x-tooltip][wire\\:click*="composer:open"]')
        ->waitForText(__('filament/emails/composer.title'))
        ->assertScript("{$floatingComposer}.get('to')[0]", 'jane@acme-customer.example')
        ->assertScript('document.activeElement.id', 'email-composer-subject')
        ->assertScript("{$floatingComposer}.get('linkRecordId')", (string) $person->getKey())
        ->click('button[wire\\:click="close"]')
        ->assertMissing('#email-composer-subject')
        ->assertNoJavaScriptErrors();
});

it('opens a saved draft from a click on its drafts table row', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
    Email::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'subject' => 'Half-written pitch',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::DRAFT,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click('Half-written pitch')
        ->assertVisible('#email-composer-subject')
        ->assertValue('#email-composer-subject', 'Half-written pitch')
        ->assertNoJavaScriptErrors();
});

it('closes the composer with escape and keeps the draft', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->type('[aria-controls="to-suggestions"]', 'half-typed')
        ->keys('[aria-controls="to-suggestions"]', ['Escape'])
        ->assertValue('[aria-controls="to-suggestions"]', '')
        ->assertVisible('#email-composer-subject')
        ->type('#email-composer-subject', 'Escape keeps this draft')
        ->keys('#email-composer-subject', ['Escape'])
        ->assertMissing('#email-composer-subject')
        ->waitForText('Escape keeps this draft')
        ->assertNoJavaScriptErrors();

    expect(Email::query()->where('status', EmailStatus::DRAFT)->where('subject', 'Escape keeps this draft')->exists())->toBeTrue();
});

it('puts the caret on the recipient in a new email and on the message in an addressed draft', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
    $draft = Email::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'subject' => 'Addressed and titled',
        'direction' => EmailDirection::OUTBOUND,
        'status' => EmailStatus::DRAFT,
        'privacy_tier' => EmailPrivacyTier::PRIVATE,
        'creation_source' => EmailCreationSource::COMPOSE,
    ]);
    EmailParticipant::factory()->create([
        'email_id' => $draft->id,
        'email_address' => 'jane@acme-customer.example',
        'role' => EmailParticipantRole::TO,
    ]);

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->assertScript('document.activeElement.closest("[data-composer-to]") !== null', true)
        ->keys('[aria-controls="to-suggestions"]', ['Escape'])
        ->assertMissing('#email-composer-subject')
        ->click('Addressed and titled')
        ->assertValue('#email-composer-subject', 'Addressed and titled')
        ->assertScript('document.activeElement.closest(".email-composer-body-ctn") !== null', true)
        ->assertNoJavaScriptErrors();
});

function connectSendingMailbox(User $user): void
{
    ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $user->currentWorkspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
}

it('keeps mass sending in reach on a phone by leaving the composer full screen', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    visitAs($user, "/app/{$workspace->slug}/email", 393, 852)
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->assertVisible('#composer-mass-send-toggle')
        ->assertMissing('[aria-label="'.__('filament/emails/composer.actions.shrink').'"]')
        ->assertNoJavaScriptErrors();
});

it('picks mass send recipients in a step of their own on a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    visitAs($user, "/app/{$workspace->slug}/email", 393, 852)
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->click('label[for="composer-mass-send-toggle"]')
        ->waitForText(__('filament/emails/composer.title_mass_send'))
        ->assertMissing('aside input[type="text"]')
        ->assertScript("document.querySelector('.email-composer-body-ctn').getBoundingClientRect().width >= 300", true)
        ->click('[data-composer-window] .ei-composer-fields button:has-text("'.__('filament/emails/composer.mass_send.add_recipients').'")')
        ->assertVisible('aside input[type="text"]')
        ->assertScript("(() => { const step = document.querySelector('aside').getBoundingClientRect(); return step.width === innerWidth && step.height === innerHeight; })()", true)
        ->click('aside button[aria-label="'.__('filament/panel.tables.views.back').'"]')
        ->assertMissing('aside input[type="text"]')
        ->assertVisible('#email-composer-subject')
        ->assertNoJavaScriptErrors();
});

it('keeps a minimized email open from page to page on a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    visitAs($user, "/app/{$workspace->slug}/email", 393, 852)
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->type('#email-composer-subject', 'Half-written plan')
        ->click('[data-composer-window] button[aria-label="'.__('filament/emails/composer.actions.minimize').'"]')
        ->assertVisible('[data-composer-window="minimized"]')
        ->click('.fi-bottom-nav-item[data-tab="tasks"]')
        ->assertPathIs("/app/{$workspace->slug}/tasks")
        ->click('[data-composer-window="minimized"] .ei-composer-title')
        ->assertValue('#email-composer-subject', 'Half-written plan')
        ->assertNoJavaScriptErrors();
});

it('adds mass send recipients from the search without a script error', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    foreach (['Dana Globex' => 'dana@globex.example', 'Dara Initech' => 'dara@initech.example'] as $name => $address) {
        $person = People::factory()->for($workspace)->create(['name' => $name, 'creator_id' => $user->id]);
        $person->saveCustomAttributeValue($emailsField, [$address], $workspace);
    }

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->click('label[for="composer-mass-send-toggle"]')
        ->waitForText(__('filament/emails/composer.title_mass_send'))
        ->type('aside input[type="text"]', 'dana@globex')
        ->click('aside ul.absolute > li > button')
        ->waitForText(__('filament/emails/composer.mass_send.send_button', ['count' => 1]))
        ->type('aside input[type="text"]', 'dara@initech')
        ->click('aside ul.absolute > li > button')
        ->waitForText(__('filament/emails/composer.mass_send.send_button', ['count' => 2]))
        ->assertSee('dana@globex.example')
        ->assertSee('dara@initech.example')
        ->assertNoJavaScriptErrors();
});

it('fits a shrunk composer onto a phone screen with every field on it', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    visitAs($user, "/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->click('[aria-label="'.__('filament/emails/composer.actions.shrink').'"]')
        ->assertVisible('[aria-label="'.__('filament/emails/composer.actions.expand').'"]')
        ->resize(393, 852)
        ->wait(0.5)
        ->assertScript("(() => { const field = document.querySelector('[aria-controls=\"to-suggestions\"]').getBoundingClientRect(); return field.left >= 0 && field.right <= innerWidth; })()", true)
        ->assertNoJavaScriptErrors();
});

it('sets composer fields at 16px on a touch screen so iOS does not zoom into them', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    $this->visit('/app/login')->on()->mobile()
        ->type('[id="form.email"]', $user->email)
        ->click('button[type="submit"]')
        ->assertVisible('[id="form.password"]')
        ->assertScript(asyncAlpineComponentsLoaded())
        ->type('[id="form.password"]', 'password')
        ->click('button[type="submit"]')
        ->assertPathIs("/app/{$workspace->slug}")
        ->navigate("/app/{$workspace->slug}/email")
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->assertScript("getComputedStyle(document.querySelector('[aria-controls=\"to-suggestions\"]')).fontSize", '16px')
        ->assertScript("getComputedStyle(document.querySelector('[contenteditable=\"true\"]')).fontSize", '16px')
        ->assertNoJavaScriptErrors();
});

it('keeps the recipient suggestions under the field while a forwarded email scrolls', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $user->id,
        'workspace_id' => $workspace->id,
        'email_address' => 'olivia@acme.example',
        'sync_cursor' => 'history-done',
        'last_synced_at' => now(),
    ]));
    $email = Email::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'connected_account_id' => $account->id,
        'status' => EmailStatus::SYNCED,
        'sent_at' => now()->subHour(),
        'privacy_tier' => EmailPrivacyTier::FULL,
    ]);
    EmailParticipant::factory()->create([
        'email_id' => $email->id,
        'email_address' => 'dana@globex.example',
        'role' => EmailParticipantRole::FROM,
    ]);
    $requester = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($requester, ['role' => 'member']);
    EmailAccessRequest::factory()->pending()->create([
        'owner_id' => $user->id,
        'requester_id' => $requester->id,
        'email_id' => $email->id,
    ]);

    $suggestionsUnderField = '(() => { const field = document.querySelector(".fi-email-reader-panel [role=combobox]").getBoundingClientRect(); const list = [...document.querySelectorAll("[role=listbox]")].find((listbox) => listbox.checkVisibility()).getBoundingClientRect(); return Math.round(list.top - field.bottom); })()';

    $page = visitAs($user, "/app/{$workspace->slug}/workspace/email/access-requests", 393, 852)
        ->click('button[wire\\:click*="openEmail"]')
        ->assertVisible('.fi-email-reader-panel')
        ->click('.fi-email-reader-panel button[aria-label="'.__('filament/pages/email-inbox.reply_forward.modal_headings.forward').'"]')
        ->type('.fi-email-reader-panel [role="combobox"]', 'dana')
        ->assertScript($suggestionsUnderField, 6);

    $page->script('(() => { const region = document.querySelector("[data-email-scroll-region]"); region.scrollTo({ top: region.scrollHeight, behavior: "instant" }); })()');

    $page->wait(0.3)
        ->assertScript($suggestionsUnderField, 6)
        ->assertNoJavaScriptErrors();
});

it('lets the writing area fill the composer window so a click anywhere below the text starts typing', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    connectSendingMailbox($user);

    visitAs($user, "/app/{$workspace->slug}/email", 1440, 900)
        ->click(__('filament/concerns/email-compose.actions.compose.label'))
        ->waitForText(__('filament/emails/composer.title'))
        ->assertScript('(() => { const body = document.querySelector(".email-composer-body").getBoundingClientRect(); const editor = document.querySelector(".email-composer-body .ProseMirror").getBoundingClientRect(); return body.bottom - editor.bottom < 24; })()', true)
        ->assertNoJavaScriptErrors();
});
