<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\InboxEmailController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

mutates(EmailAccessRequestController::class, InboxEmailController::class);

it('opens a requested email in the reader from the access requests table', function (): void {
    $this->withVite();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'user_id' => $owner->id,
        'workspace_id' => $workspace->id,
        'sync_cursor' => 'history-done',
    ]));
    $requester = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($requester, ['role' => 'member']);

    foreach (['Q3 pricing proposal for Globex' => EmailPrivacyTier::FULL, 'Renewal terms for Initech' => EmailPrivacyTier::SUBJECT] as $subject => $tier) {
        EmailAccessRequest::factory()->pending()->forTier($tier)->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'email_id' => Email::factory()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $owner->id,
                'connected_account_id' => $account->id,
                'subject' => $subject,
            ])->id,
        ]);
    }

    $path = "/app/{$workspace->slug}/workspace/email/access-requests";
    $reader = '[data-slot=email-reader]';

    $page = visitAs($owner, $path, 1440, 900)
        ->assertVisible(byRole('button', 'Review email'))
        ->assertMissing($reader);

    foreach (['Review email' => 'Q3 pricing proposal for Globex', 'Open email' => 'Renewal terms for Initech'] as $action => $subject) {
        foreach (range(1, 2) as $visit) {
            $page->click(byRole('button', $action))
                ->assertSeeIn($reader, $subject)
                ->assertPathIs($path)
                ->click("{$reader} >> ".byRole('button', 'Close'))
                ->assertMissing($reader);
        }
    }

    $page->assertNoJavaScriptErrors();
});
