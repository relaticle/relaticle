<?php

declare(strict_types=1);

use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Models\Workspace;
use App\Notifications\Auth\VerifyEmail;
use App\Services\AvatarService;
use Filament\Panel;
use Illuminate\Support\Facades\Notification;

mutates(User::class, AvatarService::class);

test('user has many social accounts', function (): void {
    $user = User::factory()->create();
    $socialAccount = UserSocialAccount::factory()->create([
        'user_id' => $user->id,
    ]);

    expect($user->socialAccounts->first())->toBeInstanceOf(UserSocialAccount::class)
        ->and($user->socialAccounts->first()->id)->toBe($socialAccount->id);
});

test('user belongs to many tasks', function (): void {
    $user = User::factory()->create();
    $task = Task::factory()->create();

    $user->tasks()->attach($task);

    expect($user->tasks()->withoutGlobalScope(WorkspaceScope::class)->first())->toBeInstanceOf(Task::class)
        ->and($user->tasks()->withoutGlobalScope(WorkspaceScope::class)->first()->id)->toBe($task->id);
});

test('user can access tenants', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $user->ownedWorkspaces()->save($workspace);

    $tenants = $user->getTenants(app(Panel::class)->id('app'));

    expect($tenants->count())->toBe(1)
        ->and($tenants->first()->id)->toBe($workspace->id);
});

test('user can access tenant', function (): void {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['user_id' => $user->id]);
    $user->ownedWorkspaces()->save($workspace);
    $user->currentWorkspace()->associate($workspace);
    $user->save();

    expect($user->canAccessTenant($workspace))->toBeTrue();
});

test('user has a consistent local initial avatar', function (): void {
    $user = User::factory()->create([
        'name' => 'John Doe',
    ]);

    expect($user->getFilamentAvatarUrl())
        ->toStartWith('data:image/svg+xml;base64,')
        ->toBe($user->profile_photo_url)
        ->and($user->avatar)->toBe($user->profile_photo_url);
});

test('reads a listed stored locale', function (): void {
    $user = User::factory()->make(['locale' => 'de']);

    expect($user->effectiveLocale())->toBe('de');
});

test('falls back to the install default for a null or unlisted locale', function (?string $stored): void {
    app()->setLocale('fr');
    $user = User::factory()->make(['locale' => $stored]);

    expect($user->effectiveLocale())->toBe('en');
})->with([null, 'pt', 'zz']);

test('sends notifications in the recipient language', function (): void {
    Notification::fake();
    $user = User::factory()->create(['locale' => 'de']);

    $user->notify(new VerifyEmail);

    Notification::assertSentTo($user, VerifyEmail::class, fn ($notification, $channels, $notifiable, $locale): bool => $locale === 'de');
});
