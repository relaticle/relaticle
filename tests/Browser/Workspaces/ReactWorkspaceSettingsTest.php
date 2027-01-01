<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Web\Attributes\Controllers\AttributeController;
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Controllers\MemberController;
use App\Web\Workspaces\Controllers\WorkspaceController;

mutates(ActivityController::class, AttributeController::class, MemberController::class, WorkspaceController::class);
pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Ada Lovelace']);
    $this->workspace = $this->user->currentWorkspace;
    $this->workspace->update(['name' => 'Quiet Hill', 'slug' => 'quiet-hill']);
});

it('moves the workspace to the address of its new name', function (): void {
    visitAs($this->user, '/app/quiet-hill/workspace', 1440, 900)
        ->fill(byRole('textbox', 'Workspace Name'), 'Loud Hill')
        ->click(byRole('textbox', 'Workspace Slug'))
        ->assertValue(byRole('textbox', 'Workspace Slug'), 'loud-hill')
        ->click(inRole('region', 'Workspace Name', byRole('button', 'Save')))
        ->assertPathIs('/app/loud-hill/workspace')
        ->assertSee('Saved')
        ->assertNoJavaScriptErrors();

    expect($this->workspace->refresh()->only(['name', 'slug']))->toBe(['name' => 'Loud Hill', 'slug' => 'loud-hill']);
});

it('asks before it takes an invitation back, and changes a role, on a phone', function (): void {
    $member = User::factory()->create(['name' => 'Bo Member']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->workspace->workspaceInvitations()->create(['email' => 'dana@example.com', 'role' => 'member', 'expires_at' => now()->addDays(3)]);
    $names = '[...document.querySelectorAll("[data-row] p:first-child")].map((name) => name.textContent)';

    visitAs($this->user, '/app/quiet-hill/workspace/members', 320, 568)
        ->assertScript($names, ['dana@example.com', 'Ada Lovelace', 'Bo Member'])
        ->click(byRole('button', 'Actions dana@example.com'))
        ->click(byRole('menuitem', 'Revoke'))
        ->click(byRole('button', 'Cancel'))
        ->assertScript($names, ['dana@example.com', 'Ada Lovelace', 'Bo Member'])
        ->click(byRole('button', 'Actions dana@example.com'))
        ->click(byRole('menuitem', 'Revoke'))
        ->click(byRole('button', 'Confirm'))
        ->assertScript($names, ['Ada Lovelace', 'Bo Member'])
        ->click(byRole('button', 'Actions Bo Member'))
        ->click(byRole('menuitem', 'Change role'))
        ->click(byRole('radio', 'Viewer'))
        ->click(byRole('button', 'Save'))
        ->assertMissing('[role=dialog]')
        ->assertScript('document.querySelector("[data-row]:last-child").innerText.includes("Viewer")', true)
        ->assertScript('document.documentElement.scrollWidth', 320)
        ->assertNoJavaScriptErrors();

    expect($this->workspace->workspaceInvitations()->count())->toBe(0);
});

it('keeps the filters of the activity in the address and opens every change', function (): void {
    $this->actingAs($this->user);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics']);
    Company::factory()->for($this->workspace)->create(['name' => 'Harbor Freight'])->delete();
    $company->update(['name' => 'Lumen Machines', 'account_owner_id' => $this->user->getKey()]);
    $records = '[...document.querySelectorAll("tbody tr td:nth-child(6)")].map((cell) => cell.innerText)';

    visitAs($this->user, '/app/quiet-hill/workspace/activity', 1440, 900)
        ->assertSee('Harbor Freight')
        ->click(byRole('button', 'Filter'))
        ->select(byRole('combobox', 'Action'), 'updated')
        ->click(byRole('button', 'Apply filters'))
        ->assertScript($records, ['Lumen Machines'])
        ->refresh()
        ->assertScript($records, ['Lumen Machines'])
        ->assertSee('Action: Updated')
        ->click(byRole('button', 'View all changes'))
        ->assertSeeIn('[role=dialog]', 'Lumen Robotics')
        ->assertNoJavaScriptErrors();
});

it('keeps the full date of a change open while the pointer rests on it', function (): void {
    $this->actingAs($this->user);
    Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics']);

    visitAs($this->user, '/app/quiet-hill/workspace/activity', 1440, 900)
        ->hover('tbody tr:first-child td:first-child span')
        ->assertVisible('[data-slot=tooltip-content]')
        ->hover('[data-slot=tooltip-content]')
        ->wait(0.5)
        ->assertVisible('[data-slot=tooltip-content]')
        ->assertNoJavaScriptErrors();
});

it('creates, moves and deletes an attribute', function (): void {
    $names = '[...document.querySelectorAll("[aria-label=\"Custom attributes\"] > [data-row]")].map((row) => row.querySelector(".truncate").textContent)';
    $find = fn (string $name): ?CustomAttribute => CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->firstWhere('name', $name);

    $page = visitAs($this->user, '/app/quiet-hill/workspace/custom-attributes?currentEntityType=company', 1440, 900)
        ->click(byRole('button', 'Add attribute'))
        ->fill(byRole('textbox', 'Name'), 'icp')
        ->click(byRole('button', 'Create'))
        ->assertSee('An attribute named icp already exists.')
        ->fill(byRole('textbox', 'Name'), 'Region')
        ->click(byRole('button', 'Create'))
        ->assertMissing('[role=dialog]')
        ->assertScript($names, ['Region', 'ICP', 'Domains', 'LinkedIn']);

    $page->keys(byRole('button', 'Move Region'), ['ArrowDown'])
        ->assertScript($names, ['ICP', 'Region', 'Domains', 'LinkedIn'])
        ->click(byRole('button', 'Actions Region'))
        ->click(byRole('menuitem', 'Deactivate'))
        ->assertScript($names, ['ICP', 'Domains', 'LinkedIn'])
        ->click(byRole('button', 'Inactive (1)'))
        ->click(byRole('button', 'Actions Region'))
        ->click(byRole('menuitem', 'Delete'))
        ->assertSee('Delete "Region"?')
        ->click(byRole('button', 'Delete attribute'))
        ->assertDontSee('Region')
        ->assertNoJavaScriptErrors();

    expect($find('Region'))->toBeNull();
});
