<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * @param  array<string, float|int>  $previous
 * @param  array<string, array<string, float|int>>  $shards
 * @return array{timings: array<string, float|int>, gate: int|null, errors: string}
 */
function recordShardTimings(array $previous, array $shards): array
{
    $root = sys_get_temp_dir().'/relaticle-shard-timings-'.bin2hex(random_bytes(8));
    $script = "{$root}/bin/shard-timings.php";
    $recording = "{$root}/tests/.pest/shards.json";
    $files = new Filesystem;

    $files->ensureDirectoryExists(dirname($script));
    $files->ensureDirectoryExists(dirname($recording));
    $files->copy(dirname(__DIR__, 2).'/bin/shard-timings.php', $script);

    if ($previous !== []) {
        $files->put($recording, json_encode(['timings' => $previous], JSON_THROW_ON_ERROR));
    }

    foreach ($shards as $shard => $classes) {
        $suites = '';

        foreach ($classes as $class => $seconds) {
            $suites .= "<testsuite name=\"{$class}\" file=\"tests/Example.php\" time=\"{$seconds}\"><testcase name=\"it runs\" class=\"{$class}\" time=\"{$seconds}\"/></testsuite>";
        }

        $files->ensureDirectoryExists("{$root}/junit/{$shard}");
        $files->put("{$root}/junit/{$shard}/junit.xml", "<testsuites><testsuite name=\"\">{$suites}</testsuite></testsuites>");
    }

    try {
        (new Process([PHP_BINARY, $script, "{$root}/junit"]))->mustRun();

        $gate = new Process([PHP_BINARY, $script, '--over-budget']);
        $gate->run();

        return [
            'timings' => json_decode($files->get($recording), true, flags: JSON_THROW_ON_ERROR)['timings'],
            'gate' => $gate->getExitCode(),
            'errors' => $gate->getOutput(),
        ];
    } finally {
        $files->deleteDirectory($root);
    }
}

/**
 * @return array<string, array<string, float|int>>
 */
function browserShardsAtTheirUsualPace(): array
{
    return [
        'junit-browser-1' => ['Tests\Browser\BoardTest' => 80, 'Tests\Browser\MenusTest' => 40, 'Tests\Browser\ViewsTest' => 20],
        'junit-browser-2' => ['Tests\Browser\FilterTest' => 70, 'Tests\Browser\ColumnsTest' => 50, 'Tests\Browser\ChatTest' => 30],
        'junit-browser-3' => ['Tests\Browser\DocsTest' => 60, 'Tests\Browser\ImportTest' => 45, 'Tests\Browser\AuthTest' => 25],
    ];
}

it('scales a shard on a slow runner back to its usual pace before the budget is checked', function (): void {
    $usual = browserShardsAtTheirUsualPace();

    $run = recordShardTimings(array_merge(...array_values($usual)), [
        ...$usual,
        'junit-browser-1' => [
            'Tests\Browser\BoardTest' => 136,
            'Tests\Browser\MenusTest' => 68,
            'Tests\Browser\ViewsTest' => 34,
            'Tests\Browser\NewTest' => 170,
        ],
    ]);

    expect($run['gate'])->toBe(0)
        ->and($run['timings']['Tests\Browser\BoardTest'])->toEqualWithDelta(80, 0.01)
        ->and($run['timings']['Tests\Browser\NewTest'])->toEqualWithDelta(100, 0.01)
        ->and($run['timings']['Tests\Browser\FilterTest'])->toEqualWithDelta(70, 0.01);
});

it('fails a class that outgrew its budget while the rest of its shard kept pace', function (): void {
    $usual = browserShardsAtTheirUsualPace();

    $run = recordShardTimings(array_merge(...array_values($usual)), [
        ...$usual,
        'junit-browser-1' => ['Tests\Browser\BoardTest' => 140, 'Tests\Browser\MenusTest' => 40, 'Tests\Browser\ViewsTest' => 20],
    ]);

    expect($run['gate'])->toBe(1)
        ->and($run['errors'])->toContain('Tests\Browser\BoardTest ran 140s')
        ->and($run['timings']['Tests\Browser\BoardTest'])->toEqualWithDelta(140, 0.01);
});

it('fails a class past its budget when every Browser shard slowed down together', function (): void {
    $usual = browserShardsAtTheirUsualPace();
    $testShards = [
        'junit-tests-1' => ['Tests\Feature\ApiTest' => 90],
        'junit-tests-2' => ['Tests\Feature\ChatTest' => 80],
        'junit-tests-3' => ['Tests\Feature\ImportTest' => 70],
        'junit-tests-4' => ['Tests\Feature\AuthTest' => 60],
    ];

    $run = recordShardTimings(
        array_merge(...array_values($usual), ...array_values($testShards)),
        [
            ...array_map(fn (array $classes): array => array_map(fn (int $seconds): float => $seconds * 1.5, $classes), $usual),
            ...$testShards,
        ],
    );

    expect($run['gate'])->toBe(1)
        ->and($run['errors'])->toContain('Tests\Browser\BoardTest ran 120s')
        ->and($run['timings']['Tests\Browser\BoardTest'])->toEqualWithDelta(120, 0.01);
});

it('passes a class that ran within its budget on a fast runner', function (): void {
    $usual = browserShardsAtTheirUsualPace();

    $run = recordShardTimings(
        [...array_merge(...array_values($usual)), 'Tests\Browser\BoardTest' => 125, 'Tests\Browser\MenusTest' => 50, 'Tests\Browser\ViewsTest' => 25],
        [
            ...$usual,
            'junit-browser-1' => ['Tests\Browser\BoardTest' => 100, 'Tests\Browser\MenusTest' => 40, 'Tests\Browser\ViewsTest' => 20],
        ],
    );

    expect($run['gate'])->toBe(0)
        ->and($run['timings']['Tests\Browser\BoardTest'])->toEqualWithDelta(100, 0.01);
});

it('records the times as they ran when no earlier recording exists', function (): void {
    $run = recordShardTimings([], [
        ...browserShardsAtTheirUsualPace(),
        'junit-browser-1' => ['Tests\Browser\BoardTest' => 136, 'Tests\Browser\MenusTest' => 68, 'Tests\Browser\ViewsTest' => 34],
    ]);

    expect($run['gate'])->toBe(1)
        ->and($run['timings']['Tests\Browser\BoardTest'])->toEqualWithDelta(136, 0.01)
        ->and($run['timings']['Tests\Browser\FilterTest'])->toEqualWithDelta(70, 0.01);
});
