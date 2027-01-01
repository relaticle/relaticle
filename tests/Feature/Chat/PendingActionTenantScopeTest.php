<?php

declare(strict_types=1);

use App\Actions\Task\CreateTask;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Bus;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\CustomAttributes\Services\TenantContextService;

beforeEach(function (): void {
    Bus::fake();
});

/**
 * Regression for the chat-approve cross-tenant custom-attribute write (and the 504 it
 * caused at scale).
 *
 * When approve() runs there may be no resolvable tenant context. TenantScope then reads no
 * field definitions, and saveCustomAttributes() would save nothing (it once read EVERY tenant's).
 * PendingActionService::approve() sets the tenant context from the action's workspace before
 * executing.
 *
 * The test invokes the service directly with the tenant context torn down, which
 * faithfully reproduces the no-tenant request (an HTTP feature test cannot, because the
 * test process keeps a Filament tenant resolved, masking the bug).
 */
it('scopes custom-attribute writes to the action tenant when approving a create', function (): void {
    // A second tenant whose Task custom attributes must never be touched.
    $otherWorkspace = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;

    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    $ownTaskFieldCount = CustomAttribute::query()->withoutGlobalScopes()
        ->where('entity_type', 'task')
        ->where('tenant_id', $workspace->getKey())
        ->count();

    $globalTaskFieldCount = CustomAttribute::query()->withoutGlobalScopes()
        ->where('entity_type', 'task')
        ->count();

    // Preconditions: both tenants own Task fields, so an unscoped write would leak.
    expect($ownTaskFieldCount)->toBeGreaterThan(0)
        ->and($globalTaskFieldCount)->toBeGreaterThan($ownTaskFieldCount);

    // An empty custom_attributes map still drives saveCustomAttributes() across every defined field.
    $pending = PendingAction::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => null,
        'message_id' => null,
        'action_class' => CreateTask::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['title' => 'Tenant Scoped Task', 'custom_attributes' => []],
        'display_data' => [],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    // Reproduce the real request condition: no resolvable tenant when the action runs.
    resolve(CurrentWorkspace::class)->forget();
    TenantContextService::setTenantId(null);

    app(PendingActionService::class)->approve($pending, $user);

    $task = Task::query()->withoutGlobalScopes()
        ->where('workspace_id', $workspace->getKey())
        ->where('title', 'Tenant Scoped Task')
        ->sole();

    $otherTenantFieldIds = CustomAttribute::query()->withoutGlobalScopes()
        ->where('tenant_id', $otherWorkspace->getKey())
        ->pluck('id');

    // Correctness: not a single value row written against another tenant's fields.
    $leaked = CustomAttributeValue::query()->withoutGlobalScopes()
        ->where('entity_id', $task->getKey())
        ->whereIn('custom_attribute_id', $otherTenantFieldIds)
        ->count();

    expect($leaked)->toBe(0);

    // Bound: the write touches at most this tenant's own fields, never the global set.
    $written = CustomAttributeValue::query()->withoutGlobalScopes()
        ->where('entity_id', $task->getKey())
        ->count();

    expect($written)->toBeLessThanOrEqual($ownTaskFieldCount);
});
