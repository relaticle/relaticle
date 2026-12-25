<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;
use Laravel\Passport\TransientToken as PassportTransientToken;
use League\OAuth2\Server\Exception\OAuthServerException;

mutates(EnsureTokenHasAbility::class, SetApiWorkspaceContext::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

describe('scope catalog', function (): void {
    it('lists the REST, email and MCP scopes', function (): void {
        expect(array_keys(Passport::$scopes ?? []))
            ->toEqualCanonicalizing(['read', 'create', 'update', 'delete', 'email:read', 'email:draft', 'email:send', Registrar::OAUTH_SCOPE]);
    });

    it('gives every REST ability a human-readable description', function (): void {
        foreach (['read', 'create', 'update', 'delete'] as $scope) {
            expect(Passport::$scopes[$scope] ?? null)->toBeString()->not->toBeEmpty();
        }
    });
});

describe('create-scoped oauth token', function (): void {
    beforeEach(function (): void {
        actAsOAuthClient($this->user, ['create'], $this->workspace);
    });

    it('can create a person in the workspace bound to the token', function (): void {
        $this->postJson('/api/v1/people', ['name' => 'Ada Lovelace'])
            ->assertCreated();

        $this->assertDatabaseHas('people', [
            'name' => 'Ada Lovelace',
            'workspace_id' => $this->workspace->getKey(),
        ]);
    });

    it('cannot list people', function (): void {
        $this->getJson('/api/v1/people')->assertForbidden();
    });

    it('cannot update a person', function (): void {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create();

        $this->putJson("/api/v1/people/{$person->id}", ['name' => 'Blocked'])
            ->assertForbidden();
    });

    it('cannot delete a person', function (): void {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create();

        $this->deleteJson("/api/v1/people/{$person->id}")->assertForbidden();
    });
});

describe('read-scoped oauth token', function (): void {
    beforeEach(function (): void {
        actAsOAuthClient($this->user, ['read'], $this->workspace);
    });

    it('can list people', function (): void {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create();

        $response = $this->getJson('/api/v1/people')->assertOk();

        expect(collect($response->json('data'))->pluck('id'))->toContain($person->id);
    });

    it('cannot create a person', function (): void {
        $this->postJson('/api/v1/people', ['name' => 'Blocked'])
            ->assertForbidden();

        $this->assertDatabaseMissing('people', ['name' => 'Blocked']);
    });
});

describe('update- and delete-scoped oauth tokens', function (): void {
    it('can update a person with the update scope', function (): void {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create();

        actAsOAuthClient($this->user, ['update'], $this->workspace);

        $this->putJson("/api/v1/people/{$person->id}", ['name' => 'Renamed'])
            ->assertOk();
    });

    it('can delete a person with the delete scope', function (): void {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create();

        actAsOAuthClient($this->user, ['delete'], $this->workspace);

        $this->deleteJson("/api/v1/people/{$person->id}")->assertNoContent();
    });
});

describe('scope-less oauth token', function (): void {
    beforeEach(function (): void {
        actAsOAuthClient($this->user, [], $this->workspace);
    });

    it('cannot read', function (): void {
        $this->getJson('/api/v1/people')->assertForbidden();
    });

    it('cannot write', function (): void {
        $this->postJson('/api/v1/people', ['name' => 'Blocked'])
            ->assertForbidden();

        $this->assertDatabaseMissing('people', ['name' => 'Blocked']);
    });
});

describe('mcp-only oauth token', function (): void {
    it('cannot reach the REST API with only the mcp scope', function (): void {
        actAsOAuthClient($this->user, [Registrar::OAUTH_SCOPE], $this->workspace);

        $this->getJson('/api/v1/people')->assertForbidden();
        $this->postJson('/api/v1/people', ['name' => 'Blocked'])->assertForbidden();
    });
});

describe('unbound oauth token', function (): void {
    it('is rejected when the token carries no workspace', function (): void {
        actAsOAuthClient($this->user, ['read'], null);

        $this->getJson('/api/v1/people')
            ->assertForbidden()
            ->assertJson(['message' => 'This token has no workspace. Create a new token, or connect the app again, and choose a workspace.']);
    });
});

describe('passport cookie session', function (): void {
    it('is refused as an API credential', function (): void {
        $this->user->withAccessToken(new PassportTransientToken);
        auth()->guard('api')->setUser($this->user);
        auth()->shouldUse('api');

        $this->getJson('/api/v1/people')
            ->assertForbidden()
            ->assertJson(['message' => 'This credential cannot access the API.']);
    });

    it('cannot write either', function (): void {
        $this->user->withAccessToken(new PassportTransientToken);
        auth()->guard('api')->setUser($this->user);
        auth()->shouldUse('api');

        $this->postJson('/api/v1/people', ['name' => 'Blocked'])
            ->assertForbidden()
            ->assertJson(['message' => 'This credential cannot access the API.']);

        $this->assertDatabaseMissing('people', ['name' => 'Blocked']);
    });
});

describe('rejected bearer tokens', function (): void {
    it('does not report an error for a bearer token the OAuth server rejects', function (): void {
        $this->withToken('not-a-real-token')
            ->getJson('/api/v1/people')
            ->assertUnauthorized();

        Exceptions::assertNothingReported();
    });

    it('still reports an OAuth failure that is the server\'s own fault', function (): void {
        report(OAuthServerException::serverError('token issuance blew up'));

        Exceptions::assertReported(OAuthServerException::class);
    });
});
