<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Clusters\Cluster;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Inertia\Support\Header;
use Livewire\Component;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

$startWithEmail = function (string $isOn): void {
    putenv("RELATICLE_FEATURE_EMAIL_INTEGRATION={$isOn}");
    $_ENV['RELATICLE_FEATURE_EMAIL_INTEGRATION'] = $_SERVER['RELATICLE_FEATURE_EMAIL_INTEGRATION'] = $isOn;
    CachedState::$cachedRoutes = null;
    CachedState::$cachedConfig = null;
};

afterEach(fn () => $startWithEmail('true'));

it('smoke: every page that names a React controller is drawn by React', function (bool $hasEmail) use ($startWithEmail): void {
    if (! $hasEmail) {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");
        $startWithEmail('false');
        RouteServiceProvider::loadCachedRoutesUsing(null);
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();
        config(["database.connections.{$connection}.database" => $database]);
        DB::purge($connection);
        $this->refreshDatabase();
        $this->withoutVite();
    }

    expect(config('relaticle.features.email_integration'))->toBe($hasEmail);

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();
    config()->set(['relaticle.features.billing' => true, 'relaticle.features.react_pages' => [$workspace->getKey()]]);
    $this->actingAs($user);
    $records = [
        'companies' => Company::factory()->recycle([$user, $workspace])->create(),
        'people' => People::factory()->recycle([$user, $workspace])->create(),
        'opportunities' => Opportunity::factory()->recycle([$user, $workspace])->create(),
    ];
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->recycle([$user, $workspace])->create());
    $pages = collect(Routes::getRoutes()->getRoutesByName())->filter(
        fn (Route $route): bool => str_contains($route->uri(), '{tenant') && array_any($route->middleware(), fn (string $middleware): bool => str_starts_with($middleware, 'react.pages:')),
    );

    $answers = $pages->map(function (Route $route, string $name) use ($workspace, $records, $mailbox): string {
        $record = $records[Str::before(Str::after($route->uri(), '}/'), '/')] ?? null;
        $answer = $this->followingRedirects()->get(route($name, ['tenant' => $workspace, ...Arr::only(['record' => $record, 'account' => $mailbox], $route->parameterNames())]));

        return $answer->getStatusCode().' '.($answer->baseResponse->headers->get('Vary') === Header::INERTIA ? 'React' : 'other').' '.$answer->baseResponse->headers->get('Cache-Control');
    });

    expect($pages->count())->toBeGreaterThan(15)
        ->and($answers->reject(fn (string $answer): bool => $answer === '200 React no-store, private')->all())->toBe([]);
})->with(['email on' => true, 'email off, as a new self-hosted install' => false]);

it('smoke: every page of the app panel names a React controller', function (): void {
    $pages = collect(Routes::getRoutes()->getRoutesByName())->filter(
        fn (Route $route, string $name): bool => str_starts_with($name, 'filament.app.') && is_subclass_of((string) $route->getControllerClass(), Component::class) && ! is_subclass_of((string) $route->getControllerClass(), Cluster::class),
    );
    $isReact = fn (Route $route): bool => array_any($route->gatherMiddleware(), fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'react.pages:'));

    expect($pages->count())->toBeGreaterThan(20)
        ->and($pages->reject($isReact)->keys()->all())->toBe([]);
});
