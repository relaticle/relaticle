<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Mcp\Servers\RelaticleServer;
use App\Notifications\InboxNotification;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentBuilderContract;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilderContract;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;

/**
 * Guards documented conventions that pest-arch and PHPStan cannot express.
 * Each check enforces a rule stated in .ai/guidelines/relaticle/.
 */

/**
 * The opening tag at $offset, read past quoted attributes and Blade parentheses, so a `>` inside either does not end it.
 */
function bladeOpeningTag(string $contents, int $offset): string
{
    $quoted = false;
    $depth = 0;

    for ($index = $offset, $length = strlen($contents); $index < $length; $index++) {
        $character = $contents[$index];
        $quoted = $character === '"' ? ! $quoted : $quoted;

        if (! $quoted) {
            $depth += match ($character) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };

            if ($character === '>' && $depth === 0) {
                return substr($contents, $offset, $index - $offset);
            }
        }
    }

    return substr($contents, $offset);
}

/** @return list<string> */
function migrationFiles(): array
{
    $root = dirname(__DIR__, 2);

    $directories = [
        $root.'/database/migrations',
        ...glob($root.'/packages/*/database/migrations', GLOB_ONLYDIR) ?: [],
    ];

    $files = [];

    foreach ($directories as $directory) {
        foreach (glob($directory.'/*.php') ?: [] as $file) {
            $files[] = $file;
        }
    }

    return $files;
}

/** @return list<string> */
function actionDirectories(): array
{
    $root = dirname(__DIR__, 2);

    return [
        $root.'/app/Actions',
        ...glob($root.'/app/Domain/*/Actions', GLOB_ONLYDIR) ?: [],
        ...glob($root.'/packages/*/src/Actions', GLOB_ONLYDIR) ?: [],
        ...glob($root.'/packages/Cloud/src/*/Actions', GLOB_ONLYDIR) ?: [],
    ];
}

/**
 * @param  ReflectionClass<object>  $class
 * @param  class-string  $attribute
 */
function declaresQueueAttribute(ReflectionClass $class, string $attribute): bool
{
    do {
        if ($class->getAttributes($attribute) !== []) {
            return true;
        }
    } while ($class = $class->getParentClass());

    return false;
}

function isEnglishCopy(string $relativePath): bool
{
    static $pattern = null;

    if ($pattern === null) {
        $config = require dirname(__DIR__, 2).'/config/app.php';
        $others = implode('|', array_diff($config['available_locales'], ['en']));
        $pattern = "#(^|/)({$others})(/|\\.json\$)#";
    }

    return preg_match($pattern, $relativePath) !== 1;
}

/**
 * @param  list<string>  $directories
 * @return list<string>
 */
function retiredRecordWordOffenders(string $root, array $directories): array
{
    $labelPathsNamingSomethingElse = [
        'packages/Cloud/src/Marketing/Support/MarketingNavigation.php',
        'packages/Cloud/resources/views/marketing/alternatives/',
    ];

    $labelLinesNamingSomethingElse = [
        'packages/Cloud/lang/en.json' => ['"Contact": "Contact",', '"Deals": "Deals",'],
    ];

    $emailParticipantPaths = [
        'lang/en/filament/pages/email-privacy-settings.php',
        'packages/Cloud/resources/markdown/policy.md',
        'packages/Documentation/resources/content/help/email-and-calendar/set-workspace-email-privacy.md',
    ];

    $offenders = [];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)),
            '/\.(php|md|js|json)$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relativePath = str_replace($root.'/', '', $file->getPathname());

            if (! isEnglishCopy($relativePath)) {
                continue;
            }

            $checksLabels = ! array_any($labelPathsNamingSomethingElse, fn (string $path): bool => str_starts_with($relativePath, $path));
            $checksProse = preg_match('#^(lang|resources/views|resources/js|packages/\w+/(resources|lang))/#', $relativePath) === 1
                && ! in_array($relativePath, $emailParticipantPaths, true);

            foreach (explode("\n", (string) file_get_contents($file->getPathname())) as $index => $line) {
                $retired = [];

                $namesSomethingElse = in_array(trim($line), $labelLinesNamingSomethingElse[$relativePath] ?? [], true);

                if ($checksLabels && ! $namesSomethingElse && preg_match('/([\'"])(?:Contacts?|Deals?)\1/', $line, $label) === 1) {
                    $retired[] = $label[0];
                }

                if ($checksProse && preg_match('/\bcontacts\b|\ba contact\b(?! form)/i', $line, $recordNoun) === 1) {
                    $retired[] = $recordNoun[0];
                }

                if ($checksProse && preg_match('/\b[Yy]our people\b(?! export)/', $line, $possessive) === 1) {
                    $retired[] = $possessive[0];
                }

                foreach ($retired as $word) {
                    $offenders[] = $relativePath.':'.($index + 1).' '.$word;
                }
            }
        }
    }

    return $offenders;
}

/**
 * @return array<string, int>
 */
function quotedCopyCounts(string $root): array
{
    $tests = $root.'/packages/Cloud/tests/Feature/Marketing';

    if (! is_dir($tests)) {
        return [];
    }

    /** @var array<string, string> $catalogue */
    $catalogue = json_decode((string) file_get_contents($root.'/packages/Cloud/lang/en.json'), true, flags: JSON_THROW_ON_ERROR);
    $copy = implode("\n", array_keys($catalogue));

    $counts = [];

    foreach (glob($tests.'/*.php') ?: [] as $file) {
        $literals = array_filter(
            token_get_all((string) file_get_contents($file)),
            fn (array|string $token): bool => is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING,
        );

        $quoted = array_filter($literals, function (array $token) use ($copy): bool {
            $literal = trim(html_entity_decode(stripslashes(substr($token[1], 1, -1)), ENT_QUOTES));

            return count(preg_split('/\s+/', $literal, -1, PREG_SPLIT_NO_EMPTY) ?: []) >= 3
                && str_contains($copy, $literal);
        });

        if ($quoted !== []) {
            $counts[basename($file)] = count($quoted);
        }
    }

    return $counts;
}

it('keeps migrations forward-only (no down methods)', function (): void {
    $offenders = array_values(array_filter(
        migrationFiles(),
        fn (string $file): bool => str_contains((string) file_get_contents($file), 'function down('),
    ));

    expect($offenders)->toBe(
        [],
        'Migrations are forward-only (.ai/guidelines/relaticle/core.md). Remove down() from: '.implode(', ', $offenders),
    );
});

