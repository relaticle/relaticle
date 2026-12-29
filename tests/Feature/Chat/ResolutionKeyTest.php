<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\Chat\Jobs\ProcessChatMessage;

it('derives a stable resolution key from the turn id', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;

    $job = new ProcessChatMessage(
        user: $user,
        workspace: $workspace,
        message: 'hi',
        conversationId: 'c-1',
        resolved: ['provider' => null, 'model' => 'auto', 'id' => null, 'source' => 'auto'],
        turnId: '01TURNAAAAAAAAAAAAAAAAAAAA',
    );

    $resolutionKey = (fn (): string => $this->resolutionKey())->call($job);

    expect($resolutionKey)->toBe('resolve-01TURNAAAAAAAAAAAAAAAAAAAA');
});
