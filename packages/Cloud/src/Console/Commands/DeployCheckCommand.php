<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\ProvisioningPlan;
use Laravel\Horizon\SupervisorOptions;
use Relaticle\Cloud\WorkerCapacityCheck;
use Spatie\CpuLoadHealthCheck\CpuLoadCheck;
use Spatie\Health\Checks\Checks\PingCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Facades\Health;

#[Signature('deploy:check {--draining} {--paused} {--stopped} {--release= : Expected replacement worker release} {--since= : Require page checks and queue heartbeats after this Unix timestamp}')]
#[Description('Check the database, scheduler and Horizon before a release or cutover')]
final class DeployCheckCommand extends Command
{
    private const int RETRY = 75;

    public function handle(): int
    {
        if (! config('app.health_checks_enabled')) {
            $this->fail('Enable health checks before deploying. The queue heartbeat and page checks are disabled.');
        }

        DB::selectOne('select 1');

        $cpu = Health::registeredChecks()->whereInstanceOf(CpuLoadCheck::class)->sole()->run();
        if ($cpu->status->value !== 'ok') {
            $this->fail($cpu->getNotificationMessage());
        }

        $maintenance = $this->option('draining') || $this->option('paused') || $this->option('stopped');
        $release = $this->option('release');
        if ($release !== null && blank($release)) {
            $this->error('A release identifier is required.');

            return self::INVALID;
        }

        if (Cache::get('illuminate:schedule:paused', false) !== ($maintenance || $release !== null)) {
            $this->fail('Unexpected scheduler pause state.');
        }

        if (app()->isDownForMaintenance() !== (bool) $this->option('stopped')) {
            $this->fail('Unexpected maintenance state.');
        }

        if ($this->option('stopped')) {
            return $this->shutdownStatus();
        }

        $result = WorkerCapacityCheck::new()->run((bool) $this->option('paused'), $release);
        if ($result->status->value !== 'ok') {
            $this->fail($result->getNotificationMessage());
        }

        if ($maintenance && $this->queuedJobs() > 0) {
            $this->error('Redis still holds jobs. Do not start the data copy.');

            return $this->option('draining') ? self::RETRY : self::FAILURE;
        }

        $since = $this->option('since');
        $status = $since === null ? self::SUCCESS : $this->recoveryStatus((int) $since);
        if ($status === self::SUCCESS) {
            $this->info('Ready: '.$result->getShortSummary());
        }

        return $status;
    }

    private function shutdownStatus(): int
    {
        if (! WorkerCapacityCheck::isStopped() || $this->queuedJobs() > 0) {
            $this->fail('Maintenance, shutdown or queue drain incomplete.');
        }

        $this->info('Ready: maintenance active, Horizon stopped and queues empty');

        return self::SUCCESS;
    }

    private function queuedJobs(): int
    {
        $jobs = 0;
        $plan = ProvisioningPlan::get('cutover')->parsed['production'];
        $queues = $plan->keyBy(fn (SupervisorOptions $options): string => "{$options->connection}:{$options->queue}");
        foreach ($queues as $name => $options) {
            // Redis counts ready, reserved and delayed jobs in one Lua call, even while jobs change state.
            $size = Queue::connection($options->connection)->size($options->queue);
            $this->line("{$name}: {$size}");
            $jobs += $size;
        }

        return $jobs;
    }

    private function recoveryStatus(int $since): int
    {
        $checks = Health::registeredChecks()->whereInstanceOf(QueueCheck::class);
        foreach (['default', 'imports'] as $queue) {
            $check = $checks->first(fn (QueueCheck $check): bool => in_array($queue, $check->getQueues(), true));
            if (! $check) {
                $this->fail("Missing heartbeat check for {$queue}.");
            }

            $heartbeat = Cache::store($check->getCacheStoreName())->get($check->getHeartbeatCacheKey($queue));
            if ($since <= 0 || ! is_numeric($heartbeat) || $heartbeat < max($since, now()->getTimestamp() - 120)) {
                $this->error("Waiting for a new heartbeat on {$queue}.");

                return self::RETRY;
            }
        }

        $pages = Health::registeredChecks()->whereInstanceOf(PingCheck::class);
        if ($pages->count() !== 2 || ! $pages->every(fn (PingCheck $page): bool => $page->run()->status->value === 'ok')) {
            $this->fail('Customer page checks failed or are missing.');
        }

        return self::SUCCESS;
    }
}
