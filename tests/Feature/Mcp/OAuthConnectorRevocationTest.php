<?php

declare(strict_types=1);

use App\Actions\Mcp\RevokeOAuthConnector;
use App\Livewire\App\AccessTokens\ManageOAuthConnectors;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Web\Account\Controllers\ConnectedAppController;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

mutates(RevokeOAuthConnector::class, ConnectedAppController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();

    $this->actingAs($this->user);

    resolve(CurrentWorkspace::class)->set($this->workspace);
});

it('lists the connectors a user has authorized', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$connector]);
});

it('does not list another user\'s connectors', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $theirs = connectorFor($otherUser, $otherUser->personalWorkspace(), 'Someone else ChatGPT');

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$theirs]);
});

it('revokes both the access token and its refresh token', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->callAction(TestAction::make('revoke')->table($connector))
        ->assertNotified();

    expect(DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->value('revoked'))->toBeTrue();
    expect(DB::table('oauth_refresh_tokens')->value('revoked'))->toBeTrue();
});

it('drops the connector from the list once revoked', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->callAction(TestAction::make('revoke')->table($connector))
        ->assertCanNotSeeTableRecords([$connector]);
});

it('leaves other users tokens for the same client untouched', function (): void {
    $connector = connectorFor($this->user, $this->workspace);

    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $otherTokenId = Str::random(80);

    DB::table('oauth_access_tokens')->insert([
        'id' => $otherTokenId,
        'user_id' => $otherUser->getKey(),
        'client_id' => $connector->getKey(),
        'workspace_id' => $otherUser->personalWorkspace()->getKey(),
        'name' => 'Claude',
        'scopes' => '["mcp:use"]',
        'revoked' => false,
        'created_at' => now(),
        'updated_at' => now(),
        'expires_at' => now()->addDays(30),
    ]);

    resolve(RevokeOAuthConnector::class)->execute($this->user, (string) $connector->getKey());

    expect(DB::table('oauth_access_tokens')->where('id', $otherTokenId)->value('revoked'))->toBeFalse();
});

it('keeps listing a dormant connector whose refresh token still works, and revokes it', function (): void {
    $connector = connectorFor($this->user, $this->workspace);
    DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->update(['expires_at' => now()->subDay()]);

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$connector])
        ->assertTableColumnStateSet('active_tokens_count', 1, $connector)
        ->callAction(TestAction::make('revoke')->table($connector))
        ->assertNotified();

    expect(DB::table('oauth_refresh_tokens')->value('revoked'))->toBeTrue();
});

it('drops a connector once its refresh token has expired too', function (): void {
    $connector = connectorFor($this->user, $this->workspace);
    DB::table('oauth_access_tokens')->where('client_id', $connector->getKey())->update(['expires_at' => now()->subDay()]);
    DB::table('oauth_refresh_tokens')->update(['expires_at' => now()->subDay()]);

    Livewire::test(ManageOAuthConnectors::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$connector]);
});
