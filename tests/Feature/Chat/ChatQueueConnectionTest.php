<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Jobs\ProcessChatMessage;

it('rides the chat connection whose retry_after clears the worker timeout', function (): void {
    $retryAfter = (int) config('queue.connections.redis-chat.retry_after');
    $workerTimeouts = collect(config('horizon.environments'))
        ->map(fn (array $supervisors): array => $supervisors['chat-supervisor'] ?? [])
        ->filter();

    expect($retryAfter)->toBeGreaterThanOrEqual(150)
        ->and($workerTimeouts)->not->toBeEmpty();

    foreach ($workerTimeouts as $supervisor) {
        expect($supervisor['connection'])->toBe('redis-chat')
            ->and($retryAfter)->toBeGreaterThan((int) ($supervisor['timeout'] ?? 0));
    }
});

it('dispatches chat turns to the active chat worker', function (string $driver, string $connection): void {
    config(['queue.default' => $driver]);
    Queue::fake([ProcessChatMessage::class]);
    $user = User::factory()->withPersonalWorkspace()->create();

    dispatch(new ProcessChatMessage(
        user: $user,
        workspace: $user->currentWorkspace,
        message: 'hello',
        conversationId: (string) Str::uuid7(),
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
    ));

    Queue::assertPushed(ProcessChatMessage::class, fn (ProcessChatMessage $job): bool => $job->connection === $connection && $job->queue === 'chat');
})->with([
    ['redis', 'redis-chat'],
    ['sync', 'redis-chat'],
    ['cloud', 'cloud'],
]);
