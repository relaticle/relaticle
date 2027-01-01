<?php

declare(strict_types=1);

use App\Actions\Jetstream\InviteWorkspaceMember;
use App\Actions\Workspace\CreateWorkspaceInvitation;
use App\Domain\Workspaces\Actions\SendWorkspaceInvitations;
use App\Domain\Workspaces\Rules\InvitableEmails;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Exceptions\WorkspaceInvitationRateLimitedException;
use App\Mail\WorkspaceInvitationMail;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Workspaces\Controllers\WorkspaceInvitationController;
use App\Web\Workspaces\Presenters\RoleChoices;
use App\Web\Workspaces\ViewModels\InvitationFormViewModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Laravel\Cashier\Subscription;
use Laravel\Jetstream\Events\InvitingTeamMember;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\Workspace\InviteWorkspaceMemberTool;

mutates(User::class, InviteWorkspaceMember::class, CreateWorkspaceInvitation::class, SendWorkspaceInvitations::class, InvitableEmails::class, WorkspaceInvitationController::class, InvitationFormViewModel::class, RoleChoices::class);

beforeEach(function (): void {
    Mail::fake();

    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->invite = fn (string $emails, string $role = 'member'): TestResponse => $this->postJson(route('app.frame.invitations.store', $this->workspace), ['emails' => $emails, 'role' => $role]);
});

test('workspace members can be invited to workspace', function (): void {
    ($this->invite)('test@example.com', 'admin')->assertOk();

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(1);

    $invitation = $this->workspace->fresh()->workspaceInvitations->first();
    expect($invitation->email)->toBe('test@example.com')
        ->and($invitation->role)->toBe('admin')
        ->and($invitation->expires_at)->not->toBeNull()
        ->and($invitation->expires_at->isFuture())->toBeTrue();
});

test('invitation expires_at is set based on config', function (): void {
    config(['jetstream.invitation_expiry_days' => 14]);

    ($this->invite)('test@example.com')->assertOk();

    $invitation = $this->workspace->fresh()->workspaceInvitations->first();
    expect((int) round($invitation->expires_at->diffInDays(now(), absolute: true)))->toBe(14);
});

test('an invitation expires 48 hours after it is sent', function (): void {
    $this->travelTo(now()->startOfSecond());

    ($this->invite)('test@example.com')->assertOk();

    $invitation = $this->workspace->fresh()->workspaceInvitations->sole();
    expect($invitation->expires_at->equalTo(now()->addHours(48)))->toBeTrue();

    $this->travelTo(now()->addHours(47));
    expect($invitation->fresh()->isExpired())->toBeFalse();

    $this->travelTo(now()->addHours(2));
    expect($invitation->fresh()->isExpired())->toBeTrue();
});

test('inviting several people at once confirms how many were sent', function (): void {
    ($this->invite)('first@example.com, second@example.com, third@example.com')
        ->assertExactJson([['status' => 'success', 'title' => __('workspaces.notifications.workspace_invitation_sent.success_many', ['count' => 3]), 'body' => null, 'links' => []]]);
});

test('inviting an address whose invitation expired sends it a fresh one', function (): void {
    $invite = fn (string $role) => resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'lapsed@example.com', $role);

    $invite('member');
    WorkspaceInvitation::query()->where('email', 'lapsed@example.com')->update(['expires_at' => now()->subDay()]);

    $invite('admin');

    $invitation = $this->workspace->fresh()->workspaceInvitations->sole();
    expect($invitation->isExpired())->toBeFalse()
        ->and($invitation->role)->toBe('admin');

    Mail::assertQueued(WorkspaceInvitationMail::class, 2);
});

test('inviting an address with a live invitation is still refused', function (): void {
    resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'pending@example.com', 'member');

    expect(fn () => resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'pending@example.com', 'member'))
        ->toThrow(ValidationException::class, __('workspaces.validation.email_already_invited'));
});

test('a re-invite that another request reissued first is refused instead of sent twice', function (): void {
    $invite = fn (): WorkspaceInvitation => resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'raced@example.com', 'member');

    $invite();
    WorkspaceInvitation::query()->where('email', 'raced@example.com')->update(['expires_at' => now()->subDay()]);

    Event::listen(InvitingTeamMember::class, function (): void {
        $reissued = WorkspaceInvitation::query()->where('email', 'raced@example.com')->sole();
        $reissued->issueToken();
        $reissued->save();
    });

    expect($invite)->toThrow(ValidationException::class, __('workspaces.validation.email_already_invited'));

    Mail::assertQueued(WorkspaceInvitationMail::class, 1);
});

