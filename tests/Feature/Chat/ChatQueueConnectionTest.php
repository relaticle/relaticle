<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Jobs\ProcessChatMessage;

mutates(ProcessChatMessage::class);

it('consumes the same Redis queue as the producer with a reservation longer than the worker timeout', function (): void {
    $retryAfter = (int) config('queue.connections.redis-chat.retry_after');

    expect(config('queue.connections.redis-chat.connection'))->toBe(config('queue.connections.redis.connection'))
        ->and($retryAfter)->toBeGreaterThanOrEqual(150);

    foreach (['production', 'local'] as $environment) {
        $supervisor = config("horizon.environments.{$environment}.chat-supervisor");

        expect($supervisor['connection'])->toBe('redis-chat')
            ->and($supervisor['queue'])->toBe(['chat'])
            ->and($supervisor['timeout'])->toBeGreaterThan(ProcessChatMessage::TIMEOUT_SECONDS)
            ->and($retryAfter)->toBeGreaterThan($supervisor['timeout']);
    }
});

it('dispatches turns to the chat queue on the default connection', function (string $connection): void {
    config(['queue.default' => $connection]);
    Queue::fake([ProcessChatMessage::class]);
    $user = User::factory()->withPersonalWorkspace()->create();

    dispatch(new ProcessChatMessage(
        user: $user,
        workspace: $user->currentWorkspace,
        message: 'hello',
        conversationId: (string) Str::uuid7(),
        resolved: ['provider' => 'anthropic', 'model' => 'claude-sonnet-4-6', 'id' => 'claude-sonnet-4-6', 'source' => 'auto'],
    ));

    Queue::assertPushedOn('chat', ProcessChatMessage::class, fn (ProcessChatMessage $job): bool => $job->connection === null);
})->with(['redis', 'sync', 'cloud']);
