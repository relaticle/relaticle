<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Http\Middleware\HandleIdempotencyKey;
use App\Models\Note;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Cache;

mutates(HandleIdempotencyKey::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
});

it('replays a successful create response without creating duplicate records', function (): void {
    actingWithToken($this->user);

    $first = $this->withHeader('Idempotency-Key', 'task-sync-001')
        ->postJson('/api/v1/tasks', ['title' => 'Follow up with Acme'])
        ->assertCreated()
        ->assertHeader('Idempotency-Key', 'task-sync-001')
        ->assertHeaderMissing('Idempotency-Replayed');

    $second = $this->withHeader('Idempotency-Key', 'task-sync-001')
        ->postJson('/api/v1/tasks', ['title' => 'Follow up with Acme'])
        ->assertCreated()
        ->assertHeader('Idempotency-Key', 'task-sync-001')
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->where('title', 'Follow up with Acme')->count())->toBe(1);
});

it('matches reordered payload keys when replaying an idempotent request', function (): void {
    actingWithToken($this->user);

    $first = $this->withHeader('Idempotency-Key', 'task-order-001')
        ->postJson('/api/v1/tasks', [
            'title' => 'Send deck',
            'custom_attributes' => ['priority' => 'High', 'status' => 'To do'],
        ])
        ->assertCreated();

    $second = $this->withHeader('Idempotency-Key', 'task-order-001')
        ->postJson('/api/v1/tasks', [
            'custom_attributes' => ['status' => 'To do', 'priority' => 'High'],
            'title' => 'Send deck',
        ])
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'));
});

it('rejects reusing an idempotency key with a different payload', function (): void {
    actingWithToken($this->user);

    $this->withHeader('Idempotency-Key', 'task-mismatch-001')
        ->postJson('/api/v1/tasks', ['title' => 'First title'])
        ->assertCreated();

    $this->withHeader('Idempotency-Key', 'task-mismatch-001')
        ->postJson('/api/v1/tasks', ['title' => 'Different title'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Idempotency-Key has already been used with a different request payload.');

    expect(Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->where('title', 'Different title')->count())->toBe(0);
});

it('isolates idempotency keys across workspaces', function (): void {
    actingWithToken($this->user);

    $first = $this->withHeader('Idempotency-Key', 'shared-key-001')
        ->postJson('/api/v1/tasks', ['title' => 'Shared title'])
        ->assertCreated();

    $otherWorkspace = Workspace::factory()->create();
    $otherWorkspace->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);
    $this->user->fresh()->switchWorkspace($otherWorkspace);
    actingWithToken($this->user->fresh());

    $second = $this->withHeader('Idempotency-Key', 'shared-key-001')
        ->postJson('/api/v1/tasks', ['title' => 'Shared title'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotency-Replayed');

    expect($second->json('data.id'))->not->toBe($first->json('data.id'));
});

it('isolates idempotency keys across members of one workspace', function (): void {
    actingWithToken($this->user);

    $this->withHeader('Idempotency-Key', 'member-key-001')
        ->postJson('/api/v1/tasks', ['title' => 'Call the supplier'])
        ->assertCreated();

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    actingWithToken($viewer->fresh());

    $this->withHeader('Idempotency-Key', 'member-key-001')
        ->postJson('/api/v1/tasks', ['title' => 'Call the supplier'])
        ->assertForbidden()
        ->assertHeaderMissing('Idempotency-Replayed');
});

it('isolates idempotency keys across endpoints', function (): void {
    actingWithToken($this->user);

    $taskResponse = $this->withHeader('Idempotency-Key', 'endpoint-key-001')
        ->postJson('/api/v1/tasks', ['title' => 'Cross endpoint'])
        ->assertCreated();

    $noteResponse = $this->withHeader('Idempotency-Key', 'endpoint-key-001')
        ->postJson('/api/v1/notes', ['title' => 'Cross endpoint'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotency-Replayed');

    expect($noteResponse->json('data.id'))->not->toBe($taskResponse->json('data.id'))
        ->and(Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id)->where('title', 'Cross endpoint')->count())->toBe(1);
});

it('does not cache failed validation responses so callers can fix and retry with the same key', function (): void {
    actingWithToken($this->user);

    $this->withHeader('Idempotency-Key', 'retry-after-422')
        ->postJson('/api/v1/tasks', [])
        ->assertUnprocessable();

    $this->withHeader('Idempotency-Key', 'retry-after-422')
        ->postJson('/api/v1/tasks', ['title' => 'Fixed payload'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotency-Replayed');
});

it('returns 409 conflict when an identical idempotency key is already in progress', function (): void {
    actingWithToken($this->user);

    $cacheKey = 'api:idempotency:'.hash('sha256', implode('|', [
        $this->workspace->id,
        $this->user->id,
        'POST',
        'api/v1/tasks',
        'in-flight-key',
    ]));

    $lock = Cache::lock("{$cacheKey}:lock", 30);
    expect($lock->get())->toBeTrue();

    try {
        $this->withHeader('Idempotency-Key', 'in-flight-key')
            ->postJson('/api/v1/tasks', ['title' => 'Concurrent task'])
            ->assertConflict()
            ->assertHeader('Retry-After', '1');
    } finally {
        $lock->release();
    }
});

it('rejects blank or oversized idempotency keys', function (string $key): void {
    actingWithToken($this->user);

    $this->withHeader('Idempotency-Key', $key)
        ->postJson('/api/v1/tasks', ['title' => 'Invalid key'])
        ->assertUnprocessable();
})->with([
    'blank' => ['   '],
    'too long' => [str_repeat('a', 256)],
]);

it('does not cache POST query endpoints', function (): void {
    actingWithToken($this->user);

    $this->withHeader('Idempotency-Key', 'query-key-001')
        ->postJson('/api/v1/tasks/query', [])
        ->assertOk()
        ->assertHeaderMissing('Idempotency-Key')
        ->assertHeaderMissing('Idempotency-Replayed');

    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'New task after query']);

    $this->withHeader('Idempotency-Key', 'query-key-001')
        ->postJson('/api/v1/tasks/query', [])
        ->assertOk()
        ->assertHeaderMissing('Idempotency-Replayed')
        ->assertSee('New task after query');
});
