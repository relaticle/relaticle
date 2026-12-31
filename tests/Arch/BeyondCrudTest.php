<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Foundation\Http\FormRequest;
use Inertia\ProvidesInertiaProperties;

$applicationLayers = ['App\Web', 'App\Http', 'App\Filament', 'App\Livewire', 'App\Mcp', 'App\Scribe', 'App\Console'];

foreach ($applicationLayers as $applicationLayer) {
    arch("the domain does not know {$applicationLayer}")
        ->expect('App\Domain')
        ->not
        ->toUse($applicationLayer);
}

arch('the domain knows no request, session or page')
    ->expect('App\Domain')
    ->not
    ->toUse([
        'Inertia',
        'Livewire',
        'Illuminate\Http',
        'Illuminate\Support\Facades\Auth',
        'Illuminate\Support\Facades\Request',
        'Illuminate\Support\Facades\Session',
        'App\Support\CurrentWorkspace',
        'App\Attributes',
        'auth',
        'back',
        'redirect',
        'request',
        'response',
        'session',
    ]);

arch('the domain leaves the old panel framework behind')
    ->expect('App\Domain')
    ->not
    ->toUse('Filament')
    ->ignoring([
        // Leaves with the Filament exporters.
        'App\Domain\Records\Actions\ExportRecords',
    ]);

arch('the web app is used by the pages it draws, never by the rest of the app')
    ->expect('App\Web')
    ->toOnlyBeUsedIn([
        'App\Web',
        'App\Providers',
        // The old panel draws the same data until its last page is deleted.
        'App\Filament',
        'App\Livewire',
        'Relaticle\Chat\Http',
        'Relaticle\Cloud\Billing\Http',
        'Relaticle\EmailIntegration\Http',
        'Relaticle\ImportWizard\Http',
    ]);

arch('the web app does not know the other transports')
    ->expect('App\Web')
    ->not
    ->toUse(['App\Http', 'App\Mcp', 'App\Scribe', 'App\Console']);

arch('only the web app draws react pages')
    ->expect('Inertia')
    ->toOnlyBeUsedIn(['App\Web', 'App\Providers', 'Relaticle\Chat\Http', 'Relaticle\Cloud\Billing\Http', 'Relaticle\EmailIntegration\Http', 'Relaticle\ImportWizard\Http']);

arch('the web app leaves raw queries and transactions to the domain')
    ->expect('App\Web')
    ->not
    ->toUse('Illuminate\Support\Facades\DB');

foreach (areaNamespaces('Web', 'Controllers') as $controllers) {
    arch("{$controllers} take the workspace from #[ActiveWorkspace]")
        ->expect($controllers)
        ->not
        ->toUse('App\Support\CurrentWorkspace');
}

it('reaches the old panel from the web app only where a page still lives there', function (): void {
    $waitsForItsPage = [
        'App\Web\Chats\Presenters\SidebarChats',
        'App\Web\Inbox\Presenters\InboxPanel',
        'App\Web\Onboarding\Controllers\SampleDataController',
        'App\Web\Onboarding\Presenters\ActivationGuide',
        'App\Web\Onboarding\Presenters\SidebarGuide',
        'App\Web\Records\Enums\RecordPage',
        'App\Web\Records\Presenters\RecordCollectionProps',
        'App\Web\Search\ViewModels\SearchViewModel',
    ];

    $root = dirname(__DIR__, 2);
    $usesOldPanel = array_values(array_filter(
        areaClasses('Web', '*'),
        static fn (string $class): bool => preg_match('/^use App\\\\(Filament|Livewire)\\\\/m', (string) file_get_contents($root.'/app'.str_replace('\\', '/', substr($class, strlen('App'))).'.php')) === 1,
    ));

    expect(array_values(array_diff($usesOldPanel, $waitsForItsPage)))->toBe(
        [],
        'New code never depends on a Filament or Livewire class (.ai/rules/beyond-crud.md).',
    );

    expect(array_values(array_diff($waitsForItsPage, $usesOldPanel)))->toBe(
        [],
        'These classes no longer reach the old panel. Remove them from $waitsForItsPage.',
    );
});

