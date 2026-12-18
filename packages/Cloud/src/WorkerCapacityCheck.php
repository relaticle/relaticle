<?php

declare(strict_types=1);

namespace Relaticle\Cloud;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\SupervisorRepository;
use Laravel\Horizon\Events\MasterSupervisorLooped;
use Laravel\Horizon\ProvisioningPlan;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use stdClass;

final class WorkerCapacityCheck extends Check
{
    public static function sample(MasterSupervisorLooped $event): void
    {
        $limit = '/sys/fs/cgroup/memory.max';
        $maximum = is_readable($limit) ? trim((string) file_get_contents($limit)) : 'max';
        if (is_numeric($maximum)) {
            $used = file_get_contents('/sys/fs/cgroup/memory.current');
            if (! is_numeric($used)) {
                return;
            }

            $available = intdiv((int) $maximum - (int) $used, 1024 * 1024);
            $source = '/sys/fs/cgroup/memory.pressure';
        } elseif ($maximum === 'max' && is_readable('/proc/meminfo') && preg_match('/MemAvailable:\s+(\d+)/', (string) file_get_contents('/proc/meminfo'), $matches)) {
            $available = intdiv((int) $matches[1], 1024);
            $source = '/proc/pressure/memory';
        } else {
            return;
        }

        if (! is_readable($source) || ! preg_match('/some avg10=([\d.]+)/', (string) file_get_contents($source), $matches)) {
            return;
        }

        Cache::put("health:memory:{$event->master->name}", [
            'available' => $available,
            'pressure' => (float) $matches[1],
            'release' => config('sentry.release'),
        ], 20);
    }

    public function run(bool $paused = false, ?string $release = null): Result
    {
        $result = Result::make();
        $masters = resolve(MasterSupervisorRepository::class)->all();
        $master = reset($masters);
        $supervisors = resolve(SupervisorRepository::class)->all();
        if (! laravel_cloud() && ! $this->checkProcesses($result, (int) ($master->pid ?? 0), $supervisors)) {
            return $result->failed('Horizon has orphaned processes or its worker tree does not match Redis.');
        }

        if (RateLimiter::tooManyAttempts('health:horizon-starts', 3)) {
            return $result->failed('Horizon started at least three times in five minutes.');
        }

        if (! $master || count($masters) !== 1) {
            return $result->failed('Expected one Horizon master, found '.count($masters).'.');
        }

        $status = $paused ? 'paused' : 'running';
        if ($master->environment !== 'production' || $master->status !== $status) {
            return $result->failed("Expected production Horizon to be {$status}.");
        }

        if (! laravel_cloud()) {
            $sample = Cache::get("health:memory:{$master->name}");
            if (! isset($sample['available'], $sample['pressure'])) {
                return $result->failed('No recent memory reading from Horizon.');
            }

            if ($release !== null && ($sample['release'] ?? null) !== $release) {
                return $result->failed('Horizon is not running the expected release.');
            }

            $result->appendMeta(['available_mib' => $sample['available'], 'pressure' => $sample['pressure']]);
            if ($sample['available'] < 1024 || $sample['pressure'] >= 10) {
                return $result->failed("Horizon has {$sample['available']} MiB available, {$sample['pressure']}% memory stalls over 10s.");
            }
        }

        return $this->checkSupervisors($result, $master->name, $status, $supervisors);
    }

    /** @param array<int, stdClass> $records */
    private function checkSupervisors(Result $result, string $master, string $status, array $records): Result
    {
        $plan = ProvisioningPlan::get($master)->parsed['production'];
        $supervisors = collect($records)->keyBy('name');
        if ($supervisors->count() !== $plan->count()) {
            return $result->failed('Unexpected number of Horizon supervisors.');
        }

        foreach ($plan->groupBy('connection') as $connection => $queues) {
            $paused = Queue::getPausedQueues($connection, $queues->pluck('queue')->unique()->all());
            if ($paused !== []) {
                return $result->failed("Paused queues on {$connection}: ".implode(', ', $paused));
            }
        }

        $workers = 0;
        foreach ($plan as $options) {
            $live = $supervisors->get($options->name);
            if (! $live || $live->master !== $master || $live->status !== $status || (int) $live->options['maxProcesses'] !== $options->maxProcesses) {
                return $result->failed("Check {$options->name} status and limits.");
            }

            $queue = "{$options->connection}:{$options->queue}";
            $count = $live->processes[$queue] ?? 0;
            if (count($live->processes) !== 1 || $count < $options->minProcesses || $count > $options->maxProcesses) {
                return $result->failed("{$options->name} has {$count} workers outside its limits.");
            }

            $oldest = Queue::connection($options->connection)->creationTimeOfOldestPendingJob($options->queue);
            if ($oldest && now()->getTimestamp() - $oldest > config("horizon.waits.{$queue}", 60)) {
                return $result->failed("The oldest job on {$queue} exceeds its wait threshold.");
            }

            $workers += $count;
        }

        $memory = isset($result->meta['available_mib']) ? ", {$result->meta['available_mib']} MiB available" : '';

        return $result->shortSummary("{$workers} workers{$memory}")->ok();
    }

    public static function isStopped(): bool
    {
        return resolve(MasterSupervisorRepository::class)->all() === [] && self::horizonProcesses() === [];
    }

    /** @return list<array<int, string>>|null */
    private static function horizonProcesses(): ?array
    {
        $snapshot = Process::timeout(3)->run(['ps', '-Aww', '-o', 'pid,ppid,rss,args'])->throw()->output();
        if (! preg_match('/^\h*\d+\h+\d+\h+\d+\h+\S/m', $snapshot)) {
            return null;
        }

        preg_match_all('/^\h*(\d+)\h+(\d+)\h+(\d+)\h+\S+\h+(?:\S+\/)?artisan\h+(horizon(?::work|:supervisor)?)(?:\s|$)/m', $snapshot, $processes, PREG_SET_ORDER);

        return $processes;
    }

    /** @param array<int, stdClass> $supervisors */
    private function checkProcesses(Result $result, int $masterPid, array $supervisors): bool
    {
        $masters = [];
        $orphans = [];
        $parents = [];
        $workers = [];
        foreach (self::horizonProcesses() ?? [] as [, $pid, $parent, $memory, $role]) {
            $result->appendMeta(["{$role}:{$pid}:rss_kib" => (int) $memory]);
            if ($role === 'horizon') {
                $masters[] = (int) $pid;
            } elseif ($role === 'horizon:supervisor') {
                $parents[$pid] = (int) $parent;
            } else {
                $workers[$parent] = ($workers[$parent] ?? 0) + 1;
            }

            if ($parent === '1') {
                $orphans[] = $pid;
            }
        }

        $result->appendMeta(['orphan_pids' => implode(',', $orphans), 'live_workers' => array_sum($workers)]);
        $events = '/sys/fs/cgroup/system.slice/relaticle-horizon.service/memory.events';
        if (is_readable($events) && preg_match('/^oom_kill (\d+)/m', (string) file_get_contents($events), $match)) {
            $result->appendMeta(['supervisor_oom_kills' => (int) $match[1]]);
        }

        foreach ($supervisors as $supervisor) {
            $pid = $supervisor->pid;
            if (($parents[$pid] ?? null) !== $masterPid || ($workers[$pid] ?? 0) !== array_sum($supervisor->processes)) {
                return false;
            }

            unset($parents[$pid], $workers[$pid]);
        }

        return $masters === [$masterPid] && $orphans === [] && $parents === [] && $workers === [];
    }
}