test('invites one address per line and takes at most ten in one submission', function (int $count, bool $isTaken): void {
    $emails = collect(range(1, $count))->map(fn (int $i): string => "batch{$i}@example.test");

    $response = ($this->invite)($emails->implode("\n"));

    $isTaken ? $response->assertOk() : $response->assertJsonValidationErrors(['emails' => __('workspaces.validation.too_many_invites', ['max' => 10])]);
    expect($this->workspace->fresh()->workspaceInvitations->pluck('email')->sort()->values()->all())
        ->toBe($isTaken ? $emails->sort()->values()->all() : []);
})->with([
    'two' => [2, true],
    'ten' => [10, true],
    'eleven' => [11, false],
]);

test('cumulative invite volume beyond the window cap is throttled, not just the call count', function (): void {
    $batch = fn (string $prefix): string => collect(range(1, 10))->map(fn (int $i): string => "{$prefix}{$i}@example.test")->implode("\n");

    ($this->invite)($batch('first'))->assertOk();
    ($this->invite)($batch('second'))->assertOk();

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(20);

    ($this->invite)('onemore@example.test')->assertJsonPath('0.status', 'danger');

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(20);
});

test('workspace members cannot be invited with a disposable email address', function (): void {
    expect(($this->invite)('burner@mailinator.com', 'admin')->assertOk()->json('*.title'))
        ->toBe([__('workspaces.notifications.some_invites_failed.title')]);

    expect($this->workspace->fresh()->workspaceInvitations)->toBeEmpty();
});

test('invite returns the created invitation', function (): void {
    $invitation = resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'direct@example.com', 'admin');

    expect($invitation)->toBeInstanceOf(WorkspaceInvitation::class)
        ->and($invitation->email)->toBe('direct@example.com')
        ->and($invitation->role)->toBe('admin')
        ->and($invitation->workspace_id)->toBe($this->workspace->getKey());
});

test('creates an invitation through the chat adapter action', function (): void {
    $invitation = resolve(CreateWorkspaceInvitation::class)->execute(
        $this->user,
        ['email' => 'new@example.com', 'role' => WorkspaceRole::Member->value],
    );

    expect($invitation->email)->toBe('new@example.com')
        ->and($invitation->role)->toBe(WorkspaceRole::Member->value)
        ->and($invitation->workspace_id)->toBe($this->workspace->getKey());

    Mail::assertQueued(WorkspaceInvitationMail::class);
});

test('the chat adapter action defaults to the member role when none is given', function (): void {
    $invitation = resolve(CreateWorkspaceInvitation::class)->execute(
        $this->user,
        ['email' => 'no-role@example.com'],
    );

    expect($invitation->role)->toBe(WorkspaceRole::Member->value);
});

test('the chat adapter action rejects an invitation for an existing workspace member', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member->getKey(), ['role' => WorkspaceRole::Member->value]);

    expect(fn () => resolve(CreateWorkspaceInvitation::class)->execute(
        $this->user,
        ['email' => $member->email, 'role' => WorkspaceRole::Member->value],
    ))->toThrow(ValidationException::class);

    expect($this->workspace->fresh()->workspaceInvitations)->toBeEmpty();
});

test('admin cannot invite a new member as admin', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    $this->actingAs($admin);

    ($this->invite)('newadmin@example.com', 'admin')->assertJsonValidationErrors('role');

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(0);
});

test('queues the invitation mail rather than sending it inline', function (): void {
    resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'queued@example.com', WorkspaceRole::Member->value);

    Mail::assertNotSent(WorkspaceInvitationMail::class);
    Mail::assertQueued(WorkspaceInvitationMail::class, fn (WorkspaceInvitationMail $mail): bool => $mail->afterCommit === true);
});

