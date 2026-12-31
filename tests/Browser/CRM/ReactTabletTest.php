<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\ViewModels\RecordListViewModel;
use Illuminate\Http\UploadedFile;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\ImportWizard\Actions\LoadImportFile;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

mutates(RecordListViewModel::class);

const TABLET_SCREEN_FAULTS = <<<'JS'
(() => {
    const controls = [...document.querySelectorAll('#app :is(button, input, textarea, [role=tab], [role=checkbox], [role=combobox], [contenteditable=true])')]
        .filter((control) => control.checkVisibility({ visibilityProperty: true }) && !control.closest('[inert], [aria-hidden=true]') && !control.matches('[aria-label^="Copy "]'))
    const reach = (control) => {
        const box = (control.closest('label, [data-slot=input-group]') ?? control).getBoundingClientRect()
        const area = getComputedStyle(control, '::after')
        const grown = area.content !== 'none' && area.position === 'absolute' ? [parseFloat(area.width), parseFloat(area.height)] : [0, 0]

        return [Math.max(box.width, grown[0] || 0), Math.max(box.height, grown[1] || 0)].map(Math.round)
    }

    return controls
        .map((control) => [(control.ariaLabel || control.innerText || control.placeholder || control.className).trim().slice(0, 40), ...reach(control)])
        .filter(([, width, height]) => width > 1 && (width < 44 || height < 44))
        .map(([name, width, height]) => `${name} is ${width}x${height}`)
        .join('; ')
})()
JS;

it('gives every control of the React pages 44px under a finger on a tablet', function (): void {
    withHostedBilling();
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()->subYear()])->save();
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $owned = [$user, $workspace];
    $company = Company::factory()->recycle($owned)->create();
    Opportunity::factory()->recycle($owned)->create();
    Task::factory()->recycle($owned)->hasAttached($user, relationship: 'assignees')->create();
    Note::factory()->recycle($owned)->create();
    Import::factory()->recycle($owned)->create(['workspace_id' => $workspace->getKey(), 'status' => ImportStatus::Importing, 'updated_at' => now()->subDay()]);
    $file = UploadedFile::fake()->createWithContent('companies.csv', "Domains,Name\nacme.test,Acme\n");
    $import = resolve(LoadImportFile::class)->execute($user, $workspace, ImportEntityType::Company, $file->path(), 'companies.csv');
    $import->update(['status' => ImportStatus::Reviewing, 'column_mappings' => [ColumnData::toField('Domains', 'custom_attributes_domains')->toArray(), ColumnData::toField('Name', 'name')->toArray()]]);
    resolve(OpenImportReview::class)->execute($user, $import);
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->recycle($owned)->create());
    Email::factory()->recycle([...$owned, $mailbox])->count(2)->sequence(['status' => EmailStatus::DRAFT], ['status' => EmailStatus::QUEUED])->create();
    EmailTemplate::factory()->recycle($workspace)->create(['created_by' => $user->getKey()]);
    EmailSignature::factory()->recycle($mailbox)->create();
    EmailBlocklist::factory()->recycle([...$owned, $mailbox])->domain('example.com')->create();
    WorkspaceEmailBlocklist::factory()->recycle($owned)->create(['type' => 'domain', 'value' => 'example.com']);
    EmailAccessRequest::factory()->create(['owner_id' => $user->getKey(), 'email_id' => Email::factory()->recycle([...$owned, $mailbox])]);
    createPasskey($user);
    $workspace->workspaceInvitations()->create(['email' => 'dana@example.com', 'role' => 'member', 'expires_at' => now()->addDay()]);
    $user->createToken('Zapier', ['read'], null, $workspace->getKey());

    $this->actingAs($user);
    $page = $this->visit("/app/{$workspace->slug}", ['viewport' => ['width' => 820, 'height' => 1180], 'hasTouch' => true, 'isMobile' => true]);
    $faults = [];

    foreach (['', 'companies', 'opportunities/board', 'tasks', 'notes', 'email', 'email?tab=outbox', 'email?tab=templates', 'chats', "companies/{$company->getKey()}", 'settings/appearance', 'settings/profile', 'settings/security', 'settings/notifications', 'settings/assistant', 'settings/access-tokens', 'workspace', 'workspace/members', 'workspace/activity', 'workspace/custom-attributes', 'billing', 'workspace/email', "workspace/email/accounts/{$mailbox->getKey()}", 'workspace/email/privacy', 'workspace/email/privacy?tab=record_creation', 'workspace/email/signatures', 'workspace/email/access-requests', 'companies/import', "companies/import?import={$import->id}", 'import-history'] as $path) {
        $page->navigate(rtrim("/app/{$workspace->slug}/{$path}", '/'))->wait(0.4);
        $faults[$path === '' ? 'home' : $path] = $page->script(TABLET_SCREEN_FAULTS);
    }

    ImportStore::delete($import->id);

    expect(array_filter($faults))->toBe([]);
    $page->assertNoJavaScriptErrors();
});
