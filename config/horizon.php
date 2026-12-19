<?php

declare(strict_types=1);

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Domain
    |--------------------------------------------------------------------------
    |
    | This is the subdomain where Horizon will be accessible from. If this
    | setting is null, Horizon will reside under the same domain as the
    | application. Otherwise, this value will serve as the subdomain.
    |
    */

    'domain' => env('HORIZON_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Path
    |--------------------------------------------------------------------------
    |
    | This is the URI path where Horizon will be accessible from. Feel free
    | to change this path to anything you like. Note that the URI will not
    | affect the paths of its internal API that aren't exposed to users.
    |
    */

    'path' => env('HORIZON_PATH', 'horizon'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection
    |--------------------------------------------------------------------------
    |
    | This is the name of the Redis connection where Horizon will store the
    | meta information required for it to function. It includes the list
    | of supervisors, failed jobs, job metrics, and other information.
    |
    */

    'use' => 'default',

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Prefix
    |--------------------------------------------------------------------------
    |
    | This prefix will be used when storing all Horizon data in Redis. You
    | may modify the prefix when you are running multiple installations
    | of Horizon on the same server so that they don't have problems.
    |
    */

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug((string) env('APP_NAME', 'laravel'), '_').'_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    |
    | These middleware will get attached onto each Horizon route, giving you
    | the chance to add your own middleware to this list or change any of
    | the existing middleware. Or, you can simply stick with this list.
    |
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds
    |--------------------------------------------------------------------------
    |
    | This option allows you to configure when the LongWaitDetected event
    | will be fired. Every connection / queue combination may have its
    | own, unique threshold (in seconds) before this event is fired.
    |
    */

    'waits' => [
        'redis:default' => 60,
        'redis:imports' => 120,
        'redis:enrichment' => 120,
        'redis:emails-sync' => 300,
        'redis:emails-import' => 3600,
        'redis-chat:chat' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    |
    | Here you can configure for how long (in minutes) you desire Horizon to
    | persist the recent and failed jobs. Typically, recent jobs are kept
    | for one hour while all failed jobs are stored for an entire week.
    |
    */

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    /*
    |--------------------------------------------------------------------------
    | Silenced Jobs
    |--------------------------------------------------------------------------
    |
    | Silencing a job will instruct Horizon to not place the job in the list
    | of completed jobs within the Horizon dashboard. This setting may be
    | used to fully remove any noisy jobs from the completed jobs list.
    |
    */

    'silenced' => [
        // App\Jobs\ExampleJob::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Metrics
    |--------------------------------------------------------------------------
    |
    | Here you can configure how many snapshots should be kept to display in
    | the metrics graph. This will get used in combination with Horizon's
    | `horizon:snapshot` schedule to define how long to retain metrics.
    |
    */

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Termination
    |--------------------------------------------------------------------------
    |
    | When this option is enabled, Horizon's "terminate" command will not
    | wait on all of the workers to terminate unless the --wait option
    | is provided. Fast termination can shorten deployment delay by
    | allowing a new instance of Horizon to start while the last
    | instance will continue to terminate each of its workers.
    |
    */

    'fast_termination' => false,

    /*
    |--------------------------------------------------------------------------
    | Memory Limit (MB)
    |--------------------------------------------------------------------------
    |
    | This value describes the maximum amount of memory the Horizon master
    | supervisor may consume before it is terminated and restarted. For
    | configuring these limits on your workers, see the next section.
    |
    */

    'memory_limit' => 256,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may define the queue worker settings used by your application
    | in all environments. These supervisors and settings handle all your
    | queued jobs and will be provisioned by Horizon during deployment.
    |
    */

    'defaults' => [
        'supervisor-1' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
        'supervisor-2' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
        'supervisor-3' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 1,
            'timeout' => 60,
            'nice' => 0,
        ],
        'supervisor-imports' => [
            'connection' => 'redis',
            'queue' => ['imports'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 20,
            'minProcesses' => 5,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 2,
            'timeout' => 300,
            'nice' => 0,
        ],
        // Lookups run apart from imports, so a mailbox sync never delays a member's CSV import.
        'supervisor-enrichment' => [
            'connection' => 'redis',
            'queue' => ['enrichment'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 4,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 2,
            'timeout' => 300,
            'nice' => 5,
        ],
        'supervisor-emails-priority' => [
            'connection' => 'redis',
            'queue' => ['emails-priority'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 10,
            'minProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 120,
            'nice' => 0,
        ],
        'supervisor-emails-bulk' => [
            'connection' => 'redis',
            'queue' => ['emails-bulk'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 5,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 120,
            'nice' => 5,
        ],
        'supervisor-emails-sync' => [
            'connection' => 'redis',
            'queue' => ['emails-sync'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 10,
            'minProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 330,
            'nice' => 5,
        ],
        'supervisor-emails-import' => [
            'connection' => 'redis',
            'queue' => ['emails-import'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 4,
            'minProcesses' => 1,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 330,
            'nice' => 10,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-1' => [
                'connection' => 'redis',
                'queue' => ['default'],
                'balance' => 'auto',
                'maxProcesses' => env('HORIZON_DEFAULT_MAX', 10),
                'minProcesses' => env('HORIZON_DEFAULT_MIN', 1),
                'balanceMaxShift' => 5,
                'balanceCooldown' => 1,
                'memory' => 128,
                'tries' => 1,
                'nice' => 0,
            ],
            'supervisor-2' => [
                'connection' => 'redis',
                'queue' => ['default'],
                'balance' => 'auto',
                'maxProcesses' => env('HORIZON_DEFAULT_MAX', 10),
                'minProcesses' => env('HORIZON_DEFAULT_MIN', 1),
                'balanceMaxShift' => 5,
                'balanceCooldown' => 1,
                'memory' => 128,
                'tries' => 1,
                'nice' => 0,
            ],
            'supervisor-3' => [
                'connection' => 'redis',
                'queue' => ['default'],
                'balance' => 'auto',
                'maxProcesses' => env('HORIZON_DEFAULT_MAX', 10),
                'minProcesses' => env('HORIZON_DEFAULT_MIN', 1),
                'balanceMaxShift' => 5,
                'balanceCooldown' => 1,
                'memory' => 128,
                'tries' => 1,
                'nice' => 0,
            ],
            'supervisor-imports' => [
                'connection' => 'redis',
                'queue' => ['imports'],
                'balance' => 'auto',
                'maxProcesses' => env('HORIZON_IMPORTS_MAX', 15),
                'minProcesses' => env('HORIZON_IMPORTS_MIN', 3),
                'balanceMaxShift' => 5,
                'balanceCooldown' => 2,
                'memory' => 256,
                'tries' => 2,
                'timeout' => 300,
                'nice' => 0,
            ],
            'supervisor-enrichment' => [
                'connection' => 'redis',
                'queue' => ['enrichment'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'maxProcesses' => env('HORIZON_ENRICHMENT_MAX', 4),
                'minProcesses' => env('HORIZON_ENRICHMENT_MIN', 1),
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
                'memory' => 256,
                'tries' => 2,
                'timeout' => 300,
                'nice' => 5,
            ],
            'supervisor-emails-priority' => [
                'connection' => 'redis',
                'queue' => ['emails-priority'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'maxProcesses' => 20,
                'minProcesses' => 3,
                'balanceMaxShift' => 5,
                'balanceCooldown' => 2,
                'memory' => 256,
                'tries' => 3,
                'timeout' => 120,
                'nice' => 0,
            ],
            'supervisor-emails-bulk' => [
                'connection' => 'redis',
                'queue' => ['emails-bulk'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'maxProcesses' => 10,
                'minProcesses' => 2,
                'balanceMaxShift' => 5,
                'balanceCooldown' => 2,
                'memory' => 256,
                'tries' => 3,
                'timeout' => 120,
                'nice' => 5,
            ],
            'supervisor-emails-sync' => [
                'connection' => 'redis',
                'queue' => ['emails-sync'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                // A mailbox import keeps this queue full for days. More workers than cores
                // only add process churn, which slowed every web request on a 2-core host.
                'maxProcesses' => env('HORIZON_EMAILS_SYNC_MAX', 4),
                'minProcesses' => env('HORIZON_EMAILS_SYNC_MIN', 2),
                'balanceMaxShift' => 1,
                'balanceCooldown' => 30,
                'memory' => 256,
                'tries' => 3,
                'timeout' => 330,
                'nice' => 5,
            ],
            // Mailbox history imports run here so a multi-day import never queues
            // ahead of another mailbox's new mail on emails-sync.
            'supervisor-emails-import' => [
                'connection' => 'redis',
                'queue' => ['emails-import'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'maxProcesses' => env('HORIZON_EMAILS_IMPORT_MAX', 2),
                'minProcesses' => env('HORIZON_EMAILS_IMPORT_MIN', 1),
                'balanceMaxShift' => 1,
                'balanceCooldown' => 30,
                'memory' => 256,
                'tries' => 3,
                'timeout' => 330,
                'nice' => 10,
            ],
            'chat-supervisor' => [
                'connection' => 'redis-chat',
                'queue' => ['chat'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'minProcesses' => env('HORIZON_CHAT_MIN', 1),
                'maxProcesses' => env('HORIZON_CHAT_MAX', 3),
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
                'memory' => 256,
                'tries' => 1,
                'timeout' => 130,
            ],
        ],

        // Horizon merges `defaults` into every environment, so a supervisor is
        // switched off with maxProcesses 0 and never by omission.
        'local' => [
            'supervisor-1' => [
                'maxProcesses' => 2,
            ],
            'supervisor-2' => [
                'maxProcesses' => 0,
            ],
            'supervisor-3' => [
                'maxProcesses' => 0,
            ],
            'supervisor-imports' => [
                'maxProcesses' => 2,
            ],
            'supervisor-enrichment' => [
                'maxProcesses' => 1,
            ],
            'supervisor-emails-sync' => [
                'maxProcesses' => 5,
            ],
            'supervisor-emails-import' => [
                'maxProcesses' => 2,
            ],
            'supervisor-emails-priority' => [
                'maxProcesses' => 1,
            ],
            'supervisor-emails-bulk' => [
                'maxProcesses' => 1,
            ],
            'chat-supervisor' => [
                'connection' => 'redis-chat',
                'queue' => ['chat'],
                'balance' => 'auto',
                'autoScalingStrategy' => 'time',
                'minProcesses' => env('HORIZON_CHAT_MIN', 1),
                'maxProcesses' => env('HORIZON_CHAT_MAX', 3),
                'balanceMaxShift' => 1,
                'balanceCooldown' => 3,
                'memory' => 256,
                'tries' => 1,
                'timeout' => 130,
            ],
        ],
    ],
];
