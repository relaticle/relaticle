<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Livewire\App\AccessTokens\CreateAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Locales;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Jetstream\Features;

mutates(User::class);

test('enrichment is optional and only available for the chosen eligible workspace', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    $eligible = Workspace::factory()->create();
    $eligible->users()->attach($user, ['role' => WorkspaceRole::Member->value]);
    Gate::define('offer-enrichment', fn (User $actor, string $workspaceId): bool => $workspaceId === $eligible->id);

    livewire(CreateAccessToken::class)
        ->assertDontSee(__('access-tokens.permissions.enrichment'))
        ->fillForm(['workspace_id' => $eligible->id])
        ->assertSee(__('access-tokens.permissions.enrichment_description'))
        ->assertFormSet(['permissions' => ['read']])
        ->fillForm(['name' => 'Lookup', 'permissions' => ['read', 'enrichment:use']])
        ->call('createToken')
        ->assertHasFormErrors(['permissions' => 'contains'])
        ->fillForm(['permissions' => ['read', 'update', 'enrichment:use']])
        ->call('createToken')
        ->assertHasNoFormErrors();

    expect($user->tokens()->sole())
        ->workspace_id->toBe($eligible->id)
        ->abilities->toBe(['read', 'update', 'enrichment:use']);
})->skip(fn (): bool => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('a token cannot receive enrichment without an offer for its workspace', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm(['name' => 'Lookup', 'permissions' => ['read', 'update', 'enrichment:use']])
        ->call('createToken')
        ->assertHasFormErrors(['permissions.2']);

    expect($user->tokens()->count())->toBe(0);
})->skip(fn (): bool => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('the expiration field defaults to 180 days', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->assertFormSet(['expiration' => '180'])
        ->fillForm([
            'name' => 'Default Expiry Token',
            'workspace_id' => $user->currentWorkspace->id,
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertHasNoFormErrors();

    $token = $user->fresh()->tokens->first();

    expect($token->expires_at->startOfDay()->equalTo(now()->addDays(180)->startOfDay()))->toBeTrue();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('api tokens can be created with workspace and expiration', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Test Token',
            'workspace_id' => $user->currentWorkspace->id,
            'expiration' => '30',
            'permissions' => ['read', 'update'],
        ])
        ->call('createToken')
        ->assertHasNoFormErrors();

    $token = $user->fresh()->tokens->first();

    expect($token)
        ->name->toEqual('Test Token')
        ->workspace_id->toEqual($user->currentWorkspace->id)
        ->can('read')->toBeTrue()
        ->can('delete')->toBeFalse();

    expect($token->expires_at)->not->toBeNull();
    expect($token->expires_at->startOfDay()->equalTo(now()->addDays(30)->startOfDay()))->toBeTrue();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('token with no expiration stores null expires_at', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Forever Token',
            'workspace_id' => $user->currentWorkspace->id,
            'expiration' => '0',
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertHasNoFormErrors();

    expect($user->fresh()->tokens->first()->expires_at)->toBeNull();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('cannot create token for a workspace user does not belong to', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());
    $otherWorkspace = Workspace::factory()->create();

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Sneaky Token',
            'workspace_id' => $otherWorkspace->id,
            'expiration' => '30',
            'permissions' => ['read'],
        ])
        ->call('createToken');

    expect($user->fresh()->tokens)->toBeEmpty();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('token name is required', function () {
    $this->actingAs(User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => '',
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertHasFormErrors(['name' => 'required']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('token name must be unique per user', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $user->tokens()->create([
        'name' => 'Existing Token',
        'token' => Str::random(40),
        'abilities' => ['read'],
    ]);

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Existing Token',
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertHasFormErrors(['name' => 'unique']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('permissions are required', function () {
    $this->actingAs(User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Test Token',
            'permissions' => [],
        ])
        ->call('createToken')
        ->assertHasFormErrors(['permissions' => 'required']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('plain text token is shown after creation', function () {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $component = livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Test Token',
            'workspace_id' => $user->currentWorkspace->id,
            'expiration' => '7',
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertActionMounted('showToken');

    expect($component->get('plainTextToken'))->not->toBeNull();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('workspace_id and expiration are required', function () {
    $this->actingAs(User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Test Token',
            'workspace_id' => null,
            'expiration' => null,
            'permissions' => ['read'],
        ])
        ->call('createToken')
        ->assertHasFormErrors(['workspace_id' => 'required', 'expiration' => 'required']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('a viewer is offered read and email read and draft, and cannot create a token that writes', function () {
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $viewer = User::factory()->create();
    $workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($workspace);
    $this->actingAs($viewer->fresh());

    livewire(CreateAccessToken::class)
        ->fillForm(['workspace_id' => $workspace->id])
        ->assertFormFieldExists('permissions', fn (CheckboxList $field): bool => array_keys($field->getOptions()) === ['read', 'email:read', 'email:draft'])
        ->fillForm([
            'name' => 'Viewer Token',
            'expiration' => '30',
            'permissions' => ['read', 'delete'],
        ])
        ->call('createToken')
        ->assertHasFormErrors(['permissions.1']);

    expect($viewer->fresh()->tokens)->toBeEmpty();
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('a member creates a pinned token holding every email ability', function () {
    $workspace = User::factory()->withWorkspace()->create()->currentWorkspace;
    $member = User::factory()->create();
    $workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $member->switchWorkspace($workspace);
    $this->actingAs($member = $member->fresh());

    livewire(CreateAccessToken::class)
        ->fillForm([
            'name' => 'Mail Token',
            'workspace_id' => $workspace->id,
            'expiration' => '30',
            'permissions' => ['read', 'email:read', 'email:draft', 'email:send'],
        ])
        ->call('createToken')
        ->assertHasNoFormErrors();

    expect($member->fresh()->tokens->first()->abilities)->toBe(['read', 'email:read', 'email:draft', 'email:send']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('a token not pinned to a workspace is offered no email ability', function () {
    $this->actingAs(User::factory()->withWorkspace()->create());

    livewire(CreateAccessToken::class)
        ->fillForm(['workspace_id' => null])
        ->assertFormFieldExists('permissions', fn (CheckboxList $field): bool => $field->getOptions() !== []
            && array_filter(array_keys($field->getOptions()), fn (int|string $key): bool => str_starts_with((string) $key, 'email:')) === []);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');

test('the token permission labels follow the user language', function () {
    $this->actingAs(User::factory()->withWorkspace()->create());
    Locales::apply('de');

    livewire(CreateAccessToken::class)
        ->fillForm(['workspace_id' => null])
        ->assertFormFieldExists('permissions', fn (CheckboxList $field): bool => collect($field->getOptions())->only(['read', 'create', 'update', 'delete'])->sortKeys()->all() === ['create' => 'Erstellen', 'delete' => 'Löschen', 'read' => 'Lesen', 'update' => 'Aktualisieren']);
})->skip(fn () => ! Features::hasApiFeatures(), 'API support is not enabled.');
