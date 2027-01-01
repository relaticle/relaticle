<?php

declare(strict_types=1);

use App\Domain\Workspaces\Actions\ResendWorkspaceInvitation;
use App\Domain\Workspaces\Actions\RevokeWorkspaceInvitation;
use App\Domain\Workspaces\Data\RosterEntry;
use App\Domain\Workspaces\Queries\RosterQuery;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Features\Billing;
use App\Features\EmailIntegration;
use App\Mail\WorkspaceInvitationMail;
use App\Models\Membership;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Policies\WorkspacePolicy;
use App\Web\Frame\Support\PageSize;
use App\Web\Frame\Support\RequestedPage;
use App\Web\Workspaces\Controllers\MemberController;
use App\Web\Workspaces\Controllers\WorkspaceInvitationController;
use App\Web\Workspaces\Presenters\MembershipQuestions;
use App\Web\Workspaces\Presenters\RoleChoices;
use App\Web\Workspaces\ViewModels\MembersViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;

mutates(
    MemberController::class,
    MembersViewModel::class,
    MembershipQuestions::class,
    PageSize::class,
    RequestedPage::class,
    RoleChoices::class,
    ResendWorkspaceInvitation::class,
    RevokeWorkspaceInvitation::class,
    RosterEntry::class,
    RosterQuery::class,
    WorkspaceInvitationController::class,
    WorkspacePolicy::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    Mail::fake();
    Feature::define(EmailIntegration::class, true);

    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Owner', 'email' => 'ada@example.com']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->foreign = User::factory()->withWorkspace()->create(['name' => 'Fay Foreign']);

    $this->join = function (string $name, WorkspaceRole $role): User {
        $member = User::factory()->create(['name' => $name, 'email' => mb_strtolower(strtok($name, ' ')).'@example.com']);
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
    $this->invite = fn (string $email, CarbonImmutable $until): WorkspaceInvitation => $this->workspace->workspaceInvitations()->create(['email' => $email, 'role' => 'member', 'expires_at' => $until]);

    $this->admin = ($this->join)('Bo Admin', WorkspaceRole::Admin);
    $this->peer = ($this->join)('Cy Admin', WorkspaceRole::Admin);
    $this->member = ($this->join)('Di Member', WorkspaceRole::Member);
    $this->viewer = ($this->join)('Ed Viewer', WorkspaceRole::Viewer);

    $this->actingAs($this->owner);
    $this->page = "/app/{$this->workspace->slug}/workspace/members";
    $this->frame = "/app/{$this->workspace->slug}/frame";

    $this->rows = fn (string $query = ''): Collection => collect($this->get($this->page.$query)->assertOk()->inertiaProps('list.data'));
    $this->roleOf = fn (User $user): ?string => Membership::query()->whereBelongsTo($user)->whereBelongsTo($this->workspace)->value('role');
    $this->allowed = fn (): array => ($this->rows)()->mapWithKeys(fn (array $row): array => [strtok($row['name'], ' @') => array_keys(array_filter($row['can']))])->all();
});

it('lists who waits before who joined, each with the role and the time left', function (): void {
    ($this->invite)('late@example.com', now()->subDays(2));
    ($this->invite)('soon@example.com', now()->addDays(3));

    expect(($this->rows)()->map(fn (array $row): array => [$row['name'], $row['roleLabel'], $row['invitation'], $row['subtitle']])->all())->toBe([
        ['late@example.com', 'Member', 'expired', 'Expired 2 days ago'],
        ['soon@example.com', 'Member', 'pending', 'Expires in 3 days'],
        ['Ada Owner', 'Owner', null, 'ada@example.com'],
        ['Bo Admin', 'Admin', null, 'bo@example.com'],
        ['Cy Admin', 'Admin', null, 'cy@example.com'],
        ['Di Member', 'Member', null, 'di@example.com'],
        ['Ed Viewer', 'Viewer', null, 'ed@example.com'],
    ]);
});

it('offers the owner everything but on the own row', function (): void {
    ($this->invite)('soon@example.com', now()->addDays(3));

    expect(($this->allowed)())->toBe([
        'soon' => ['resend', 'revoke'],
        'Ada' => [],
        'Bo' => ['changeRole', 'remove'],
        'Cy' => ['changeRole', 'remove'],
        'Di' => ['changeRole', 'remove'],
        'Ed' => ['changeRole', 'remove'],
    ])->and(array_column($this->get($this->page)->inertiaProps('roles'), 'value'))->toBe(['admin', 'member', 'viewer']);
});

