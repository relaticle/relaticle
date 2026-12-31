<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

it('leaves axe nothing to report on the React pages', function (int $width, int $height, string $menu): void {
    withHostedBilling();
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()->subYear()])->save();
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $owned = [$user, $workspace];
    $company = Company::factory()->recycle($owned)->create();
    People::factory()->recycle([...$owned, $company])->create();
    Opportunity::factory()->recycle([...$owned, $company])->create();
    Note::factory()->recycle($owned)->hasAttached($company, relationship: 'companies')->create();
    Task::factory()->recycle($owned)->hasAttached($user, relationship: 'assignees')->hasAttached($company, relationship: 'companies')
        ->create(['custom_attributes' => [TaskField::DUE_DATE->value => now()->toDateTimeString()]]);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->recycle($owned)->create());
    $email = Email::factory()->recycle([...$owned, $mailbox])->create();
    EmailSignature::factory()->recycle($mailbox)->create();
    EmailBlocklist::factory()->recycle([...$owned, $mailbox])->domain('example.com')->create();
    WorkspaceEmailBlocklist::factory()->recycle($owned)->create(['type' => 'domain', 'value' => 'example.com']);
    EmailAccessRequest::factory()->create(['owner_id' => $user->getKey(), 'email_id' => $email]);
    createPasskey($user);
    $workspace->workspaceInvitations()->create(['email' => 'dana@example.com', 'role' => 'member', 'expires_at' => now()->addDay()]);
    $user->createToken('Zapier', ['read'], null, $workspace->getKey());

    $page = visitAs($user, "/app/{$workspace->slug}", $width, $height);

    foreach (['', 'companies', "companies/{$company->getKey()}", 'people', 'opportunities/board', 'tasks', 'tasks/board', 'notes', 'notes/list', 'email', 'chats', 'search', 'records', 'companies/import', 'import-history', 'settings/all', 'settings/profile', 'settings/security', 'settings/notifications', 'settings/assistant', 'settings/appearance', 'settings/access-tokens', 'workspace', 'workspace/members', 'workspace/activity', 'workspace/custom-attributes', 'billing', 'workspace/email', "workspace/email/accounts/{$mailbox->getKey()}", 'workspace/email/privacy', 'workspace/email/privacy?tab=record_creation', 'workspace/email/signatures', 'workspace/email/access-requests'] as $path) {
        $page->navigate(rtrim("/app/{$workspace->slug}/{$path}", '/'))->assertNoAccessibilityIssues(3);
    }

    $page->navigate("/app/{$workspace->slug}/companies/{$company->getKey()}")
        ->click(byRole('button', $menu))
        ->wait(0.4)
        ->assertNoAccessibilityIssues(0)
        ->click(byRole('menuitem', 'Delete record'))
        ->assertVisible('[role=alertdialog]')
        ->wait(0.4)
        ->assertNoAccessibilityIssues(3)
        ->navigate("/app/{$workspace->slug}/companies")
        ->click(byRole('button', 'All companies, switch view'))
        ->wait(0.4)
        ->assertNoAccessibilityIssues(0);
})->with(['a wide screen' => [1440, 900, 'Actions'], 'a phone' => [393, 852, 'More actions']]);
