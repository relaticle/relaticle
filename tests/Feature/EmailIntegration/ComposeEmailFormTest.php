<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Presenters\RecordPageProps;
use App\Web\Records\ViewModels\RecordPageViewModel;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\ComposeRecordRecipientResolver;

mutates(RecordPageViewModel::class, RecordPageProps::class, ComposeRecordRecipientResolver::class, ComposerController::class);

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

    $this->person = People::create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Jane Doe',
        'creator_id' => $this->user->id,
    ]);

    $this->page = route('app.people.view', ['workspace' => $this->workspace, 'record' => $this->person]);
});

it('starts an email on a person page with the first address of the person and a link to the person', function (): void {
    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $this->person->saveCustomAttributeValue($emailsField, ['jane@acme-customer.com', 'other@acme-customer.com'], $this->workspace);

    $start = $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('emailStart', ['to' => ['jane@acme-customer.com'], 'linkRecordType' => People::class, 'linkRecordId' => (string) $this->person->getKey()]))
        ->inertiaProps('emailStart');

    $this->postJson(route('app.frame.composer.store', $this->workspace), ['draft' => json_encode($start)])
        ->assertOk()
        ->assertJsonPath('draft.to', ['jane@acme-customer.com'])
        ->assertJsonPath('draft.linkRecordType', People::class)
        ->assertJsonPath('draft.linkRecordId', (string) $this->person->getKey());
});

it('starts an email with nobody to write to on the page of a person without an address', function (): void {
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('emailStart', ['to' => [], 'linkRecordType' => People::class, 'linkRecordId' => (string) $this->person->getKey()]));
});

it('offers to write an email while a mailbox is connected, even one that may not send', function (array $values): void {
    $this->account->update($values);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('compose', ['settingsUrl' => null]));
})->with([
    'a mailbox that may only read' => [['capabilities' => ['email' => true, 'send' => false, 'calendar' => false]]],
    'a mailbox with a sync error' => [['status' => EmailAccountStatus::ERROR]],
]);

it('points to the email settings when the member has no connected mailbox', function (): void {
    $this->account->update(['status' => EmailAccountStatus::DISCONNECTED]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('compose', ['settingsUrl' => route('app.workspace.email', $this->workspace)]));
});
