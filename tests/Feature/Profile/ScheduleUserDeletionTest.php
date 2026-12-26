<?php

declare(strict_types=1);

use App\Actions\Jetstream\CancelUserDeletion;
use App\Actions\Jetstream\ScheduleUserDeletion;
use App\Enums\DeletionReason;
use App\Features\AccountDeletion;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\UserDeletionCancelledNotification;
use App\Notifications\UserDeletionScheduledNotification;
use App\Services\NoBilling;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\StripeBilling;

mutates(ScheduleUserDeletion::class, CancelUserDeletion::class, NoBilling::class, StripeBilling::class);

beforeEach(function (): void {
    Feature::define(AccountDeletion::class, true);
});

test('user can schedule account deletion', function (): void {
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();

    resolve(ScheduleUserDeletion::class)->schedule($user);

    expect($user->refresh()->scheduled_deletion_at)->not->toBeNull()
        ->and($user->scheduled_deletion_at->isSameDay(now()->addDays(config('relaticle.deletion.grace_period_days'))))->toBeTrue();

    Notification::assertSentTo($user, UserDeletionScheduledNotification::class);
});

test('personal workspace is scheduled for deletion alongside user', function (): void {
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $personalWorkspace = $user->personalWorkspace();

    resolve(ScheduleUserDeletion::class)->schedule($user);

    expect($personalWorkspace->refresh()->scheduled_deletion_at)->not->toBeNull()
        ->and($personalWorkspace->deletion_reason)->toBe(DeletionReason::Requested);
});

test('user retains workspace memberships during grace period', function (): void {
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    $otherWorkspace = Workspace::factory()->create();
    $otherWorkspace->users()->attach($user, ['role' => 'member']);

    expect($user->workspaces)->toHaveCount(1);

    resolve(ScheduleUserDeletion::class)->schedule($user);

    expect($user->refresh()->workspaces)->toHaveCount(1);
});

test('user cannot schedule deletion when owning workspace with other members', function (string $ownedWorkspace): void {
    Notification::fake();

    $user = User::factory()->{$ownedWorkspace}()->create();
    $user->ownedWorkspaces()->firstOrFail()->users()->attach(User::factory()->create(), ['role' => 'member']);

    expect(fn () => resolve(ScheduleUserDeletion::class)->schedule($user))
        ->toThrow(ValidationException::class);

    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
})->with(['personal workspace' => 'withPersonalWorkspace', 'team workspace' => 'withWorkspace']);

test('the deletion blocker names an action the app supports', function (): void {
    Notification::fake();

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $workspace->users()->attach(User::factory()->create(), ['role' => 'member']);

    try {
        resolve(ScheduleUserDeletion::class)->schedule($owner);
        $this->fail('Expected a validation exception.');
    } catch (ValidationException $exception) {
        $message = $exception->validator->errors()->first('workspace');

        expect($message)->not->toContain('Transfer ownership')
            ->and($message)->toContain($workspace->name);
    }
});

test('user can cancel scheduled deletion', function (): void {
    Notification::fake();
    Feature::define(AccountDeletion::class, false);

    $user = User::factory()->withPersonalWorkspace()->scheduledForDeletion()->create();
    $personalWorkspace = $user->personalWorkspace();
    $personalWorkspace->forceFill(['scheduled_deletion_at' => $user->scheduled_deletion_at, 'deletion_reason' => DeletionReason::Requested])->save();

    resolve(CancelUserDeletion::class)->cancel($user);

    expect($user->refresh()->scheduled_deletion_at)->toBeNull()
        ->and($personalWorkspace->refresh()->scheduled_deletion_at)->toBeNull()
        ->and($personalWorkspace->deletion_reason)->toBeNull();

    Notification::assertSentTo($user, UserDeletionCancelledNotification::class);
});

test('an account whose personal workspace holds an open managed plan is not scheduled for deletion', function (): void {
    withHostedBilling();
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    Subscription::factory()->active()->create(['workspace_id' => $user->personalWorkspace()->getKey(), 'type' => 'managed']);

    expect(fn () => resolve(ScheduleUserDeletion::class)->schedule($user))
        ->toThrow(ValidationException::class);

    expect($user->refresh()->scheduled_deletion_at)->toBeNull();
});

test('an account whose personal workspace holds a leftover managed plan is scheduled for deletion while billing is off', function (): void {
    Notification::fake();

    $user = User::factory()->withPersonalWorkspace()->create();
    Subscription::factory()->active()->create(['workspace_id' => $user->personalWorkspace()->getKey(), 'type' => 'managed']);

    resolve(ScheduleUserDeletion::class)->schedule($user);

    expect($user->refresh()->scheduled_deletion_at)->not->toBeNull();
});