test('does not dispatch the invitation mail while the transaction is still open', function (): void {
    $levelAtDispatch = null;

    Event::listen(
        MessageSending::class,
        function () use (&$levelAtDispatch): void {
            $levelAtDispatch = DB::transactionLevel();
        },
    );

    DB::transaction(function (): void {
        resolve(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'in-tx@example.com', WorkspaceRole::Member->value);
    });

    expect($levelAtDispatch)->toBeNull();
    Mail::assertQueued(WorkspaceInvitationMail::class);
});

test('owner can manage members and promote to admin', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    expect($owner->can('manageMembers', $workspace))->toBeTrue()
        ->and($owner->can('addWorkspaceMember', $workspace))->toBeTrue()
        ->and($owner->can('updateWorkspaceMember', $workspace))->toBeTrue()
        ->and($owner->can('removeWorkspaceMember', $workspace))->toBeTrue()
        ->and($owner->can('promoteToAdmin', $workspace))->toBeTrue()
        ->and($owner->can('update', $workspace))->toBeTrue();
});

test('admin can manage members but cannot promote to admin', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $admin = User::factory()->create();
    $workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    expect($admin->can('manageMembers', $workspace))->toBeTrue()
        ->and($admin->can('addWorkspaceMember', $workspace))->toBeTrue()
        ->and($admin->can('updateWorkspaceMember', $workspace))->toBeTrue()
        ->and($admin->can('removeWorkspaceMember', $workspace))->toBeTrue()
        ->and($admin->can('promoteToAdmin', $workspace))->toBeFalse()
        ->and($admin->can('update', $workspace))->toBeFalse()
        ->and($admin->can('delete', $workspace))->toBeFalse();
});

test('a member cannot manage members', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    expect($member->can('manageMembers', $workspace))->toBeFalse()
        ->and($member->can('addWorkspaceMember', $workspace))->toBeFalse()
        ->and($member->can('updateWorkspaceMember', $workspace))->toBeFalse()
        ->and($member->can('removeWorkspaceMember', $workspace))->toBeFalse()
        ->and($member->can('promoteToAdmin', $workspace))->toBeFalse()
        ->and($member->can('update', $workspace))->toBeFalse();
});

test('viewer cannot manage members', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;

    $viewer = User::factory()->create();
    $workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);

    expect($viewer->can('manageMembers', $workspace))->toBeFalse()
        ->and($viewer->can('addWorkspaceMember', $workspace))->toBeFalse()
        ->and($viewer->can('updateWorkspaceMember', $workspace))->toBeFalse()
        ->and($viewer->can('removeWorkspaceMember', $workspace))->toBeFalse()
        ->and($viewer->can('promoteToAdmin', $workspace))->toBeFalse()
        ->and($viewer->can('update', $workspace))->toBeFalse();
});

test('inviting records the inviter and mints a token', function (): void {
    ($this->invite)('new@example.test')->assertOk();

    $invitation = $this->workspace->fresh()->workspaceInvitations->first();

    expect($invitation->inviter_id)->toBe($this->user->id)
        ->and($invitation->token)->not->toBeNull();
});

test('inviting lowercases a mixed-case email', function (): void {
    ($this->invite)('Mixed-Case@Example.Test')->assertOk();

    $invitation = $this->workspace->fresh()->workspaceInvitations->first();

    expect($invitation->email)->toBe('mixed-case@example.test');
});

test('inviting a case-variant of an already-invited email is rejected as a duplicate', function (): void {
    ($this->invite)('bob@example.test')->assertOk();

    ($this->invite)('Bob@Example.Test')
        ->assertJsonFragment(['status' => 'warning', 'title' => __('workspaces.notifications.some_invites_failed.title'), 'body' => 'Bob@Example.Test: '.__('workspaces.validation.email_already_invited')]);

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(1);
});

test('inviting an address longer than the database holds is reported, not thrown', function (): void {
    $address = str_repeat('a', 250).'@northwind.test';

    ($this->invite)($address)
        ->assertJsonFragment(['status' => 'warning', 'title' => __('workspaces.notifications.some_invites_failed.title'), 'body' => "{$address}: ".__('validation.max.string', ['attribute' => __('validation.attributes.email'), 'max' => 255])]);

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(0);
});

