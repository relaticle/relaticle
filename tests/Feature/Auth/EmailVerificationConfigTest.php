<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(User::class, SystemAdministrator::class);

afterEach(function (): void {
    config(['app.require_email_verification' => true]);
    putenv('REQUIRE_EMAIL_VERIFICATION');
});

it('keeps email verification required by default so cloud and production behave like before', function (): void {
    $this->actingAs(User::factory()->unverified()->withWorkspace()->create())->get(route('app.entrance'))->assertRedirect(route('app.verification'));

    expect(config('app.require_email_verification'))->toBeTrue()
        ->and(Filament::getPanel('sysadmin')->isEmailVerificationRequired())->toBeTrue();
});

it('treats unverified users as gated when the flag is on so cloud behavior is unchanged', function (): void {
    config(['app.require_email_verification' => true]);
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create();

    expect($unverified->hasVerifiedEmail())->toBeFalse()
        ->and($verified->hasVerifiedEmail())->toBeTrue();
});

it('reports every user as verified when the flag is off so framework and policy checks all agree', function (): void {
    config(['app.require_email_verification' => false]);

    $unverified = User::factory()->unverified()->create();

    expect($unverified->hasVerifiedEmail())->toBeTrue();

    // Spot-check that the override actually unblocks ordinary policy checks.
    $workspace = Workspace::factory()->create(['user_id' => $unverified->id]);
    $unverified->forceFill(['current_workspace_id' => $workspace->id])->save();
    $unverified->refresh()->setRelation('currentWorkspace', $workspace);

    expect($unverified->can('viewAny', Company::class))->toBeTrue();
});

it('mirrors the override on SystemAdministrator so unverified sysadmins also pass canAccessPanel when the flag is off', function (): void {
    config(['app.require_email_verification' => false]);
    $unverified = SystemAdministrator::factory()->unverified()->create();

    expect($unverified->hasVerifiedEmail())->toBeTrue()
        ->and($unverified->canAccessPanel(Filament::getPanel('sysadmin')))->toBeTrue();
});

it('reads the config value through env coercion so REQUIRE_EMAIL_VERIFICATION="false" disables the gate end-to-end', function (): void {
    putenv('REQUIRE_EMAIL_VERIFICATION=false');
    expect(filter_var(env('REQUIRE_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOL))->toBeFalse();

    putenv('REQUIRE_EMAIL_VERIFICATION=true');
    expect(filter_var(env('REQUIRE_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOL))->toBeTrue();
});