it('queues only commands that exist from migrations', function (): void {
    $declared = [];

    $commandFiles = [
        ...(glob(dirname(__DIR__, 2).'/app/Console/Commands/*.php') ?: []),
        ...(glob(dirname(__DIR__, 2).'/packages/*/src/Console/Commands/*.php') ?: []),
        ...(glob(dirname(__DIR__, 2).'/packages/*/src/Commands/*.php') ?: []),
        ...(glob(dirname(__DIR__, 2).'/packages/*/src/*/Commands/*.php') ?: []),
    ];

    foreach ($commandFiles as $file) {
        if (preg_match('/#\[Signature\(\s*\'([a-z0-9:_-]+)/i', (string) file_get_contents($file), $match) === 1) {
            $declared[] = $match[1];
        }
    }

    $offenders = [];

    foreach (migrationFiles() as $file) {
        preg_match_all('/Artisan::(?:queue|call)\(\s*\'([^\']+)\'/', (string) file_get_contents($file), $matches);

        foreach ($matches[1] as $name) {
            if (! in_array($name, $declared, true)) {
                $offenders[] = basename($file).': '.$name;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A migration outlives the command it queues (.ai/guidelines/relaticle/core.md). Restore or rename: '.implode(', ', $offenders),
    );
});

it('delays every command a migration queues', function (): void {
    $offenders = array_values(array_filter(
        migrationFiles(),
        fn (string $file): bool => str_contains((string) file_get_contents($file), 'Artisan::queue(')
            && ! str_contains((string) file_get_contents($file), '->delay('),
    ));

    expect(array_map(basename(...), $offenders))->toBe(
        [],
        'A worker booted before the deploy does not know a new command and fails the job (.ai/guidelines/relaticle/core.md). Add ->delay(now()->addMinutes(5)).',
    );
});

it('keeps migrations off the database clock (no useCurrent, CURRENT_TIMESTAMP, or raw now())', function (): void {
    $grandfathered = [
        '0001_01_01_000002_create_jobs_table.php',
    ];

    $offenders = array_values(array_filter(
        migrationFiles(),
        fn (string $file): bool => ! in_array(basename($file), $grandfathered, true)
            && preg_match(
                '/->useCurrent(OnUpdate)?\s*\(|CURRENT_TIMESTAMP|DB::raw\([^)]*\bnow\s*\(\s*\)/i',
                (string) file_get_contents($file),
            ) === 1,
    ));

    expect($offenders)->toBe(
        [],
        'Migrations must not write datetimes from the database clock; it resolves against the session timezone, not UTC (.ai/guidelines/relaticle/core.md). Use a PHP-side now() in: '.implode(', ', $offenders),
    );
});

it('keeps migrations out of the test suite', function (): void {
    $root = dirname(__DIR__, 2);

    $testDirectories = array_filter([$root.'/tests', $root.'/packages/Cloud/tests'], is_dir(...));

    $offenders = [];

    foreach ($testDirectories as $testDirectory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testDirectory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $path = $file->getPathname();

            if ($file->getExtension() !== 'php' || str_starts_with($path, $root.'/tests/Arch/')) {
                continue;
            }

            if (preg_match('#database/migrations/|database_path\(\s*[\'"]migrations#', (string) file_get_contents($path)) === 1) {
                $offenders[] = str_replace($root.'/', '', $path);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Migrations are not tested (.ai/guidelines/relaticle/testing.md). Remove the migration test from: '.implode(', ', $offenders),
    );
});

it('signs browser tests in with visitAs outside the tests about signing in', function (): void {
    $root = dirname(__DIR__, 2);

    $keepTheLoginForm = [
        'tests/Browser/CRM/ResizableColumnsTest.php',
        'tests/Browser/EmailIntegration/AccessRequestOpenEmailBrowserTest.php',
        'tests/Browser/EmailIntegration/ComposerRecipientsBrowserTest.php',
        'tests/Browser/EmailIntegration/EmailAccountSyncErrorBrowserTest.php',
        'tests/Browser/EmailIntegration/MailboxImportNotificationBrowserTest.php',
        'tests/Browser/EmailIntegration/MailboxImportProgressBrowserTest.php',
    ];

    $callers = array_values(array_filter(
        phpFilesUnder([$root.'/tests/Browser']),
        fn (string $path): bool => ! str_starts_with($path, 'tests/Browser/Auth/')
            && ! str_starts_with($path, 'tests/Browser/Onboarding/')
            && str_contains((string) file_get_contents($root.'/'.$path), 'loginViaBrowser('),
    ));

    sort($callers);

    expect(array_values(array_diff($callers, $keepTheLoginForm)))->toBe(
        [],
        'A browser test signs in with visitAs() (.ai/guidelines/relaticle/testing.md). The login form costs every test 0.71s in CI. Replace loginViaBrowser() in: '.implode(', ', array_diff($callers, $keepTheLoginForm)),
    )->and(array_values(array_diff($keepTheLoginForm, $callers)))->toBe(
        [],
        'The login form list only shrinks. Remove the files that no longer call loginViaBrowser(): '.implode(', ', array_diff($keepTheLoginForm, $callers)),
    );
});

it('keeps compiled agent guidelines in sync with their .ai sources', function (): void {
    $root = dirname(__DIR__, 2);

    $sources = glob($root.'/.ai/guidelines/relaticle/*.md') ?: [];

    expect($sources)->not->toBe([]);

    foreach (['CLAUDE.md', 'AGENTS.md', 'GEMINI.md'] as $compiled) {
        $compiledContent = (string) file_get_contents($root.'/'.$compiled);

        foreach ($sources as $source) {
            $relativeSource = str_replace($root.'/', '', $source);

            expect(str_contains($compiledContent, trim((string) file_get_contents($source))))->toBeTrue(
                "{$compiled} is stale. It no longer contains the current content of {$relativeSource}. ".
                'Run `php artisan boost:update`, then copy AGENTS.md to GEMINI.md (boost does not write it).',
            );
        }
    }
});

it('keeps each Boost guideline override a copy of the bundled file minus its pinned lines', function (): void {
    $root = dirname(__DIR__, 2);

    $removedLines = [
        'laravel/core' => ["- When creating tests, make use of `{{ \$assist->artisanCommand('make:test [options] {name}') }}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests."],
        'php/core' => ['- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.'],
    ];

    $overrides = array_map(
        fn (string $path): string => str_replace([$root.'/.ai/guidelines/', '.blade.php'], '', $path),
        glob($root.'/.ai/guidelines/*/*.blade.php') ?: [],
    );

    expect($overrides)->toBe(
        array_keys($removedLines),
        'Every Boost guideline override pins the bundled lines it removes (.ai/guidelines/relaticle/workflow.md).',
    );

    foreach ($removedLines as $key => $removed) {
        $bundled = file("{$root}/vendor/laravel/boost/.ai/{$key}.blade.php", FILE_IGNORE_NEW_LINES) ?: [];
        $override = file("{$root}/.ai/guidelines/{$key}.blade.php", FILE_IGNORE_NEW_LINES) ?: [];

        expect(array_values(array_diff($bundled, $override)))->toBe(
            $removed,
            "Boost changed {$key}. Copy the bundled file over .ai/guidelines/{$key}.blade.php again, then delete only the pinned lines.",
        );

        expect(array_values(array_diff($override, $bundled)))->toBe(
            [],
            ".ai/guidelines/{$key}.blade.php adds text. An override only deletes lines, and project rules go in .ai/guidelines/relaticle/.",
        );
    }
});

it('keeps every action on the canonical single-execute() shape', function (): void {
    $root = dirname(__DIR__, 2);

    $predatesTheCheck = [
        'Relaticle\Chat\Actions\StoreChatAttachment',
        'Relaticle\EmailIntegration\Actions\CompleteMailboxHistoryImportAction',
        'Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction',
        'Relaticle\EmailIntegration\Actions\LinkEmailAction',
    ];

    $violations = [];

    foreach (phpFilesUnder(actionDirectories()) as $path) {
        if (str_contains($path, '/Actions/Fortify/') || str_contains($path, '/Actions/Jetstream/')) {
            continue;
        }

        $class = str_starts_with($path, 'app/')
            ? 'App\\'.str_replace(['/', '.php'], ['\\', ''], mb_substr($path, mb_strlen('app/')))
            : 'Relaticle\\'.str_replace(['/src/', '/', '.php'], ['\\', '\\', ''], mb_substr($path, mb_strlen('packages/')));

        if (! class_exists($class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isInterface() || $reflection->isAbstract()) {
            continue;
        }

        if (str_starts_with((string) ($reflection->getParentClass() ?: null)?->getName(), 'Laravel\\')) {
            continue;
        }

        $publicMethods = array_values(array_map(
            fn (ReflectionMethod $method): string => $method->getName(),
            array_filter(
                $reflection->getMethods(ReflectionMethod::IS_PUBLIC),
                fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === $class,
            ),
        ));

        $unexpected = array_diff($publicMethods, ['__construct', 'execute']);

        if ($unexpected !== [] || ! in_array('execute', $publicMethods, true)) {
            $violations[$class] = implode(', ', $publicMethods);
        }
    }

    expect(array_diff_key($violations, array_flip($predatesTheCheck)))->toBe(
        [],
        'Actions expose exactly one public method, execute() (.ai/guidelines/relaticle/architecture.md). Fix: '.json_encode($violations),
    );

    expect(array_values(array_diff($predatesTheCheck, array_keys($violations))))->toBe(
        [],
        'These actions now have the single-execute() shape. Remove them from $predatesTheCheck.',
    );
});

it('names an action for what it does, with no Action suffix', function (): void {
    $root = dirname(__DIR__, 2);

    $predatesTheRule = [
        'ApplyDefaultSharingTierToExistingEmailsAction',
        'ApproveEmailAccessRequestAction',
        'AutoCreateCompanyAction',
        'AutoCreatePersonAction',
        'CancelEmailAccessRequestAction',
        'CancelQueuedEmailAction',
        'CompleteMailboxHistoryImportAction',
        'ConnectAccountAction',
        'CreateEmailTemplateAction',
        'CreateSignatureAction',
        'DeleteDraftAttachmentAction',
        'DeleteEmailDraftAction',
        'DeleteEmailTemplatesAction',
        'DeleteSignatureAction',
        'DeleteWorkspaceEmailVisibilityEntryAction',
        'DenyEmailAccessRequestAction',
        'DisconnectConnectedAccountAction',
        'LinkEmailAction',
        'LinkMeetingAction',
        'LinkMeetingToRecordAction',
        'MarkEmailAsReadAction',
        'MarkEmailsSendFailedAction',
        'QueueAgentEmailAction',
        'ReconcileCalendarMeetingsAction',
        'RequestEmailAccessAction',
        'RescheduleQueuedEmailAction',
        'RespondToMeetingAction',
        'RetryFailedEmailAction',
        'RetryMailboxHistoryImportFailuresAction',
        'SaveEmailDraftAction',
        'SendEmailAction',
        'SendEmailBatchAction',
        'SetDefaultConnectedAccountAction',
        'StartMailboxHistoryImportAction',
        'StopCalendarPushChannelAction',
        'StoreEmailAction',
        'StoreMeetingAction',
        'SyncEmailBatchCountersAction',
        'SyncEmailThreadAction',
        'UnlinkMeetingFromRecordAction',
        'UpdateConnectedAccountBlocklistAction',
        'UpdateConnectedAccountSettingsAction',
        'UpdateEmailSharingAction',
        'UpdateSignatureAction',
        'UpdateWorkspaceContactCreationSettingsAction',
        'UpdateWorkspaceEmailVisibilityAction',
        'UpdateWorkspaceEmailVisibilityEntryAction',
        'UpdateWorkspaceEmailVisibilityEntrySubdomainsAction',
        'UpdateWorkspaceProtectedRecipientsAction',
    ];

    $suffixed = array_values(array_filter(
        array_map(
            static fn (string $file): string => basename($file, '.php'),
            phpFilesUnder(actionDirectories()),
        ),
        static fn (string $name): bool => str_ends_with($name, 'Action'),
    ));

    expect(array_values(array_diff($suffixed, $predatesTheRule)))->toBe(
        [],
        'An action is named for what it does, with no Action suffix (.ai/guidelines/relaticle/architecture.md).',
    );

    expect(array_values(array_diff($predatesTheRule, $suffixed)))->toBe(
        [],
        'These actions no longer carry the suffix. Remove them from $predatesTheRule.',
    );
});

it('keeps reusable query predicates on their model as scopes', function (): void {
    $root = dirname(__DIR__, 2);

    $builders = [EloquentBuilder::class, QueryBuilder::class, EloquentBuilderContract::class, QueryBuilderContract::class];

    $allowed = [
        'Relaticle\SystemAdmin\Filament\Support\PivotSafeTableQuery::apply',
        'Relaticle\EmailIntegration\Services\PreferredEmailCopyService::restrictToVisiblePreferredCopies',
        'Relaticle\EmailIntegration\Services\EmailSearchService::applyToQuery',
        'Relaticle\EmailIntegration\Services\EmailSearchService::whereSubjectVisibleTo',
        'Relaticle\EmailIntegration\Support\BlocklistDomainMatcher::constrainWhereExistsDomainMatch',
        'Relaticle\CustomAttributes\QueryBuilders\EntitySearchQuery::apply',
        'Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery::orderByLinkedAttribute',
        'Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery::whereLinkedMatching',
        'Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery::whereLinkedTo',
    ];

    $sources = ['App\\' => $root.'/app/'];

    foreach (glob($root.'/packages/*/src', GLOB_ONLYDIR) ?: [] as $directory) {
        $sources['Relaticle\\'.basename(dirname($directory)).'\\'] = $directory.'/';
    }

    $violations = [];

    foreach ($sources as $namespace => $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.php$/',
        );

        foreach ($files as $file) {
            $class = $namespace.str_replace(['/', '.php'], ['\\', ''], mb_substr((string) $file, mb_strlen($directory)));

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isEnum()
                || $reflection->isSubclassOf(Model::class)
                || $reflection->isSubclassOf(EloquentBuilder::class)
                || $reflection->implementsInterface(Scope::class)) {
                continue;
            }

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getFileName() !== $reflection->getFileName() || $method->hasPrototype()) {
                    continue;
                }

                foreach ($method->getParameters() as $parameter) {
                    $type = $parameter->getType();
                    $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
                    $names = array_map(fn (?ReflectionType $named): string => $named instanceof ReflectionNamedType ? $named->getName() : '', $types);

                    if (array_intersect($names, $builders) !== []) {
                        $violations[] = "{$class}::{$method->getName()}";

                        break;
                    }
                }
            }
        }
    }

    $violations = array_values(array_diff($violations, $allowed));

    expect($violations)->toBe(
        [],
        'A reusable query predicate is a #[Scope] on its model, read from DB::table callers through ->toBase() (.ai/guidelines/relaticle/architecture.md). Fix: '.implode(', ', $violations),
    );
});

