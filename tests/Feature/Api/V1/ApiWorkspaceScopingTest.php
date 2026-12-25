<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;

mutates(SetApiWorkspaceContext::class);

beforeEach(function () {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

it('uses current workspace by default', function (): void {
    actingWithToken($this->user);

    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $response = $this->getJson('/api/v1/companies');

    $response->assertOk();

    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($company->id);
});

it('keeps each workspace to itself across sequential requests in one process', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $ownCompany = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $otherCompany = Company::factory()->recycle([$otherUser, $otherUser->personalWorkspace()])->create();

    actingWithToken($this->user);
    $this->getJson("/api/v1/companies/{$ownCompany->id}")->assertOk();
    $this->getJson("/api/v1/companies/{$otherCompany->id}")->assertNotFound();

    actingWithToken($otherUser);
    $this->getJson("/api/v1/companies/{$otherCompany->id}")->assertOk();
    $this->getJson("/api/v1/companies/{$ownCompany->id}")->assertNotFound();

    expect(resolve(CurrentWorkspace::class)->get())->toBeNull();
});

it('leaves user queries unscoped once an api request ends', function (): void {
    $outsider = User::factory()->withPersonalWorkspace()->create();

    actingWithToken($this->user);
    $this->getJson('/api/v1/user')->assertOk();

    expect(User::query()->whereKey($outsider->getKey())->exists())->toBeTrue();
});

it('keeps writing to the workspace the token was made in after its holder switches workspace', function (): void {
    $otherWorkspace = Workspace::factory()->create();
    $this->user->workspaces()->attach($otherWorkspace, ['role' => WorkspaceRole::Admin->value]);

    $token = $this->user->createToken('lead-import')->plainTextToken;
    $this->user->fresh()->switchWorkspace($otherWorkspace);

    $id = $this->withToken($token)
        ->postJson('/api/v1/companies', ['name' => 'Lead'])
        ->assertCreated()
        ->json('data.id');

    $this->assertDatabaseHas('companies', ['id' => $id, 'workspace_id' => $this->workspace->id]);
});

it('refuses a token without a workspace, whatever workspace the request names', function (): void {
    $token = $this->user->createToken('legacy');
    DB::table('personal_access_tokens')->where('id', $token->accessToken->getKey())->update(['workspace_id' => null]);

    $this->withToken($token->plainTextToken)
        ->getJson('/api/v1/companies', ['X-Workspace-Id' => $this->workspace->id])
        ->assertForbidden()
        ->assertJson(['message' => 'This token has no workspace. Create a new token, or connect the app again, and choose a workspace.']);
});

it('returns 403 when user has no workspace', function (): void {
    $userWithoutWorkspace = User::factory()->create();
    $userWithoutWorkspace->current_workspace_id = null;
    $userWithoutWorkspace->save();

    actingWithToken($userWithoutWorkspace);

    $this->getJson('/api/v1/companies')
        ->assertForbidden();
});

describe('expired token', function (): void {
    it('returns 401 for an expired token', function (): void {
        $newToken = $this->user->createToken('expired', ['*'], now()->subHour());
        $newToken->accessToken->fill(['workspace_id' => $this->workspace->id])->save();

        $this->withToken($newToken->plainTextToken)
            ->getJson('/api/v1/companies')
            ->assertUnauthorized();
    });
});

describe('token-based workspace scoping', function (): void {
    it('resolves workspace context from token workspace_id', function (): void {
        $otherWorkspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($otherWorkspace, ['role' => WorkspaceRole::Member->value]);

        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => $otherWorkspace->id]));
        Company::factory()->recycle([$this->user, $this->workspace])->create();

        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'workspace-scoped',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $otherWorkspace->id,
        ]);

        $plainToken = "{$token->id}|{$raw}";

        $response = $this->withToken($plainToken)
            ->getJson('/api/v1/companies');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        expect($ids)->toContain($otherCompany->id);
    });

    it('ignores X-Workspace-Id header when token has workspace_id', function (): void {
        $otherWorkspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($otherWorkspace, ['role' => WorkspaceRole::Member->value]);

        $otherCompany = Company::withoutEvents(fn () => Company::factory()->create(['workspace_id' => $otherWorkspace->id]));
        Company::factory()->recycle([$this->user, $this->workspace])->create();

        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'workspace-scoped',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $otherWorkspace->id,
        ]);

        $plainToken = "{$token->id}|{$raw}";

        $response = $this->withToken($plainToken)
            ->getJson('/api/v1/companies', ['X-Workspace-Id' => $this->workspace->id]);

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        expect($ids)->toContain($otherCompany->id);
    });
});

describe('revoked workspace membership', function (): void {
    it('rejects token when user no longer belongs to the token workspace', function (): void {
        $otherWorkspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($otherWorkspace, ['role' => WorkspaceRole::Member->value]);

        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'workspace-scoped',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $otherWorkspace->id,
        ]);

        $this->user->workspaces()->detach($otherWorkspace);

        $plainToken = "{$token->id}|{$raw}";

        $this->withToken($plainToken)
            ->getJson('/api/v1/companies')
            ->assertForbidden();
    });
});

describe('switchWorkspace regression', function (): void {
    it('does not persist current_workspace_id to database on API call', function (): void {
        $otherWorkspace = Workspace::factory()->create();
        $this->user->workspaces()->attach($otherWorkspace, ['role' => WorkspaceRole::Member->value]);

        $this->user->switchWorkspace($this->workspace);
        $originalWorkspaceId = $this->user->fresh()->current_workspace_id;

        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'workspace-scoped',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $otherWorkspace->id,
        ]);

        $plainToken = "{$token->id}|{$raw}";

        $this->withToken($plainToken)
            ->getJson('/api/v1/companies')
            ->assertOk();

        expect($this->user->fresh()->current_workspace_id)->toBe($originalWorkspaceId);
    });
});

describe('/api/v1/user endpoint', function (): void {
    it('returns current authenticated user', function (): void {
        actingWithToken($this->user);

        $this->getJson('/api/v1/user')
            ->assertOk()
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('data.id', (string) $this->user->id)
                ->where('data.type', 'users')
                ->where('data.attributes.name', $this->user->name)
                ->where('data.attributes.email', $this->user->email)
                ->missing('data.attributes.password')
                ->etc()
            );
    });

    it('requires authentication', function (): void {
        $this->getJson('/api/v1/user')
            ->assertUnauthorized();
    });
});

describe('workspace members', function (): void {
    it('resolves a related user only when they belong to the workspace', function (string $candidate, bool $visible): void {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member);

        $accountOwner = match ($candidate) {
            'owner' => $this->user,
            'member' => $member,
            'outsider' => User::factory()->create(),
        };

        $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['account_owner_id' => $accountOwner->id]);

        actingWithToken($this->user);

        $included = collect($this->getJson("/api/v1/companies/{$company->id}?include=accountOwner")->assertOk()->json('included'))->pluck('id');

        expect($included->contains($accountOwner->id))->toBe($visible);
    })->with([
        'workspace owner' => ['owner', true],
        'pivot member' => ['member', true],
        'outsider' => ['outsider', false],
    ]);
});
