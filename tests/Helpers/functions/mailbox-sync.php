<?php

declare(strict_types=1);

use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Testing\Fakes\BatchFake;
use Laravel\SerializableClosure\SerializableClosure;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;

function syncDeltaOf(ConnectedAccount $account, array $messageIds, string $from = 'old-cursor', string $to = 'new-cursor'): void
{
    $service = Mockery::mock(MailServiceInterface::class);
    $service->shouldReceive('fetchDelta')->with($from)->andReturn(new MailDeltaResult(
        messageIds: collect($messageIds),
        readMessageIds: collect([]),
        newCursor: $to,
    ));

    $factory = Mockery::mock(MailServiceFactoryInterface::class);
    $factory->shouldReceive('make')->andReturn($service);
    app()->instance(MailServiceFactoryInterface::class, $factory);

    (new IncrementalEmailSyncJob($account))->handle($factory);
}

function failStoringMessage(ConnectedAccount $account, string $messageId, int $syncs): void
{
    foreach (range(1, $syncs) as $ignored) {
        (new StoreEmailJob($account, $messageId))->failed(new RuntimeException('Unparseable message'));
    }
}

function completeIncrementalEmailBatch(int $failedJobs = 0): void
{
    Bus::assertBatched(function (PendingBatch $batch) use ($failedJobs): bool {
        foreach ($batch->finallyCallbacks() as $callback) {
            $closure = $callback instanceof SerializableClosure ? $callback->getClosure() : $callback;
            $closure(new BatchFake(
                id: 'batch-1',
                name: 'Incremental sync',
                totalJobs: $batch->jobs->count(),
                pendingJobs: 0,
                failedJobs: $failedJobs,
                failedJobIds: array_fill(0, $failedJobs, 'failed-job'),
                options: [],
                createdAt: now()->toImmutable(),
            ));
        }

        return true;
    });
}