it('forces a conscious arch-coverage decision when a package is added', function (): void {
    $root = dirname(__DIR__, 2);

    /** @var array{autoload: array{"psr-4": array<string, string>}} $composer */
    $composer = json_decode((string) file_get_contents($root.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);

    $packageNamespaces = [];

    foreach ($composer['autoload']['psr-4'] as $namespace => $path) {
        if (str_starts_with($path, 'packages/')) {
            $packageNamespaces[] = rtrim($namespace, '\\');
        }
    }

    sort($packageNamespaces);

    expect($packageNamespaces)->toBe(
        [
            'Relaticle\Chat',
            'Relaticle\Cloud',
            'Relaticle\CustomAttributes',
            'Relaticle\Documentation',
            'Relaticle\EmailIntegration',
            'Relaticle\Enrichment',
            'Relaticle\ImportWizard',
            'Relaticle\OnboardSeed',
            'Relaticle\SystemAdmin',
        ],
        'Package list changed. Wire the new namespace into tests/Arch/ArchTest.php (boundary + structure rules), '.
        'the package table in .ai/guidelines/relaticle/architecture.md, and then update this list.',
    );
});

it('keeps the cloud package out of core code, config, routes, views and lang', function (): void {
    $root = dirname(__DIR__, 2);

    $directories = ['app', 'bootstrap', 'config', 'database', 'lang', 'packages', 'resources', 'routes'];

    $allowedPrefixes = [
        $root.'/bootstrap/providers.php',
        $root.'/bootstrap/cache/',
        $root.'/packages/Cloud/',
    ];

    $extensions = ['php', 'js', 'ts', 'css', 'json', 'md', 'yml', 'yaml', 'xml', 'txt', 'html'];

    $offenders = [];

    foreach ($directories as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();

            if (! in_array($file->getExtension(), $extensions, true)) {
                continue;
            }

            if (array_any($allowedPrefixes, fn (string $prefix): bool => str_starts_with($path, $prefix))) {
                continue;
            }

            if (preg_match('/Relaticle\\\\{1,2}Cloud|\bcloud::/i', (string) file_get_contents($path)) === 1) {
                $offenders[] = str_replace($root.'/', '', $path);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Core never references Relaticle\Cloud or its cloud:: views and lang namespace (.ai/guidelines/relaticle/architecture.md). '.
        'Only bootstrap/providers.php may name the provider. Offending files: '.implode(', ', $offenders),
    );
});

it('keeps the mutable Carbon class out of the codebase', function (): void {
    $root = dirname(__DIR__, 2);
    $self = __FILE__;

    $directories = [
        $root.'/app',
        $root.'/bootstrap',
        $root.'/config',
        $root.'/database',
        $root.'/packages',
        $root.'/routes',
        $root.'/tests',
    ];

    $offenders = [];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getPathname() === $self) {
                continue;
            }

            $lines = explode("\n", (string) file_get_contents($file->getPathname()));

            foreach ($lines as $index => $line) {
                $trimmed = mb_ltrim($line);

                $isComment = str_starts_with($trimmed, '*')
                    || str_starts_with($trimmed, '//')
                    || str_starts_with($trimmed, '/*');

                $declaresType = preg_match('/@(property|param|return|var)\b/', $trimmed) === 1;

                if ($isComment && ! $declaresType) {
                    continue;
                }

                if (preg_match('/\\bCarbon\\b(?!\\\\)/', $line) !== 1) {
                    continue;
                }

                $offenders[] = str_replace($root.'/', '', $file->getPathname()).':'.($index + 1);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Dates are immutable application-wide (.ai/guidelines/relaticle/core.md). The mutable Carbon '.
        'class no longer matches what the date factory builds, so a type hint becomes a TypeError and an '.
        'instanceof check silently turns false. Use CarbonImmutable, or CarbonInterface where a vendor '.
        'may still hand you a mutable date. '.
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('reads workspace authorization only through the capability map', function (): void {
    $root = dirname(__DIR__, 2);
    $self = __FILE__;

    $allowedFiles = [
        'app/Models/User.php',
        'app/Models/Concerns/HasWorkspaces.php',
        'app/Enums/WorkspaceRole.php',
        'app/Actions/Jetstream/RemoveWorkspaceMember.php',
        'tests/Feature/CRM/WorkspaceAuthorizationTest.php',
        'tests/Feature/Workspaces/RemoveWorkspaceMemberTest.php',
        'tests/Feature/Workspaces/UpdateWorkspaceMemberRoleTest.php',
        'tests/Feature/Workspaces/WorkspaceMembersCrossTenantTest.php',
        'tests/Feature/Workspaces/WorkspaceMembersTest.php',
    ];

    $directories = [
        $root.'/app',
        $root.'/packages',
        $root.'/database',
        $root.'/resources',
        $root.'/routes',
        $root.'/tests',
    ];

    $roleKeys = implode('|', array_map(
        fn (WorkspaceRole $role): string => preg_quote($role->value, '/'),
        WorkspaceRole::cases(),
    ));

    $pattern = '/('
        .'hasWorkspaceRole\(|hasWorkspaceRoleForWorkspaceId\(|isViewerOnWorkspaceId\(|ownsWorkspace\(|workspaceRole\(|membershipRole\('
        .'|WorkspaceRole::[A-Za-z]+(?:->value)?\s*(?:===|!==)'
        .'|(?:===|!==)\s*WorkspaceRole::[A-Za-z]+(?:->value)?'
        .'|(?:->role\b|\[\'role\'\]|->key\b|\$\w+|\))\s*(?:===|!==)\s*\'(?:'.$roleKeys.')\''
        .'|\'(?:'.$roleKeys.')\'\s*(?:===|!==)\s*(?:->role\b|\[\'role\'\]|->key\b|\$\w+)'
        .')/';

    $offenders = [];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getPathname() === $self) {
                continue;
            }

            $relativePath = str_replace($root.'/', '', $file->getPathname());

            if (in_array($relativePath, $allowedFiles, true)) {
                continue;
            }

            $lines = explode("\n", (string) file_get_contents($file->getPathname()));

            foreach ($lines as $index => $line) {
                $trimmed = mb_ltrim($line);

                $isComment = str_starts_with($trimmed, '*')
                    || str_starts_with($trimmed, '//')
                    || str_starts_with($trimmed, '/*');

                if ($isComment) {
                    continue;
                }

                if (preg_match($pattern, $line) !== 1) {
                    continue;
                }

                $offenders[] = $relativePath.':'.($index + 1);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Workspace authorization is a role-string check outside the capability map '.
        '(.ai/guidelines/relaticle/architecture.md). Only App\\Models\\User, HasWorkspaces and '.
        'WorkspaceRole may resolve a role or ownership directly; every other caller reads '.
        'User::hasWorkspaceCapability(). '.
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('keeps the retired editor role key out of everything but its historic migrations', function (): void {
    $root = dirname(__DIR__, 2);

    $allowedPrefixes = [
        'database/migrations/2026_08_18_100000_',
        'database/migrations/2026_09_01_203744_',
        'database/migrations/2026_09_18_000000_',
        'lang/vendor/filament-forms/',
    ];

    $directories = [
        $root.'/app',
        $root.'/config',
        $root.'/database',
        $root.'/lang',
        $root.'/packages',
        $root.'/resources',
        $root.'/routes',
    ];

    $offenders = [];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.(php|md|js|json)$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relativePath = str_replace($root.'/', '', $file->getPathname());

            foreach ($allowedPrefixes as $prefix) {
                if (str_starts_with($relativePath, $prefix)) {
                    continue 2;
                }
            }

            $lines = explode("\n", (string) file_get_contents($file->getPathname()));

            foreach ($lines as $index => $line) {
                if (preg_match('/(?<![\w-]=)([\'"])editor\1/', $line) !== 1) {
                    continue;
                }

                $offenders[] = $relativePath.':'.($index + 1);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'The editor workspace role was renamed to member by 2026_09_18_000000_rename_editor_role_to_member. '.
        'Only the historic migrations may still name the old key; an HTML attribute such as x-ref is exempt. '.
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('keeps the retired team word out of identifiers', function (): void {
    $root = dirname(__DIR__, 2);

    $jetstreamNames = [
        'AddingTeam', 'AddingTeamMember', 'AddsTeamMembers', 'CreatesTeams', 'DeletesTeams', 'HasTeams',
        'InvitesTeamMembers', 'InvitingTeamMember', 'RemovesTeamMembers', 'TeamCreated', 'TeamMemberAdded',
        'TeamMemberRemoved', 'TeamMemberUpdated', 'UpdatesTeamNames', 'addTeamMembersUsing', 'createTeamsUsing',
        'deleteTeamsUsing', 'inviteTeamMembersUsing', 'newTeamModel', 'removeTeamMembersUsing',
        'updateTeamNamesUsing', 'useTeamInvitationModel', 'useTeamModel',
    ];

    $vendorVocabularyPaths = [
        'app/Models/Concerns/HasWorkspaces.php',
        'app/Support/Migrations/TenantMigration.php',
        'resources/views/teams/',
    ];

    $stripeMetadataKeyPaths = [
        'packages/Cloud/src/Billing/Actions/CreateCreditPackCheckout.php',
        'packages/Cloud/src/Billing/Http/StripeWebhookController.php',
        'packages/Cloud/tests/Feature/Billing/CheckoutOptionsTest.php',
        'packages/Cloud/tests/Feature/Billing/StripeWebhookTest.php',
    ];

    $offenders = [];

    foreach (['app', 'config', 'database/factories', 'database/seeders', 'lang', 'packages', 'resources', 'routes'] as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)),
            '/\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relativePath = str_replace($root.'/', '', $file->getPathname());

            if (str_contains($relativePath, '/database/migrations/')) {
                continue;
            }

            if (array_any($vendorVocabularyPaths, fn (string $path): bool => str_starts_with($relativePath, $path))) {
                continue;
            }

            preg_match_all(
                '/\$team\w*|(?<![\\\\\w])\w*[a-z]Team\w*|\bTeam[A-Z]\w*|\b\w*team_\w+|\b\w+_team\b/',
                (string) file_get_contents($file->getPathname()),
                $matches,
            );

            foreach (array_unique($matches[0]) as $token) {
                if (preg_match('/teammate|companyteam|company_team/i', $token) === 1) {
                    continue;
                }

                if (in_array($token, $jetstreamNames, true)) {
                    continue;
                }

                if ($token === 'team_id' && in_array($relativePath, $stripeMetadataKeyPaths, true)) {
                    continue;
                }

                if ($token === 'daily_cap_set_by_team' && $relativePath === 'packages/Enrichment/src/TregClient.php') {
                    continue;
                }

                $offenders[] = $relativePath.': '.$token;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'The tenant is a workspace (.ai/guidelines/relaticle/architecture.md). The word team survives only in '.
        'Jetstream names, in teammate, and in a company\'s team. Rename: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('keeps the retired contact and deal words out of record copy', function (): void {
    $offenders = retiredRecordWordOffenders(
        dirname(__DIR__, 2),
        ['app', 'config', 'database/factories', 'database/seeders', 'lang', 'packages', 'resources', 'routes'],
    );

    expect($offenders)->toBe(
        [],
        'A person record is a person or people, and Opportunity labels the record (.ai/guidelines/relaticle/architecture.md, '.
        'Business language). "Your people" reads as the reader\'s staff (.ai/guidelines/relaticle/writing.md). '.
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('applies the English retired-word checks to English copy only', function (): void {
    $root = sys_get_temp_dir().'/'.uniqid('english-copy-', true);

    foreach (['lang/en', 'lang/fr'] as $directory) {
        mkdir("{$root}/{$directory}", 0777, true);
        file_put_contents("{$root}/{$directory}/people.php", "<?php\n\nreturn ['list' => 'Vos contacts'];\n");
    }

    file_put_contents("{$root}/lang/fr.json", '{"list": "Vos contacts"}');
    file_put_contents("{$root}/lang/en.json", '{"list": "Your contacts"}');

    $offenders = retiredRecordWordOffenders($root, ['lang']);
    sort($offenders);

    (new Filesystem)->deleteDirectory($root);

    expect($offenders)->toBe([
        'lang/en.json:1 contacts',
        'lang/en/people.php:3 contacts',
    ]);
});

it('keeps the retired custom field words out of published copy', function (): void {
    $root = dirname(__DIR__, 2);

    $spaced = '/\bcustom\s+fields?\b/i';
    $hyphenated = '/(?<![\w\/.:\-\'"`])custom-fields?(?![\w\-\/:\'"`]|\.(?:php|js|json|css|png|md)\b)/i';

    $offenders = [];

    foreach (['lang', 'resources/views', 'resources/js', 'packages'] as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)),
            '/\.(php|md|js|json)$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relativePath = str_replace($root.'/', '', $file->getPathname());

            $isPublishedCopy = isEnglishCopy($relativePath)
                && preg_match('#^(lang|resources/views|resources/js|packages/\w+/(resources|lang))/#', $relativePath) === 1;

            if (! $isPublishedCopy) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            foreach ([$spaced, $hyphenated] as $pattern) {
                preg_match_all($pattern, $contents, $matches, PREG_OFFSET_CAPTURE);

                foreach ($matches[0] as [, $offset]) {
                    $offenders[] = $relativePath.':'.(substr_count($contents, "\n", 0, $offset) + 1);
                }
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A property a record carries beyond the built-in ones is a custom attribute in published copy (.ai/guidelines/relaticle/architecture.md, '.
        'Business language). "Custom field" is retired everywhere. '.
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('counts a quoted sentence, a concatenated piece and an entity-encoded one as quoted copy', function (): void {
    $root = sys_get_temp_dir().'/'.uniqid('quoted-copy-', true);

    mkdir("{$root}/packages/Cloud/lang", 0777, true);
    mkdir("{$root}/packages/Cloud/tests/Feature/Marketing", 0777, true);

    file_put_contents("{$root}/packages/Cloud/lang/en.json", json_encode([
        'Pay per workspace. Never per seat.' => 'Pay per workspace. Never per seat.',
        "It's yours to keep, always." => "It's yours to keep, always.",
    ]));

    file_put_contents("{$root}/packages/Cloud/tests/Feature/Marketing/SampleTest.php", <<<'PHP'
        <?php

        expect($html)->toContain('Pay per workspace. Never per seat.')
            ->and($html)->toContain("Never per seat.")
            ->and($html)->toContain('Pay per workspace. '.$plan)
            ->and($html)->toContain('It&#039;s yours to keep')
            ->and($html)->toContain('Pay per')
            ->and($html)->toContain(__('cloud::billing.pro_plan.pricing_tagline'))
            ->and($html)->toContain('A sentence of our own');
        PHP);

    $counts = quotedCopyCounts($root);
    $withoutCloud = quotedCopyCounts(sys_get_temp_dir().'/'.uniqid('no-cloud-', true));

    (new Filesystem)->deleteDirectory($root);

    expect($counts)->toBe(['SampleTest.php' => 4])
        ->and($withoutCloud)->toBe([]);
});

it('keeps marketing tests from quoting marketing copy', function (): void {
    $listed = [
        'ContactFormTest.php' => 3,
        'LocalizedPagesTest.php' => 1,
        'MarketingNavigationTest.php' => 6,
        'PricingPageTest.php' => 63,
        'PublicPagesTest.php' => 21,
        'SecurityPageTest.php' => 15,
    ];

    $counts = quotedCopyCounts(dirname(__DIR__, 2));

    $drift = [];

    foreach (array_unique([...array_keys($listed), ...array_keys($counts)]) as $file) {
        $found = $counts[$file] ?? 0;
        $allowed = $listed[$file] ?? 0;

        if ($found !== $allowed) {
            $drift[] = "{$file}: {$found} quoted, {$allowed} listed";
        }
    }

    sort($drift);

    expect($drift)->toBe(
        [],
        'A marketing test never quotes marketing copy (.ai/guidelines/relaticle/testing.md, Rules). Assert structure, a fact from its owner, '.
        'or an id or data- hook. A count above its entry is new quoted copy. A count below it means the entry is lowered, and a file '.
        'at 0 leaves the list. '.implode('; ', $drift),
    );
})->skip(! is_dir(dirname(__DIR__, 2).'/packages/Cloud/tests'), 'The self-hosted build carries no marketing tests.');

it('names the assistant one way and keeps the documented MCP tool count true', function (): void {
    $root = dirname(__DIR__, 2);
    $registered = count((new ReflectionClass(RelaticleServer::class))->getProperty('tools')->getDefaultValue());

    $paths = [$root.'/README.md'];

    foreach (['lang', 'resources/views', 'resources/data', 'packages'] as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)),
            '/\.(php|md|js|json)$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relativePath = str_replace($root.'/', '', $file->getPathname());

            if ($directory !== 'packages' || preg_match('#^packages/\w+/(resources|lang)/#', $relativePath) === 1) {
                $paths[] = $file->getPathname();
            }
        }
    }

    $offenders = [];

    foreach ($paths as $path) {
        $relativePath = str_replace($root.'/', '', $path);

        foreach (explode("\n", (string) file_get_contents($path)) as $index => $line) {
            $location = $relativePath.':'.($index + 1).' ';

            if (isEnglishCopy($relativePath) && preg_match('/\bAI chat\b/i', $line, $retiredName) === 1) {
                $offenders[] = $location.$retiredName[0];
            }

            if (preg_match('/provides (\d+) tools/', $line, $count) === 1 && (int) $count[1] !== $registered) {
                $offenders[] = $location.$count[0];
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'The assistant is named by chat.assistant_name, never "AI chat", and the MCP guide counts '.
        "{$registered} tools, the number RelaticleServer registers (.ai/guidelines/relaticle/writing.md). ".
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('keeps published copy and source free of em-dashes', function (): void {
    $root = dirname(__DIR__, 2);
    $emDash = "\u{2014}";
    $dataGlyph = "'".$emDash."'";

    $directories = [
        $root.'/app',
        $root.'/bootstrap',
        $root.'/config',
        $root.'/database',
        $root.'/lang',
        $root.'/packages',
        $root.'/resources',
        $root.'/routes',
    ];

    $offenders = [];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.(php|md|js|css|json)$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $lines = explode("\n", (string) file_get_contents($file->getPathname()));

            foreach ($lines as $index => $line) {
                if (! str_contains(str_replace($dataGlyph, '', $line), $emDash)) {
                    continue;
                }

                $offenders[] = str_replace($root.'/', '', $file->getPathname()).':'.($index + 1);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Em-dashes are banned in copy, docs, and comments (.ai/guidelines/relaticle/writing.md). '.
        "Rewrite the sentence rather than swapping the character; the standalone {$dataGlyph} data glyph is allowed. ".
        'Offending lines: '.implode(', ', array_slice($offenders, 0, 40)),
    );
});

it('keeps new file uploads on medialibrary', function (): void {
    $root = dirname(__DIR__, 2);
    $allowed = [
        'app/Filament/CustomAttributes/RichEditorFieldType.php',
        'app/Livewire/App/Profile/UpdateProfileInformation.php',
        'packages/EmailIntegration/src/Livewire/EmailComposer.php',
        'packages/EmailIntegration/src/Services/EmailTemplateRenderService.php',
    ];
    $offenders = [];

    foreach ([$root.'/app', $root.'/packages'] as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relative = str_replace($root.'/', '', $file->getPathname());

            if (in_array($relative, $allowed, true)) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (preg_match('/\bFileUpload::make\(|->fileAttachments\(|->fileAttachmentsDisk\(|->fileAttachmentsDirectory\(/', $source) === 1) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Durable uploads go through medialibrary (.ai/rules/file-uploads.md). Offending files: '.implode(', ', $offenders),
    );
});

it('keeps runtime file access off local-only disks and paths', function (): void {
    $root = dirname(__DIR__, 2);
    $allowed = [
        'app/Console/Commands/BackfillRichEditorAttachmentsCommand.php',
        'app/Console/Commands/InstallCommand.php',
        'app/Console/Commands/LocaleDiffCommand.php',
        'app/Models/Company.php',
        'app/Models/Workspace.php',
        'app/Providers/AppServiceProvider.php',
        'app/Support/Media/RichContentAttachments.php',
        'packages/Chat/src/Actions/StoreChatAttachment.php',
        'packages/Cloud/src/Marketing/Console/Commands/GenerateSitemapCommand.php',
        'packages/Documentation/src/Http/Controllers/OpenApiSpecController.php',
    ];
    $offenders = [];

    $directories = [$root.'/app', ...glob($root.'/packages/*/src', GLOB_ONLYDIR) ?: []];

    foreach ($directories as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)),
            '/(?<!\.blade)\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $relative = str_replace($root.'/', '', $file->getPathname());
            $source = (string) file_get_contents($file->getPathname());
            $permitted = in_array($relative, $allowed, true) ? 1 : 0;

            if (preg_match_all('/Storage::disk\([\'"](local|public)[\'"]\)|->useDisk\([\'"](local|public)[\'"]\)|\bpublic_path\(|\bstorage_path\(|->getRealPath\(/', $source) > $permitted) {
                $offenders[] = $relative;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Runtime files go through a configurable disk so Laravel Cloud replicas share them (docs/superpowers/specs/2026-09-28-laravel-cloud-readiness-design.md). Offending files: '.implode(', ', $offenders),
    );
});

it('keeps the word trait out of class files so type coverage analyses them', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (['app', 'config', 'packages', 'routes'] as $directory) {
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)),
            '/(?<!\.blade)\.php$/',
        );

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $contents = (string) file_get_contents($file->getPathname());

            if (! str_contains($contents, 'trait ')) {
                continue;
            }

            if (preg_match('/^\s*trait\s+\w+/m', $contents) === 1) {
                continue;
            }

            $offenders[] = str_replace($root.'/', '', $file->getPathname());
        }
    }

    expect($offenders)->toBe(
        [],
        'The type-coverage plugin skips every file whose text contains "trait ", comments included, so '.
        'these files are never checked. Reword the text. Offending files: '.implode(', ', $offenders),
    );
});

it('keeps the method length list to methods that still exist', function (): void {
    $root = dirname(__DIR__, 2);

    /** @var array<string, int> $grandfathered */
    $grandfathered = (require $root.'/phpstan-method-length.php')['parameters']['methodLength']['grandfathered'];

    $missing = array_values(array_filter(
        array_keys($grandfathered),
        function (string $method): bool {
            [$class, $name] = explode('::', $method);

            return ! method_exists($class, $name);
        },
    ));

    expect($missing)->toBe(
        [],
        'The method length list only shrinks (.ai/guidelines/relaticle/core.md). '.
        'Remove these entries from phpstan-method-length.php, their methods are gone: '.implode(', ', $missing),
    );
});

it('keeps the role suffix on classes whose directory carries one', function (): void {
    $root = dirname(__DIR__, 2);

    $suffixes = [
        'Console/Commands' => 'Command',
        'Http/Controllers' => 'Controller',
        'Http/Requests' => 'Request',
        'Http/Resources' => 'Resource',
        'Mail' => 'Mail',
        'Mcp/Tools' => 'Tool',
        'Observers' => 'Observer',
        'Policies' => 'Policy',
        'Queries/Filters' => 'Filter',
        'Queries/Sorts' => 'Sort',
        'Tools' => 'Tool',
    ];

    $offenders = [];

    foreach ($suffixes as $directory => $suffix) {
        $paths = array_filter(
            [
                $root.'/app/'.$directory,
                ...glob($root.'/packages/*/src/'.$directory, GLOB_ONLYDIR) ?: [],
                ...glob($root.'/packages/Cloud/src/*/'.$directory, GLOB_ONLYDIR) ?: [],
            ],
            is_dir(...),
        );

        foreach ($paths as $path) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Concerns/')) {
                    continue;
                }

                if (str_ends_with($file->getBasename('.php'), $suffix)) {
                    continue;
                }

                $offenders[] = str_replace($root.'/', '', $file->getPathname()).' (expected *'.$suffix.')';
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A class in these directories is named for its role (.ai/guidelines/relaticle/core.md): '.implode(', ', $offenders),
    );
});

it('names a class in a domain folder of Queries with the Query suffix', function (): void {
    $root = dirname(__DIR__, 2);

    $domainFolders = array_filter(
        glob($root.'/app/Queries/*', GLOB_ONLYDIR) ?: [],
        static fn (string $folder): bool => ! in_array(basename($folder), ['Filters', 'Sorts', 'Concerns', 'Contracts'], true),
    );

    $offenders = array_filter(
        phpFilesUnder([
            ...$domainFolders,
            ...glob($root.'/app/Domain/*/Queries', GLOB_ONLYDIR) ?: [],
            ...glob($root.'/packages/*/src/Queries', GLOB_ONLYDIR) ?: [],
            ...glob($root.'/packages/*/src/*/Queries', GLOB_ONLYDIR) ?: [],
        ]),
        static fn (string $file): bool => ! str_ends_with(basename($file, '.php'), 'Query'),
    );

    expect($offenders)->toBeEmpty(
        'A reusable read is a *Query class (.ai/rules/queries.md): '.implode(', ', $offenders),
    );
});

it('keeps reads out of the Actions folders', function (): void {
    $root = dirname(__DIR__, 2);

    $offenders = array_filter(
        phpFilesUnder(actionDirectories()),
        static fn (string $file): bool => preg_match('/^(List|Find|Search|Get|Aggregate)[A-Z]/', basename($file, '.php')) === 1,
    );

    expect($offenders)->toBeEmpty(
        'A reusable read is a *Query class under Queries, never an action (.ai/rules/queries.md): '.implode(', ', $offenders),
    );
});

it('guards every Queries folder against writes in phpstan.neon', function (): void {
    $root = dirname(__DIR__, 2);
    $neon = (string) file_get_contents($root.'/phpstan.neon');

    $namespaces = [
        'App\\Queries',
        'App\\Domain',
        'App\\Web',
        ...array_map(
            static fn (string $folder): string => 'Relaticle\\'.str_replace('/', '\\', str_replace('/src/', '/', substr($folder, strlen($root.'/packages/')))),
            [
                ...glob($root.'/packages/*/src/Queries', GLOB_ONLYDIR) ?: [],
                ...glob($root.'/packages/*/src/*/Queries', GLOB_ONLYDIR) ?: [],
            ],
        ),
    ];

    $unguarded = array_values(array_filter(
        $namespaces,
        static fn (string $namespace): bool => ! str_contains($neon, "- {$namespace}\n"),
    ));

    expect($unguarded)->toBe(
        [],
        'List each under guardedNamespaces of EloquentWriteOutsideActionRule (.ai/rules/queries.md): '.implode(', ', $unguarded),
    );
});

it('sends in-app notifications only through the inbox base', function (): void {
    $root = dirname(__DIR__, 2);
    $inboxBase = 'app/Notifications/InboxNotification.php';

    $sourceFiles = phpFilesUnder([$root.'/app', ...glob($root.'/packages/*/src', GLOB_ONLYDIR) ?: []]);

    $outsideTheBase = [];
    $declaringToDatabase = [];

    foreach ($sourceFiles as $path) {
        if ($path === $inboxBase) {
            continue;
        }

        $source = (string) file_get_contents($root.'/'.$path);

        if (preg_match('/->\s*(sendToDatabase\s*\(|toDatabase\s*\(\s*\))/', $source) === 1) {
            $outsideTheBase[] = $path;
        }

        if (preg_match('/function\s+toDatabase\s*\(/', $source) !== 1) {
            continue;
        }

        preg_match('/^namespace\s+([^;]+);/m', $source, $namespace);
        preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $class);

        $name = isset($class[1]) ? ($namespace[1] ?? '').'\\'.$class[1] : null;

        if ($name === null || ! is_subclass_of($name, InboxNotification::class)) {
            $declaringToDatabase[] = $path;
        }
    }

    expect($declaringToDatabase)->toBe(
        [],
        'A notification written to the database extends InboxNotification, which owns toDatabase(). Fix: '.implode(', ', $declaringToDatabase),
    );

    expect($outsideTheBase)->toBe(
        [],
        'A bell row always carries its workspace, subject and reason, so it is written by InboxChannel for an InboxNotification. '.
        'Send an InboxNotification instead of calling sendToDatabase() or toDatabase(): '.implode(', ', $outsideTheBase),
    );
});

it('retries every queued mail and notification after a provider failure', function (): void {
    $root = dirname(__DIR__, 2);
    $withoutRetries = [];

    foreach (phpFilesUnder([$root.'/app', ...glob($root.'/packages/*/src', GLOB_ONLYDIR) ?: []]) as $path) {
        $source = (string) file_get_contents($root.'/'.$path);

        if (preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1
            || preg_match('/^(?:final\s+|readonly\s+)*class\s+(\w+)/m', $source, $class) !== 1) {
            continue;
        }

        $reflection = new ReflectionClass($namespace[1].'\\'.$class[1]);

        if (! $reflection->implementsInterface(ShouldQueue::class)) {
            continue;
        }

        if (! $reflection->isSubclassOf(Mailable::class) && ! $reflection->isSubclassOf(Notification::class)) {
            continue;
        }

        if (! declaresQueueAttribute($reflection, Tries::class) || ! declaresQueueAttribute($reflection, Backoff::class)) {
            $withoutRetries[] = $path;
        }
    }

    expect($withoutRetries)->toBe(
        [],
        'Queued mail runs on the default queue, which tries a job once, so one provider 502 loses the message. '.
        'Declare #[Tries] and #[Backoff] on: '.implode(', ', $withoutRetries),
    );
});

it('keeps each negated arch expectation to one layer', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (glob($root.'/tests/Arch/*.php') ?: [] as $file) {
        $source = (string) file_get_contents($file);

        preg_match_all('/->expect\(\s*\[(.*?)\]\s*\)(.*?);/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            $layers = preg_match_all('/([\'"]).+?\1/', $match[1][0]);
            $negatesUse = preg_match('/->not\s*->\s*(toUse|toBeUsedIn)\(/', $match[2][0]) === 1;

            if ($layers < 2 || ! $negatesUse) {
                continue;
            }

            $line = substr_count($source, "\n", 0, $match[0][1]) + 1;
            $offenders[] = str_replace($root.'/', '', $file).':'.$line;
        }
    }

    expect($offenders)->toBe(
        [],
        'A negated toUse over several layers only fails when every layer violates at once '.
        '(.ai/guidelines/relaticle/testing.md). Write one arch() per layer in a foreach: '.implode(', ', $offenders),
    );
});

it('keeps every Tailwind source on disk, and every core one inside the Docker frontend stage', function (): void {
    $root = dirname(__DIR__, 2);

    preg_match('/^FROM \S+ AS frontend$(.*?)^FROM /ms', (string) file_get_contents($root.'/Dockerfile'), $stage);
    preg_match_all('#^COPY\s.*\s(\S+)$|target=(/app/[^\s,]+)#m', $stage[1] ?? '', $copies);
    $copied = array_values(array_filter(array_map(
        static fn (string $destination): string => trim((string) preg_replace('#^(/app/|\./)#', '', $destination), '/'),
        [...$copies[1], ...$copies[2]],
    )));

    $stylesheets = [];

    foreach ([$root.'/resources/css', ...glob($root.'/packages/*/resources/css', GLOB_ONLYDIR) ?: []] as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'css') {
                $stylesheets[] = $file->getPathname();
            }
        }
    }

    $problems = [];

    foreach ($stylesheets as $stylesheet) {
        $css = (string) file_get_contents($stylesheet);
        $name = str_replace($root.'/', '', $stylesheet);
        $isCloudStylesheet = str_starts_with($name, 'packages/Cloud/');

        preg_match_all('/^@import\s+([\'"])tailwindcss\1(.*)$/m', $css, $imports);

        preg_match_all('/^@(?:import|source)\s+([\'"])(.+?)\1/m', $css, $references);

        foreach ($references[2] as $reference) {
            if (! $isCloudStylesheet && str_contains($reference, 'packages/Cloud')) {
                $problems[] = "{$name}: {$reference} names the cloud package, which the image and self-hosted builds do not contain";
            }
        }

        foreach ($imports[2] as $modifiers) {
            if (! str_contains($modifiers, 'source(none)')) {
                $problems[] = "{$name} imports tailwindcss without source(none)";
            }
        }

        preg_match_all('/^@source\s+([\'"])(.+?)\1/m', $css, $sources);

        foreach ($sources[2] as $source) {
            $path = realpath(dirname($stylesheet).'/'.preg_replace('#/\*.*$#', '', $source));

            if ($path === false) {
                $problems[] = "{$name}: {$source} does not exist";

                continue;
            }

            $relative = str_replace($root.'/', '', $path);

            if ($isCloudStylesheet) {
                continue;
            }

            if (! array_any($copied, static fn (string $directory): bool => $relative === $directory || str_starts_with($relative, $directory.'/'))) {
                $problems[] = "{$name}: {$source} is not copied or mounted in the Dockerfile frontend stage";
            }
        }
    }

    expect($copied)->not->toBeEmpty()
        ->and((string) file_get_contents($root.'/.dockerignore'))->toContain('/packages/Cloud')
        ->and($problems)->toBe(
            [],
            'Self-hosted images would ship CSS that differs from production (.ai/guidelines/relaticle/ui.md). '.
            'The cloud package ships its own stylesheet, which the image never builds, so only core stylesheets must stay inside the frontend stage and none may name the cloud package: '.implode(', ', $problems),
        );
});

it('never reads the style attribute inside a :has() in a stylesheet', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach ([$root.'/resources/css', ...glob($root.'/packages/*/resources/css', GLOB_ONLYDIR) ?: []] as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'css') {
                continue;
            }

            $css = (string) preg_replace_callback('#/\*.*?\*/#s', static fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")), (string) file_get_contents($file->getPathname()));
            $offset = 0;

            while (($start = strpos($css, ':has(', $offset)) !== false) {
                $depth = 0;
                $end = $start + 4;

                do {
                    $depth += match ($css[$end]) {
                        '(' => 1,
                        ')' => -1,
                        default => 0,
                    };
                    $end++;
                } while ($depth > 0 && $end < strlen($css));

                if (str_contains(substr($css, $start, $end - $start), '[style')) {
                    $offenders[] = str_replace($root.'/', '', $file->getPathname()).':'.(substr_count(substr($css, 0, $start), "\n") + 1);
                }

                $offset = $end;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'Every x-show, transition and Livewire morph writes an inline style, and Chromium re-matches a :has() that reads the style attribute against the whole page each time: '.
        'on a list page that froze a sidebar toggle for over a second. Read an open menu from its trigger\'s aria-expanded and an open sheet from [data-open]: '.implode(', ', $offenders),
    );
});

it('names every custom attributes feature flag in the config, on or off', function (): void {
    $config = (string) file_get_contents(dirname(__DIR__, 2).'/config/custom-attributes.php');

    preg_match("/'features' => FeatureConfigurator::configure\(\)(.+?)\),\n\n/s", $config, $block);
    preg_match_all('/CustomAttributesFeature::([A-Z_]+)/', $block[1] ?? '', $named);

    $unnamed = array_values(array_diff(
        array_map(static fn (CustomAttributesFeature $feature): string => $feature->name, CustomAttributesFeature::cases()),
        $named[1],
    ));

    expect($unnamed)->toBe(
        [],
        'An unnamed flag takes the package default, so a package release can switch it on unseen. '.
        'Name it in the enable() or disable() list of config/custom-attributes.php: '.implode(', ', $unnamed),
    );
});

it('builds scripts with Vite, never with a bin script or a committed dist bundle', function (): void {
    $root = dirname(__DIR__, 2);
    $problems = [];

    foreach ([$root.'/resources', ...glob($root.'/packages/*/resources', GLOB_ONLYDIR) ?: []] as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
            if ($file->isDir() && $file->getFilename() === 'dist') {
                $problems[] = str_replace($root.'/', '', $file->getPathname()).' holds a built bundle';
            }
        }
    }

    foreach (glob($root.'/bin/*') ?: [] as $script) {
        if (preg_match('/(?:from\s+|import\s*\(\s*|require\s*\(\s*)([\'"])(?:vite|esbuild|rollup|rolldown|webpack)\1/', (string) file_get_contents($script)) === 1) {
            $problems[] = str_replace($root.'/', '', $script).' runs a bundler';
        }
    }

    expect($problems)->toBe(
        [],
        'vite.config.js builds every script that imports a package (.ai/guidelines/relaticle/ui.md): '.implode(', ', $problems),
    );
});

it('draws UI icons from Lucide, never from Heroicons', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (['app', 'resources/views', 'packages'] as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/Heroicon::|heroicon-/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = str_replace($root.'/', '', $file->getPathname());
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'UI icons are Lucide (.ai/guidelines/relaticle/ui.md). Use lucide-<name>. Offending files: '.implode(', ', $offenders),
    );
});

it('draws every chat button from the chat classes', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/packages/Chat/resources/views/livewire', FilesystemIterator::SKIP_DOTS)) as $file) {
        $contents = (string) preg_replace_callback('/\{\{--.*?--\}\}/s', fn (array $comment): string => str_repeat("\n", substr_count($comment[0], "\n")), (string) file_get_contents($file->getPathname()));

        preg_match_all('/<button\b/', $contents, $openings, PREG_OFFSET_CAPTURE);

        foreach ($openings[0] as [, $offset]) {
            $tag = bladeOpeningTag($contents, $offset);
            preg_match_all('/(?<![:\w-])class="([^"]*)"/', $tag, $static);
            preg_match('/@class\((.*)\)/s', $tag, $conditional);
            preg_match_all("/'([^']*)'/", $conditional[1] ?? '', $conditionalClasses);
            $classes = implode(' ', [...$static[1], ...$conditionalClasses[1]]);

            if (preg_match('/(^|\s)(chat|fi)-[\w-]+/', $classes) !== 1) {
                $offenders[] = str_replace($root.'/', '', $file->getPathname()).':'.(substr_count(substr($contents, 0, $offset), "\n") + 1);
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A chat button uses x-chat::icon-button, x-chat::button or a chat-* class from resources/css/theme.css (.ai/guidelines/relaticle/ui.md): '.implode(', ', $offenders),
    );
});

it('draws every chat block and bubble from the chat classes', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach (['packages/Chat/resources/views/livewire', 'packages/Chat/resources/js'] as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            foreach (file($file->getPathname()) ?: [] as $index => $line) {
                if (preg_match('/(?<![\\w-])rounded-(chat-block|2xl)(?![\\w-])/', $line) === 1) {
                    $offenders[] = $directory.'/'.str_replace($root.'/'.$directory.'/', '', $file->getPathname()).':'.($index + 1);
                }
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A chat block uses chat-block and a bubble or composer uses rounded-chat-bubble (.ai/guidelines/relaticle/ui.md): '.implode(', ', $offenders),
    );
});

it('reads the script of a part of a page through part()', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/resources/js", FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace($root.'/', '', $file->getPathname());

        if ($path !== 'resources/js/lib/part.tsx' && preg_match('/\blazy\(/', (string) file_get_contents($file->getPathname())) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe(
        [],
        'A part with a script of its own uses part() from resources/js/lib/part.tsx (.ai/rules/beyond-crud.md): '.implode(', ', $offenders),
    );
});

it('asks what a phone is with one query', function (): void {
    $root = dirname(__DIR__, 2);
    $phone = '(width < 40rem), (width < 64rem) and (height < 30rem)';
    $owners = ['resources/js/filament/phone-screen.js', 'packages/Chat/resources/views/filament/pages/chat-conversation.blade.php'];

    expect(file_get_contents($root.'/vite.config.js'))->toContain("const side = '((width < 64rem) and (height < 30rem))'");

    foreach ($owners as $owner) {
        expect(file_get_contents("{$root}/{$owner}"))->toContain("window.matchMedia('{$phone}')");
    }

    $offenders = [];
    $directories = ['resources/js', 'resources/views/filament', 'resources/views/livewire', ...array_map(
        fn (string $package): string => "packages/{$package}/resources",
        ['Chat', 'CustomAttributes', 'EmailIntegration', 'ImportWizard'],
    )];

    foreach ($directories as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$directory}", FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace($root.'/', '', $file->getPathname());

            if (in_array($path, $owners, true)) {
                continue;
            }

            if (preg_match('/matchMedia\([^)]*\((max-width|width <)|innerWidth\s*<=?\s*\d/', (string) file_get_contents($file->getPathname())) === 1) {
                $offenders[] = $path;
            }
        }
    }

    expect($offenders)->toBe(
        [],
        'A panel script asks window.phoneScreen.matches (.ai/rules/phone.md): '.implode(', ', $offenders),
    );
});
