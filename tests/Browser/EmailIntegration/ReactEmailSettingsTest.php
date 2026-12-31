<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Http\Controllers\MailboxController;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

mutates(MailboxController::class, SignatureController::class, EmailPrivacyController::class, EmailAccessRequestController::class);
pest()->group('webkit');

it('shares a mailbox after a question, hides a contact, writes a signature and answers a request', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->default()->create(['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey(), 'email_address' => 'dana@example.com']));
    $mate = User::factory()->create(['name' => 'Ben Osei']);
    $workspace->users()->attach($mate, ['role' => 'member']);
    $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
        'owner_id' => $user->getKey(),
        'requester_id' => $mate->getKey(),
        'email_id' => Email::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $user->getKey(), 'connected_account_id' => $mailbox->getKey(), 'subject' => 'Renewal terms'])->getKey(),
    ]);
    $addresses = '[...document.querySelectorAll("tr[data-address] th")].map((address) => address.textContent).filter((address) => address.endsWith(".test") || address.endsWith(".org"))';

    visitAs($user, "/app/{$workspace->slug}/workspace/email", 1440, 900)
        ->click(byRole('link', 'dana@example.com'))
        ->click(byRole('radio', 'Full access'))
        ->click(byRole('button', 'Save changes'))
        ->fill(inRole('dialog', 'Update sharing for existing emails?', 'input'), 'yes')
        ->click(byRole('button', 'Confirm'))
        ->assertSee('Type "I understand" exactly to confirm.')
        ->fill(inRole('dialog', 'Update sharing for existing emails?', 'input'), 'I understand')
        ->click(byRole('button', 'Confirm'))
        ->assertSee('Account settings saved.')
        ->click(byRole('tab', 'Signatures'))
        ->click(byRole('button', 'Add signature'))
        ->fill(inRole('dialog', 'Add signature', 'input >> nth=0'), 'Work')
        ->typeSlowly(inRole('dialog', 'Add signature', '[contenteditable]'), 'Best regards, Dana', 5)
        ->click(byRole('button', 'Submit'))
        ->assertPresent(byRole('article', 'Work'))
        ->click(byRole('link', 'Email and Calendar').' >> nth=0')
        ->click(byRole('link', 'Email visibility').' >> nth=0')
        ->click(byRole('button', 'Add contacts'))
        ->fill(inRole('dialog', 'Add contacts', 'input >> nth=0'), 'ceo@northwind.test')
        ->keys(inRole('dialog', 'Add contacts', 'input >> nth=0'), 'Enter')
        ->fill(inRole('dialog', 'Add contacts', '[placeholder="e.g. acme.com"]'), 'https://www.bank.org/login')
        ->click(byRole('button', 'Submit'))
        ->assertSee('Email visibility updated.')
        ->assertScript("{$addresses}.length", 2)
        ->click(byRole('combobox', 'Enforcement level: ceo@northwind.test'))
        ->click(byRole('option', 'Blocked Always hidden when this contact is on the email or event.'))
        ->assertSee('Enforcement level updated.')
        ->navigate("/app/{$workspace->slug}/workspace/email/access-requests")
        ->assertSee('Renewal terms')
        ->click(byRole('button', 'Share subject'))
        ->assertSee('Access request approved.')
        ->assertMissing(byRole('button', 'Share subject'))
        ->assertNoJavaScriptErrors();

    expect($mailbox->fresh()->sharing_tier)->toBe(EmailPrivacyTier::FULL)
        ->and($mailbox->signatures()->sole()->content_html)->toContain('Best regards, Dana')
        ->and(WorkspaceEmailBlocklist::query()->firstWhere('value', 'ceo@northwind.test')->enforcement_level)->toBe(EmailVisibilityEnforcement::Blocked)
        ->and($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
});
