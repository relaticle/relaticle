<?php

declare(strict_types=1);

use App\Console\Commands\MakeFilamentUserCommand;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(MakeFilamentUserCommand::class);

it('overrides the make:filament-user signature so admins skip the verification dance after a fresh self-host install', function (): void {
    $registered = collect(Artisan::all())->first(
        fn ($command, string $name): bool => $name === 'make:filament-user',
    );

    expect($registered)->toBeInstanceOf(MakeFilamentUserCommand::class);
});

it('creates a verified app user as the self-hosting guide says and dispatches the Verified event', function (array $panel): void {
    Event::fake([Verified::class]);

    $this->artisan('make:filament-user', [
        '--name' => 'Admin',
        '--email' => 'admin@example.com',
        '--password' => 'password123',
        ...$panel,
    ])->expectsOutputToContain(route('app.login'))->assertSuccessful();

    $user = User::query()->where('email', 'admin@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(SystemAdministrator::query()->exists())->toBeFalse();

    Event::assertDispatched(Verified::class, fn (Verified $event): bool => $event->user->is($user));
})->with([
    'the app is named' => [['--panel' => 'app']],
    'no panel is named' => [['--no-interaction' => true]],
    'the panel does not exist' => [['--panel' => 'admin', '--no-interaction' => true]],
]);

it('asks where the user signs in when no panel is named', function (): void {
    $this->artisan('make:filament-user', [
        '--name' => 'SysAdmin',
        '--email' => 'sysadmin@example.com',
        '--password' => 'password123',
    ])
        ->expectsChoice('Which panel would you like to create this user in?', 'sysadmin', ['app', 'sysadmin'])
        ->assertSuccessful();

    expect(SystemAdministrator::query()->where('email', 'sysadmin@example.com')->exists())->toBeTrue()
        ->and(User::query()->exists())->toBeFalse();
});

it('creates a system administrator with the SuperAdministrator role when targeting the sysadmin panel', function (): void {
    $this->artisan('make:filament-user', [
        '--name' => 'SysAdmin',
        '--email' => 'sysadmin@example.com',
        '--password' => 'password123',
        '--panel' => 'sysadmin',
    ])->assertSuccessful();

    $admin = SystemAdministrator::query()->where('email', 'sysadmin@example.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->role)->toBe(SystemAdministratorRole::SuperAdministrator)
        ->and($admin->hasVerifiedEmail())->toBeTrue();
});
