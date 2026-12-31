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

it('leaves axe nothing to report on the React pages', function (int $width, int $height): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $owned = [$user, $workspace];
    $company = Company::factory()->recycle($owned)->create();
    People::factory()->recycle([...$owned, $company])->create();
    Opportunity::factory()->recycle([...$owned, $company])->create();
    Note::factory()->recycle($owned)->hasAttached($company, relationship: 'companies')->create();
    Task::factory()->recycle($owned)->hasAttached($user, relationship: 'assignees')->hasAttached($company, relationship: 'companies')
        ->create(['custom_attributes' => [TaskField::DUE_DATE->value => now()->toDateTimeString()]]);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->recycle($owned)->create());
    Email::factory()->recycle([...$owned, $mailbox])->create();
    createPasskey($user);
    $user->createToken('Zapier', ['read'], null, $workspace->getKey());

    $page = visitAs($user, "/app/{$workspace->slug}", $width, $height);

    foreach (['', 'companies', "companies/{$company->getKey()}", 'people', 'opportunities/board', 'tasks', 'tasks/board', 'notes', 'notes/list', 'email', 'chats', 'search', 'records', 'companies/import', 'import-history', 'settings/all', 'settings/profile', 'settings/security', 'settings/notifications', 'settings/assistant', 'settings/appearance', 'settings/access-tokens'] as $path) {
        $page->navigate(rtrim("/app/{$workspace->slug}/{$path}", '/'))->assertNoAccessibilityIssues(3);
    }
})->with(['a wide screen' => [1440, 900], 'a phone' => [393, 852]]);