it('offers an admin nothing on another admin and no way to make one', function (): void {
    $this->actingAs($this->admin);

    expect(($this->allowed)())->toBe(['Ada' => [], 'Bo' => ['leave'], 'Cy' => [], 'Di' => ['changeRole', 'remove'], 'Ed' => ['changeRole', 'remove']])
        ->and(array_column($this->get($this->page)->inertiaProps('roles'), 'value'))->toBe(['member', 'viewer']);
});

it('refuses an admin what the page does not offer', function (): void {
    $this->actingAs($this->admin);

    $this->put("{$this->frame}/workspace/members/{$this->member->id}", ['role' => 'admin'])->assertInertiaFlash('toast.status', 'danger');
    $this->put("{$this->frame}/workspace/members/{$this->peer->id}", ['role' => 'viewer'])->assertInertiaFlash('toast.status', 'danger');
    $this->put("{$this->frame}/workspace/members/{$this->admin->id}", ['role' => 'admin'])->assertInertiaFlash('toast.status', 'danger');
    $this->deleteJson("{$this->frame}/workspace/members/{$this->peer->id}")->assertUnprocessable();
    $this->deleteJson("{$this->frame}/workspace/members/{$this->owner->id}")->assertStatus(404);

    expect(($this->roleOf)($this->member))->toBe('member')
        ->and(($this->roleOf)($this->peer))->toBe('admin')
        ->and($this->workspace->refresh()->user_id)->toBe($this->owner->getKey());
});

it('changes a role and removes a member', function (): void {
    $this->from($this->page)->put("{$this->frame}/workspace/members/{$this->member->id}", ['role' => 'admin'])->assertRedirect($this->page)->assertInertiaFlash('toast.status', 'success');
    $this->from($this->page)->delete("{$this->frame}/workspace/members/{$this->viewer->id}")->assertRedirect($this->page)->assertInertiaFlash('toast.status', 'success');

    expect(($this->roleOf)($this->member))->toBe('admin')
        ->and($this->workspace->users()->whereKey($this->viewer->getKey())->exists())->toBeFalse();
});

it('refuses a role that is not there', function (string $role): void {
    $this->put("{$this->frame}/workspace/members/{$this->member->id}", ['role' => $role])->assertSessionHasErrors('role');

    expect(($this->roleOf)($this->member))->toBe('member');
})->with(['', 'owner', 'root']);

it('sends an invitation again, once a minute', function (): void {
    $invitation = ($this->invite)('soon@example.com', now()->subDay());
    $send = fn (): TestResponse => $this->put("{$this->frame}/invitations/{$invitation->id}");

    $send()->assertInertiaFlash('toast.status', 'success');
    $send()->assertInertiaFlash('toast.status', 'warning');

    Mail::assertQueued(WorkspaceInvitationMail::class, 1);
    expect($invitation->refresh()->expires_at->isFuture())->toBeTrue();
});

it('takes an invitation back', function (): void {
    $invitation = ($this->invite)('soon@example.com', now()->addDay());

    $this->actingAs($this->admin)->delete("{$this->frame}/invitations/{$invitation->id}")->assertInertiaFlash('toast.status', 'success');

    expect($invitation->fresh())->toBeNull();
});

it('keeps the page and every change from a member who may not manage members', function (string $who): void {
    $invitation = ($this->invite)('soon@example.com', now()->addDay());
    $this->actingAs($this->{$who});

    $this->get($this->page)->assertForbidden();
    $this->putJson("{$this->frame}/workspace/members/{$this->peer->id}", ['role' => 'viewer'])->assertForbidden();
    $this->deleteJson("{$this->frame}/workspace/members/{$this->peer->id}")->assertForbidden();
    $this->putJson("{$this->frame}/invitations/{$invitation->id}")->assertForbidden();
    $this->deleteJson("{$this->frame}/invitations/{$invitation->id}")->assertForbidden();

    expect(($this->roleOf)($this->peer))->toBe('admin')->and($invitation->fresh())->not->toBeNull();
    Mail::assertNothingQueued();
})->with(['member', 'viewer']);

it('reaches nobody in another workspace', function (): void {
    $theirs = $this->foreign->currentWorkspace;
    $member = User::factory()->create();
    $theirs->users()->attach($member, ['role' => 'member']);
    $invitation = $theirs->workspaceInvitations()->create(['email' => 'theirs@example.com', 'role' => 'member', 'expires_at' => now()->addDay()]);

    expect(($this->rows)()->pluck('email'))->not->toContain('theirs@example.com', $member->email, $this->foreign->email);

    $this->putJson("{$this->frame}/workspace/members/{$member->id}", ['role' => 'viewer'])->assertNotFound();
    $this->deleteJson("{$this->frame}/workspace/members/{$member->id}")->assertNotFound();
    $this->putJson("{$this->frame}/invitations/{$invitation->id}")->assertNotFound();
    $this->deleteJson("{$this->frame}/invitations/{$invitation->id}")->assertNotFound();

    expect($member->fresh()->workspaces->sole()->membership->role)->toBe('member')->and($invitation->fresh())->not->toBeNull();
});

