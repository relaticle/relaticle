<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Inertia\Support\Header;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

$startWithEmail = function (string $isOn): void {
    putenv("RELATICLE_FEATURE_EMAIL_INTEGRATION={$isOn}");
    $_ENV['RELATICLE_FEATURE_EMAIL_INTEGRATION'] = $_SERVER['RELATICLE_FEATURE_EMAIL_INTEGRATION'] = $isOn;
    CachedState::$cachedRoutes = null;
    CachedState::$cachedConfig = null;
};

afterEach(fn () => $startWithEmail('true'));

it('smoke: every page of a workspace is drawn by React', function (bool $hasEmail) use ($startWithEmail): void {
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
    config()->set(['relaticle.features.billing' => true]);
    $this->actingAs($user);
    $records = [
        'companies' => Company::factory()->recycle([$user, $workspace])->create(),
        'people' => People::factory()->recycle([$user, $workspace])->create(),
        'opportunities' => Opportunity::factory()->recycle([$user, $workspace])->create(),
    ];
    $mailbox = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->recycle([$user, $workspace])->create());
    $pages = collect(Routes::getRoutes()->getRoutesByName())->filter(
        fn (Route $route): bool => str_contains($route->uri(), '{workspace}') && in_array('react.pages', $route->gatherMiddleware(), true),
    );

    $answers = $pages->map(function (Route $route, string $name) use ($workspace, $records, $mailbox): string {
        $record = $records[Str::before(Str::after($route->uri(), '}/'), '/')] ?? null;
        $answer = $this->followingRedirects()->get(route($name, ['workspace' => $workspace, ...Arr::only(['record' => $record, 'account' => $mailbox], $route->parameterNames())]));

        return $answer->getStatusCode().' '.($answer->baseResponse->headers->get('Vary') === Header::INERTIA ? 'React' : 'other').' '.$answer->baseResponse->headers->get('Cache-Control');
    });

    $isOpen = fn (string $name): bool => $hasEmail || ! str_contains($name, 'email');

    expect($pages->count())->toBeGreaterThan(15)
        ->and($answers->reject(fn (string $answer, string $name): bool => $answer === ($isOpen($name) ? '200' : '404').' React no-store, private')->all())->toBe([]);
})->with(['email on' => true, 'email off, as a new self-hosted install' => false]);
