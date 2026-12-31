<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;

mutates(EmailComposer::class);

beforeEach(function (): void {
    $this->owner = companiesOwner();
    $workspace = $this->owner->currentWorkspace;
    $this->company = seedCompanies($this->owner, ['Northwind Traders'])['Northwind Traders'];
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $this->owner->getKey()]));
    $email = Email::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $this->owner->getKey(), 'connected_account_id' => $account->getKey(), 'subject' => 'Data processing terms']);
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'name' => 'Hannah Brooks', 'email_address' => 'hannah@figma.test']);
    EmailBody::factory()->create(['email_id' => $email->getKey()]);
    $this->company->emails()->attach($email);
});

it('writes a reply under the open email and keeps it as a draft', function (): void {
    $reader = '.fi-email-reader-panel';
    $editor = "{$reader} .ProseMirror >> nth=0";
    $template = 'internal:label="Template name"i';

    openCompanyRecord($this->owner, $this->company)
        ->click(byRole('tab', 'Emails 1'))
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->click("{$reader} >> ".byRole('button', 'Reply'))
        ->click($editor)
        ->typeSlowly($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Use template'))
        ->click('internal:text="Save as template"')
        ->assertVisible($template)
        ->assertScript("document.activeElement.closest('.fi-modal, [data-slot=dialog-content]') !== null")
        ->assertMissing('[data-tippy-root]')
        ->keys($template, 'Escape')
        ->assertMissing($template)
        ->assertSeeIn($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertMissing($reader)
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->assertSeeIn($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Use template'))
        ->assertVisible('internal:text="Save as template"')
        ->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertMissing($reader)
        ->assertNoJavaScriptErrors();
});

it('keeps the email open while its reply cannot be saved', function (): void {
    if (! companiesUiIsReact()) {
        $this->markTestSkipped('The old reader saves through Livewire.');
    }

    $reader = '.fi-email-reader-panel';
    $editor = "{$reader} .ProseMirror >> nth=0";

    $page = openCompanyRecord($this->owner, $this->company)
        ->click(byRole('tab', 'Emails 1'))
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->click("{$reader} >> ".byRole('button', 'Reply'))
        ->click($editor)
        ->typeSlowly($editor, 'We agree');
    $page->script('void (window.online = window.fetch, window.fetch = () => Promise.reject(new TypeError("Failed to fetch")))');

    $page->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertCount('[data-slot=toast]', 1)
        ->assertSeeIn($editor, 'We agree');
    $page->script('void (window.fetch = window.online)');

    $page->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertMissing($reader);

    expect(EmailBody::query()->where('body_html', 'like', '%We agree%')->exists())->toBeTrue();
});

it('says why an email cannot be shared with a member who left meanwhile', function (): void {
    if (! companiesUiIsReact()) {
        $this->markTestSkipped('The old window saves through Livewire.');
    }

    $workspace = $this->owner->currentWorkspace;
    $member = User::factory()->create(['name' => 'Sofia Alvarez']);
    $workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    Email::query()->sole()->shares()->create(['workspace_id' => $workspace->getKey(), 'shared_by' => $this->owner->getKey(), 'shared_with' => $member->getKey(), 'tier' => EmailPrivacyTier::FULL]);

    $page = openCompanyRecord($this->owner, $this->company)
        ->click(byRole('tab', 'Emails 1'))
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->click('.fi-email-reader-panel >> '.byRole('button', 'Sharing'))
        ->assertSeeIn('[role=dialog]', 'Sofia Alvarez');

    $workspace->removeUser($member);

    $page->click('[role=dialog] >> '.byRole('button', 'Save'))
        ->assertVisible('[role=dialog] [data-slot=field-error]')
        ->assertDontSeeIn('[role=dialog]', 'shared_with');
});