it('skips a membership whose user no longer exists', function (): void {
    Schema::table('workspace_user', function (Blueprint $table): void {
        $table->dropForeign(['user_id']);
    });
    $gone = User::factory()->create(['email' => 'gone@example.com']);
    $this->workspace->users()->attach($gone, ['role' => 'member']);
    $gone->delete();

    expect(($this->rows)()->pluck('email'))->not->toContain('gone@example.com')->toContain('di@example.com');
});

it('finds a name or an email, and takes a wildcard by its word', function (string $search, array $names): void {
    expect(($this->rows)('?search='.urlencode($search))->pluck('name')->all())->toBe($names);
})->with([
    'a name' => ['  di mem ', ['Di Member']],
    'an email' => ['CY@EXAMPLE', ['Cy Admin']],
    'a wildcard' => ['%', []],
    'an underscore' => ['_', []],
    'nobody' => ['zzz', []],
]);

it('splits a long list into pages and keeps the size for the next visit', function (): void {
    collect(range(1, 25))->each(fn (int $number): User => ($this->join)(sprintf('N%02d Person', $number), WorkspaceRole::Member));

    $this->get("{$this->page}?page=2")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.total', 30)->where('list.page', 2)->where('list.lastPage', 2)->has('list.data', 5)->where('asked.perPage', 25));

    // A page read ahead of the click picks nothing.
    $this->withHeader('Purpose', 'prefetch')->get("{$this->page}?perPage=100")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('list.data', 30));
    $this->flushHeaders();
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 25));

    $this->get("{$this->page}?perPage=50")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('list.data', 30));
    $this->get("{$this->page}?perPage=7")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 50));
});

it('opens a page nobody can reach without an error', function (string $query): void {
    $this->get($this->page.$query)->assertOk();
})->with(['?page=0', '?page=99999999999999999999', '?page[]=2', '?search[]=x', '?perPage[]=50']);

it('warns of the mailbox that goes with a member while email is on', function (bool $isOn, string $remove, string $leave): void {
    Feature::define(EmailIntegration::class, $isOn);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('strings.questions.remove', __($remove))
        ->where('strings.questions.leave', __($leave)));
})->with([
    'email on' => [true, 'workspaces.modals.remove_workspace_member.mailbox_notice', 'workspaces.modals.leave_workspace.mailbox_notice'],
    'email off' => [false, 'filament-actions::modal.confirmation', 'workspaces.modals.leave_workspace.notice'],
]);

it('explains every role it offers and compares them with billing only while billing is on', function (bool $isOn): void {
    withHostedBilling();
    Subscription::factory()->active()->create(['workspace_id' => $this->workspace->getKey()]);
    Feature::define(Billing::class, $isOn);
    Feature::purge(Billing::class);

    $page = $this->get($this->page)->assertOk();

    expect(collect($page->inertiaProps('roles'))->pluck('description', 'value')->all())
        ->toBe(collect(WorkspaceRole::cases())->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->description()])->all())
        ->and(collect($page->inertiaProps('compare.rows'))->pluck('label')->all())
        ->toContain(WorkspaceCapability::FieldsManage->label())
        ->and(in_array(WorkspaceCapability::BillingManage->label(), collect($page->inertiaProps('compare.rows'))->pluck('label')->all(), true))->toBe($isOn)
        ->and($page->inertiaProps('compare.roles.0'))->toBe(__('workspaces.roles.owner.label'))
        ->and($page->inertiaProps('compare.helpUrl'))->toBe(rtrim((string) config('documentation.public_url'), '/').'/help/workspace/manage-members-and-roles');
})->with(['billing on' => true, 'billing off' => false]);

it('keeps the page from a stranger and a guest', function (): void {
    $change = fn (): TestResponse => $this->putJson("{$this->frame}/workspace/members/{$this->member->id}", ['role' => 'viewer']);

    $this->actingAs($this->foreign)->get($this->page)->assertNotFound();
    $change()->assertNotFound();

    auth()->logout();
    $this->get($this->page)->assertRedirect(route('app.login'));
    $change()->assertUnauthorized();

    expect(($this->roleOf)($this->member))->toBe('member');
});
