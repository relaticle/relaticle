<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Models\Company;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Http\RequestAbility;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\TransientToken;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(
    ForceJsonResponse::class,
    RequestAbility::class,
    SetApiWorkspaceContext::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

describe('ForceJsonResponse', function (): void {
    it('returns JSON even without Accept header', function (): void {
        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        $response = $this->withToken($token)
            ->get('/api/v1/companies');

        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('json');
    });

    it('returns JSON validation error without Accept header', function (): void {
        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        $response = $this->withToken($token)
            ->post('/api/v1/companies', []);

        $response->assertUnprocessable();
        expect($response->headers->get('Content-Type'))->toContain('json');
    });
});

describe('rate limiting', function (): void {
    it('returns 429 after exceeding threshold', function (): void {
        RateLimiter::for('api', fn () => Limit::perMinute(3)->by($this->user->id));

        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        for ($i = 0; $i < 3; $i++) {
            $this->withToken($token)
                ->getJson('/api/v1/companies')
                ->assertOk();
        }

        $this->withToken($token)
            ->getJson('/api/v1/companies')
            ->assertTooManyRequests();
    });

    it('enforces separate write rate limit', function (): void {
        RateLimiter::for('api', function (): array {
            return [
                Limit::perMinute(100)->by('workspace:test'),
                Limit::perMinute(2)->by('token:test:write'),
            ];
        });

        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/companies', ['name' => 'A'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/v1/companies', ['name' => 'B'])
            ->assertCreated();

        $this->withToken($token)
            ->postJson('/api/v1/companies', ['name' => 'C'])
            ->assertTooManyRequests();
    });
});

describe('rate limit headers', function (): void {
    it('counts a filter query in the read bucket and a write in the write bucket', function (): void {
        $token = $this->user->createToken('test', ['*'])->plainTextToken;
        $limit = fn (string $method, string $uri, array $body = []): int => (int) $this->withToken($token)
            ->json($method, $uri, $body)
            ->headers->get('X-RateLimit-Limit');

        expect($limit('GET', '/api/v1/companies'))->toBe(300)
            ->and($limit('POST', '/api/v1/companies/query'))->toBe(300)
            ->and($limit('POST', '/api/v1/companies', ['name' => 'Acme']))->toBe(60);
    });

    it('reports the limit and remaining budget on every authenticated response', function (): void {
        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/companies')
            ->assertOk();

        expect((int) $response->headers->get('X-RateLimit-Limit'))->toBeGreaterThan(0)
            ->and((int) $response->headers->get('X-RateLimit-Remaining'))->toBeLessThan((int) $response->headers->get('X-RateLimit-Limit'));
    });

    it('tells a throttled client how long to wait', function (): void {
        RateLimiter::for('api', fn () => Limit::perMinute(1)->by($this->user->id));

        $token = $this->user->createToken('test', ['*'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/companies')->assertOk();

        $response = $this->withToken($token)
            ->getJson('/api/v1/companies')
            ->assertTooManyRequests()
            ->assertJsonStructure(['message']);

        expect((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)
            ->and($response->headers->get('X-RateLimit-Remaining'))->toBe('0');
    });

    it('multiplies the API and MCP limits by the plan throughput', function (Plan $plan, int $factor): void {
        $this->user->currentWorkspace->forceFill(['plan' => $plan])->save();

        $read = Request::create('/api/v1/companies')->setUserResolver(fn (): User => $this->user);
        $write = Request::create('/api/v1/companies', 'POST')->setUserResolver(fn (): User => $this->user);
        $maxAttempts = fn (array $limits): array => array_map(fn (Limit $limit): int => $limit->maxAttempts, $limits);

        expect($maxAttempts(RateLimiter::limiter('api')($read)))->toBe([600 * $factor, 300 * $factor])
            ->and($maxAttempts(RateLimiter::limiter('api')($write)))->toBe([600 * $factor, 60 * $factor])
            ->and(RateLimiter::limiter('mcp')($read)->maxAttempts)->toBe(120 * $factor);
    })->with([
        'Pro' => [Plan::Pro, 1],
        'Scale' => [Plan::Scale, 3],
        'Enterprise' => [Plan::Enterprise, 10],
    ]);

    it('reads the plan throughput from the workspace the token is pinned to, not the one open in the browser', function (): void {
        $scaleWorkspace = Workspace::factory()->create(['plan' => Plan::Scale]);
        $scaleWorkspace->users()->attach($this->user, ['role' => 'admin']);
        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'scale',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $scaleWorkspace->id,
        ]);

        $response = $this->withToken("{$token->id}|{$raw}")->getJson('/api/v1/companies')->assertOk();

        expect($this->user->fresh()->current_workspace_id)->toBe($this->workspace->id)
            ->and((int) $response->headers->get('X-RateLimit-Limit'))->toBe(300 * Plan::Scale->throughputMultiplier());
    });
});

describe('session credentials', function (): void {
    it('refuses a session that carries no token', function (): void {
        $this->user->withAccessToken(new TransientToken);
        auth()->guard('sanctum')->setUser($this->user);
        auth()->shouldUse('sanctum');

        $this->getJson('/api/v1/companies')
            ->assertForbidden()
            ->assertJson(['message' => 'This credential cannot access the API.']);
    });
});

describe('real-token middleware chain', function (): void {
    it('authenticates and scopes via real bearer token through full middleware stack', function (): void {
        $companies = Company::factory()->recycle([$this->user, $this->workspace])->count(2)->create();

        $raw = Str::random(40);
        $token = $this->user->tokens()->create([
            'name' => 'full-stack-test',
            'token' => hash('sha256', $raw),
            'abilities' => ['*'],
            'workspace_id' => $this->workspace->id,
        ]);

        $plainToken = "{$token->id}|{$raw}";

        $response = $this->withToken($plainToken)
            ->getJson('/api/v1/companies');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        expect($ids)->toContain($companies[0]->id);
        expect($ids)->toContain($companies[1]->id);
        expect($response->headers->get('Content-Type'))->toContain('json');
    });

    it('rejects request with invalid bearer token', function (): void {
        $this->withToken('invalid-token')
            ->getJson('/api/v1/companies')
            ->assertUnauthorized();
    });

    it('rejects a personal access token minted for a tokenable outside the users provider', function (): void {
        $admin = SystemAdministrator::factory()->create(['role' => SystemAdministratorRole::SuperAdministrator]);
        $token = Str::random(40);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => $admin->getMorphClass(),
            'tokenable_id' => $admin->getKey(),
            'name' => 'blog-token',
            'token' => hash('sha256', $token),
            'abilities' => '["posts:read"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/companies')
            ->assertUnauthorized();
    });
});