test('inviting someone who already belongs to the workspace says so', function (): void {
    $member = User::factory()->create(['email' => 'member@example.test']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    ($this->invite)('member@example.test')
        ->assertJsonFragment(['status' => 'warning', 'title' => __('workspaces.notifications.some_invites_failed.title'), 'body' => 'member@example.test: '.__('workspaces.validation.email_already_member')]);

    expect($this->workspace->fresh()->workspaceInvitations)->toHaveCount(0);
});

test('invitation email names the inviter and the role', function (): void {
    $this->user->update(['name' => 'Ana Reyes']);

    ($this->invite)('new@example.test')->assertOk();

    Mail::assertQueued(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail): bool {
        return $mail->hasTo('new@example.test')
            && str_contains($mail->envelope()->subject, 'Ana Reyes')
            && str_contains($mail->envelope()->subject, $this->workspace->name);
    });
});

test('invitation email accept URL resolves to the token route and carries the raw token, not the hash', function (): void {
    ($this->invite)('new@example.test')->assertOk();

    $invitation = $this->workspace->fresh()->workspaceInvitations->sole();

    Mail::assertQueued(WorkspaceInvitationMail::class, function (WorkspaceInvitationMail $mail) use ($invitation): bool {
        $resolved = WorkspaceInvitation::findByRawToken($mail->rawToken);

        $expectedUrl = route('workspace-invitations.token.accept', ['token' => $mail->rawToken]);

        return $mail->rawToken !== $invitation->token
            && $resolved instanceof WorkspaceInvitation
            && $resolved->is($invitation)
            && str_contains($mail->render(), $expectedUrl);
    });
});

