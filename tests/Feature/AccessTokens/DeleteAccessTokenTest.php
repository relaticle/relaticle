<?php

declare(strict_types=1);

use App\Livewire\App\AccessTokens\ManageAccessTokens;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Jetstream\Features;

mutates(User::class);

test('api tokens can be deleted', function (): void {
    $this->actingAs($user = User::factory()->withWorkspace()->create());

    $token = $user->tokens()->create([
        'name' => 'Test Token',
        'token' => Str::random(40),
        'abilities' => ['create', 'read'],
    ]);

    livewire(ManageAccessTokens::class)
        ->callTableAction('delete', $token);

    expect($user->fresh()->tokens)->toBeEmpty();
})->skip(function (): bool {
    return ! Features::hasApiFeatures();
}, 'API support is not enabled.');
