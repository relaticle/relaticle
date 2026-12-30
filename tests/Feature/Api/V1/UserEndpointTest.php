<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\Fluent\AssertableJson;

it('requires authentication', function (): void {
    $this->getJson('/api/v1/user')->assertUnauthorized();
});

it('returns user resource with correct shape', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
    ]);

    actingWithToken($user);

    $this->getJson('/api/v1/user')
        ->assertOk()
        ->assertJson(fn (AssertableJson $json): AssertableJson => $json
            ->has('data', fn (AssertableJson $json): AssertableJson => $json
                ->whereType('id', 'string')
                ->where('type', 'users')
                ->has('attributes', fn (AssertableJson $json): AssertableJson => $json
                    ->where('name', 'Jane Doe')
                    ->where('email', 'jane@example.com')
                    ->missing('password')
                    ->missing('remember_token')
                    ->missing('two_factor_secret')
                    ->missing('two_factor_recovery_codes')
                    ->missing('current_workspace_id')
                    ->missing('email_verified_at')
                    ->missing('profile_photo_path')
                    ->missing('profile_photo_url')
                    ->missing('created_at')
                    ->missing('updated_at')
                )
            )
        );
});

it('does not expose internal fields in response', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();

    actingWithToken($user);

    $response = $this->getJson('/api/v1/user')->assertOk();

    $attributes = $response->json('data.attributes');

    expect(array_keys($attributes))->toBe(['name', 'email']);
});