test('an invite that loses a race to an identical concurrent invite reports it as already invited', function (): void {
    $email = 'raced@example.com';

    WorkspaceInvitation::creating(function (WorkspaceInvitation $invitation) use ($email): void {
        DB::table('workspace_invitations')->insert([
            'id' => (string) Str::ulid(),
            'workspace_id' => $invitation->workspace_id,
            'inviter_id' => $invitation->inviter_id,
            'email' => $email,
            'role' => WorkspaceRole::Member->value,
            'token' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addDays(7),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    expect(fn (): WorkspaceInvitation => resolve(InviteWorkspaceMember::class)
        ->invite($this->user, $this->workspace, $email, WorkspaceRole::Member->value))
        ->toThrow(
            ValidationException::class,
            __('workspaces.validation.email_already_invited'),
        );
});

test('an administrator cannot invite someone straight to administrator', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    expect(fn (): WorkspaceInvitation => resolve(InviteWorkspaceMember::class)
        ->invite($admin, $this->workspace, 'escalate@example.com', WorkspaceRole::Admin->value))
        ->toThrow(AuthorizationException::class);

    expect(WorkspaceInvitation::query()->where('email', 'escalate@example.com')->exists())->toBeFalse();
});

test('an administrator can invite someone as a member', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);

    resolve(InviteWorkspaceMember::class)->invite($admin, $this->workspace, 'fine@example.com', WorkspaceRole::Member->value);

    expect(WorkspaceInvitation::query()->where('email', 'fine@example.com')->exists())->toBeTrue();
});

test('inviting into a workspace scheduled for deletion is refused with the reason and sends no mail', function (): void {
    $this->workspace->forceFill(['scheduled_deletion_at' => now()->addDays(30)])->save();

    ($this->invite)('closing@example.com')
        ->assertJsonFragment(['status' => 'warning', 'title' => __('workspaces.notifications.some_invites_failed.title'), 'body' => 'closing@example.com: '.__('workspaces.validation.workspace_scheduled_for_deletion')]);

    expect($this->workspace->workspaceInvitations()->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

test('the invite form explains every role it offers', function (): void {
    expect(collect($this->getJson(route('app.frame.invitations.create', $this->workspace))->assertOk()->json('roles'))->pluck('description', 'value')->all())
        ->toBe(collect(WorkspaceRole::cases())->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->description()])->all());
});

test('offers an admin every role but admin in the invite form', function (): void {
    $admin = User::factory()->create();
    $this->workspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    $admin->switchWorkspace($this->workspace);
    $this->actingAs($admin->fresh());

    expect($this->getJson(route('app.frame.invitations.create', $this->workspace))->assertOk()->json('roles.*.value'))
        ->toBe([WorkspaceRole::Member->value, WorkspaceRole::Viewer->value]);
});

test('the role comparison marks every cell exactly as the role capabilities say', function (): void {
    withHostedBilling();
    Subscription::factory()->active()->create(['workspace_id' => $this->workspace->getKey()]);

    $compare = $this->getJson(route('app.frame.invitations.create', $this->workspace))->assertOk()->json('compare');

    $roleCapabilities = [
        WorkspaceCapability::forOwner(),
        WorkspaceRole::Admin->capabilities(),
        WorkspaceRole::Member->capabilities(),
        WorkspaceRole::Viewer->capabilities(),
    ];

    expect($compare['roles'])->toBe([__('workspaces.roles.owner.label'), ...array_map(fn (WorkspaceRole $role): string => $role->label(), WorkspaceRole::cases())])
        ->and($compare['rows'])->toBe(array_map(fn (WorkspaceCapability $capability): array => [
            'label' => $capability->label(),
            'granted' => array_map(fn (array $granted): bool => in_array($capability, $granted, true), $roleCapabilities),
        ], WorkspaceCapability::cases()));
});

/** @param  list<string>  $emails */
function inviteThroughForm(User $actor, Workspace $workspace, array $emails): TestResponse
{
    test()->actingAs($actor);

    return test()->postJson(route('app.frame.invitations.store', $workspace), ['emails' => implode(',', $emails), 'role' => WorkspaceRole::Member->value]);
}

/** @return list<string> */
function invitationEmails(string $prefix, int $count): array
{
    return array_map(fn (int $n): string => "{$prefix}{$n}@example.com", range(1, $count));
}

function fillWorkspaceHourlyCeiling(User $owner, int $count, string $prefix = 'relay'): void
{
    $admins = User::factory()->count(3)->create();

    foreach ($admins as $admin) {
        $owner->currentWorkspace->users()->attach($admin, ['role' => WorkspaceRole::Admin->value]);
    }

    foreach (array_chunk(invitationEmails($prefix, $count), 10) as $index => $batch) {
        inviteThroughForm($admins[$index % 3], $owner->currentWorkspace, $batch);
    }

    test()->actingAs($owner);
}

function approveInvitationProposal(User $user, string $email): void
{
    app(InviteWorkspaceMemberTool::class)->handle(new Request([
        'records' => [['email' => $email, 'role' => WorkspaceRole::Member->value]],
    ]));

    $pending = PendingAction::query()
        ->where('workspace_id', $user->currentWorkspace->getKey())
        ->latest()
        ->firstOrFail();

    resolve(PendingActionService::class)->approve($pending, $user);
}

test('invitations are capped per workspace across different inviting users', function (): void {
    fillWorkspaceHourlyCeiling($this->user, 20);

    Mail::assertQueuedCount(20);

    inviteThroughForm($this->user, $this->workspace, ['one-too-many@example.com'])
        ->assertJsonPath('0.title', __('workspaces.notifications.invite_rate_limited.title'));

    expect($this->workspace->workspaceInvitations()->count())->toBe(20);
});

test('the chat approval path stops at the workspace ceiling and leaves the proposal pending', function (): void {
    fillWorkspaceHourlyCeiling($this->user, 20);

    expect(fn () => approveInvitationProposal($this->user, 'chat-over@example.com'))
        ->toThrow(WorkspaceInvitationRateLimitedException::class);

    expect($this->workspace->workspaceInvitations()->where('email', 'chat-over@example.com')->exists())->toBeFalse()
        ->and(PendingAction::query()->latest()->firstOrFail()->status)->toBe(PendingActionStatus::Pending);
});

test('a batch the ceiling cuts lists the addresses that were not sent', function (): void {
    fillWorkspaceHourlyCeiling($this->user, 15);

    $batch = invitationEmails('batch', 8);

    inviteThroughForm($this->user, $this->workspace, $batch)
        ->assertJsonFragment([
            'status' => 'warning',
            'title' => __('workspaces.notifications.some_invites_failed.title'),
            'body' => collect(array_slice($batch, 5))
                ->map(fn (string $email): string => "{$email}: ".__('workspaces.notifications.some_invites_failed.not_sent_limit'))
                ->implode("\n"),
        ]);

    expect($this->workspace->workspaceInvitations()->where('email', 'like', 'batch%')->pluck('email')->sort()->values()->all())
        ->toBe(collect(array_slice($batch, 0, 5))->sort()->values()->all());
});

test('the hourly ceiling resets after an hour and the daily ceiling holds', function (): void {
    foreach ([20, 20, 10] as $hour => $count) {
        fillWorkspaceHourlyCeiling($this->user, $count, "day{$hour}x");

        $this->travelTo(now()->addMinutes(61));
    }

    inviteThroughForm($this->user, $this->workspace, ['over-day@example.com'])
        ->assertJsonPath('0.title', __('workspaces.notifications.invite_rate_limited.title'));

    expect($this->workspace->workspaceInvitations()->where('email', 'over-day@example.com')->exists())->toBeFalse();
});

test('the wait is shown as a duration, not raw seconds', function (): void {
    $this->freezeTime();

    fillWorkspaceHourlyCeiling($this->user, 20);

    inviteThroughForm($this->user, $this->workspace, ['wait@example.com'])
        ->assertJsonFragment([
            'status' => 'danger',
            'title' => __('workspaces.notifications.invite_rate_limited.title'),
            'body' => __('workspaces.notifications.invite_rate_limited.body', ['time' => '1 hour']),
        ]);
});

test('one workspace reaching its ceiling does not block another workspace', function (): void {
    fillWorkspaceHourlyCeiling($this->user, 20);

    $other = User::factory()->withWorkspace()->create();

    inviteThroughForm($other, $other->currentWorkspace, ['fresh@example.com']);

    expect($other->currentWorkspace->workspaceInvitations()->where('email', 'fresh@example.com')->exists())->toBeTrue();
});

test('one inviter is capped across all the workspaces they own and the trip is logged', function (): void {
    Log::spy();

    $owned = [$this->workspace, ...Workspace::factory()->count(2)->create(['user_id' => $this->user->getKey()])->all()];

    foreach ([[$owned[0], 20], [$owned[1], 10]] as [$workspace, $count]) {
        foreach (array_chunk(invitationEmails("inv{$workspace->getKey()}x", $count), 10) as $batch) {
            inviteThroughForm($this->user, $workspace, $batch);

            $this->travelTo(now()->addSeconds(31));
        }
    }

    inviteThroughForm($this->user, $owned[2], ['inviter-over@example.com'])
        ->assertJsonPath('0.title', __('workspaces.notifications.invite_rate_limited.title'));

    expect($owned[2]->workspaceInvitations()->count())->toBe(0);

    Log::shouldHaveReceived('warning')->withArgs(
        fn (string $message, array $context): bool => $context['limits'] === ['inviter_hour']
            && $context['workspace_id'] === $owned[2]->getKey()
            && $context['inviter_id'] === $this->user->getKey(),
    )->once();
});

test('a rolled back invitation does not use up a slot', function (): void {
    foreach (range(1, 6) as $round) {
        try {
            DB::transaction(function () use ($round): never {
                inviteThroughForm($this->user, $this->workspace, invitationEmails("rolled{$round}x", 10));

                throw new RuntimeException('approval rolled back');
            });
        } catch (RuntimeException) {
        }

        $this->travelTo(now()->addSeconds(31));
    }

    inviteThroughForm($this->user, $this->workspace, ['after-rollback@example.com']);

    expect($this->workspace->workspaceInvitations()->where('email', 'after-rollback@example.com')->exists())->toBeTrue();
});

test('resending an invitation counts against the workspace ceiling', function (): void {
    fillWorkspaceHourlyCeiling($this->user, 20);

    $invitation = $this->workspace->workspaceInvitations()->orderBy('email')->firstOrFail();

    $this->put(route('app.frame.invitations.update', ['workspace' => $this->workspace, 'invitation' => $invitation->id]))
        ->assertInertiaFlash('toast.title', __('workspaces.notifications.invite_rate_limited.title'));

    Mail::assertQueuedCount(20);
});

test('an invalid invitation email names its attribute in the interface language', function (): void {
    app()->setLocale('es');

    try {
        app(InviteWorkspaceMember::class)->invite($this->user, $this->workspace, 'not-an-email');
    } catch (ValidationException $exception) {
        $message = $exception->errors()['email'][0];
    }

    expect($message)->toContain('correo electrónico')->not->toContain('email');
});