foreach (['App\Domain', 'App\Web'] as $layer) {
    arch("{$layer} holds no debugging call")
        ->expect($layer)
        ->not
        ->toUse(['dd', 'ddd', 'dump', 'env', 'exit', 'ray']);
}

it('gives an area only the folders its layer knows', function (): void {
    $known = [
        'Domain' => ['Actions', 'Data', 'Enums', 'Events', 'Exceptions', 'Queries', 'Rules', 'Support'],
        'Web' => ['Controllers', 'Enums', 'Middleware', 'Presenters', 'Requests', 'Support', 'ViewModels'],
    ];

    $root = dirname(__DIR__, 2);
    $offenders = [];

    foreach ($known as $layer => $folders) {
        foreach (areaFolders($layer) as $path) {
            if (! in_array(basename($path), $folders, true)) {
                $offenders[] = $path;
            }
        }

        foreach ([...glob("{$root}/app/{$layer}/*.php") ?: [], ...glob("{$root}/app/{$layer}/*/*.php") ?: []] as $path) {
            $offenders[] = substr($path, strlen($root.'/'));
        }
    }

    expect($offenders)->toBe([], 'app/Domain and app/Web hold <Area>/<Folder>/<Class> (.ai/rules/beyond-crud.md): '.implode(', ', $offenders));
});

it('names every class of an area after its path', function (): void {
    $root = dirname(__DIR__, 2);
    $lost = array_values(array_filter(
        phpFilesUnder([$root.'/app/Domain', $root.'/app/Web']),
        static fn (string $path): bool => ($class = classAt($path)) === null || (! class_exists($class) && ! interface_exists($class) && ! enum_exists($class)),
    ));

    expect($lost)->toBe([], 'The namespace and the path of these files differ: '.implode(', ', $lost));
});

it('keeps each kind of class in its own folder', function (): void {
    $offenders = [];

    foreach (['Domain', 'Web'] as $layer) {
        foreach (areaClasses($layer, '*') as $class) {
            $folder = explode('\\', $class)[3];

            $home = match (true) {
                enum_exists($class) => 'Enums',
                is_subclass_of($class, Throwable::class) => 'Exceptions',
                is_subclass_of($class, FormRequest::class) => 'Requests',
                str_ends_with($class, 'Controller') => 'Controllers',
                str_ends_with($class, 'ViewModel') => 'ViewModels',
                $layer === 'Domain' && str_ends_with($class, 'Query') => 'Queries',
                default => null,
            };

            $isMisplaced = $home === null
                ? in_array($folder, ['Enums', 'Exceptions', 'Requests', 'Controllers', 'ViewModels', 'Queries'], true)
                : $folder !== $home;

            if ($isMisplaced) {
                $offenders[] = $class;
            }
        }
    }

    expect($offenders)->toBe([], 'A class lives in the folder of its kind (.ai/rules/beyond-crud.md): '.implode(', ', $offenders));
});

it('gives a web controller only the resource methods', function (): void {
    $allowed = ['__construct', '__invoke', 'index', 'show', 'create', 'store', 'edit', 'update', 'destroy'];
    $offenders = [];

    foreach (areaClasses('Web', 'Controllers') as $class) {
        foreach (new ReflectionClass($class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (! in_array($method->getName(), $allowed, true)) {
                $offenders[] = "{$class}::{$method->getName()}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('hands every react page a view model', function (): void {
    $root = dirname(__DIR__, 2);
    $offenders = array_values(array_filter(
        phpFilesUnder([$root.'/app/Web']),
        static fn (string $path): bool => preg_match('/Inertia::(render\(\'[^\']+\',|share\()\s*+(?!new \w+ViewModel\(|resolve\(\w+ViewModel::class)/', (string) file_get_contents($root.'/'.$path)) === 1,
    ));

    expect($offenders)->toBe([], 'A controller returns a view model, never an array of props (.ai/rules/beyond-crud.md): '.implode(', ', $offenders));
});

it('makes every view model something a response can take', function (): void {
    $offenders = array_values(array_filter(
        areaClasses('Web', 'ViewModels'),
        static fn (string $class): bool => ! is_subclass_of($class, ProvidesInertiaProperties::class) && ! is_subclass_of($class, Arrayable::class),
    ));

    expect($offenders)->toBe([]);
});
