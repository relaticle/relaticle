<?php

declare(strict_types=1);

use Relaticle\EmailIntegration\Livewire\EmailComposer;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBody;
use Relaticle\EmailIntegration\Models\EmailParticipant;

mutates(EmailComposer::class);

it('writes a reply under the open email and keeps it as a draft', function (): void {
    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    $company = seedCompanies($owner, ['Northwind Traders'])['Northwind Traders'];
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $owner->getKey()]));
    $email = Email::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $owner->getKey(), 'connected_account_id' => $account->getKey(), 'subject' => 'Data processing terms']);
    EmailParticipant::factory()->from()->create(['email_id' => $email->getKey(), 'name' => 'Hannah Brooks', 'email_address' => 'hannah@figma.test']);
    EmailBody::factory()->create(['email_id' => $email->getKey()]);
    $company->emails()->attach($email);
    $reader = '.fi-email-reader-panel';
    $editor = "{$reader} .ProseMirror >> nth=0";
    $template = 'internal:label="Template name"i';

    openCompanyRecord($owner, $company)
        ->click(byRole('tab', 'Emails 1'))
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->click("{$reader} >> ".byRole('button', 'Reply'))
        ->click($editor)
        ->typeSlowly($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Use template'))
        ->click("{$reader} >> internal:text=\"Save as template\"")
        ->assertVisible($template)
        ->assertScript("document.activeElement.closest('.fi-modal') !== null")
        ->assertMissing('[data-tippy-root]')
        ->keys($template, 'Escape')
        ->assertMissing($template)
        ->assertSeeIn($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertMissing($reader)
        ->click(tabPanel('Emails', 'internal:text="Data processing terms" >> nth=0'))
        ->assertSeeIn($editor, 'We agree')
        ->click("{$reader} >> ".byRole('button', 'Use template'))
        ->assertVisible("{$reader} >> internal:text=\"Save as template\"")
        ->click("{$reader} >> ".byRole('button', 'Close'))
        ->assertMissing($reader)
        ->assertNoJavaScriptErrors();
});
