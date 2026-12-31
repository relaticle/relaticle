<?php

declare(strict_types=1);

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\StartSession;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia;

mutates(StartSession::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$this->user->currentWorkspace->getKey()]);
    config()->set('session.lottery', [0, 100]);
    $forgetWhatTheLastRequestHeld = fn () => session()->flush();
    Event::listen(RouteMatched::class, $forgetWhatTheLastRequestHeld);
    $this->actingAs($this->user)->withCredentials();
    Filament::setCurrentPanel('app');
    $this->page = Dashboard::getUrl(tenant: $this->user->currentWorkspace);
    $this->inbox = "{$this->page}/frame/inbox";

    $this->openPage = function (): void {
        $this->withHeader('X-Inertia-Version', $this->get($this->page)->assertOk()->inertiaPage()['version']);
        $this->withCookie(config('session.cookie'), session()->getId());
    };
    $this->stored = fn (): array => unserialize(session()->getHandler()->read(session()->getId()));
    $this->leave = function (string $key, mixed $value): void {
        session()->getHandler()->write(session()->getId(), serialize([...($this->stored)(), $key => $value, '_flash' => ['new' => [], 'old' => [$key]]]));
    };
    $this->leaveMessage = fn () => ($this->leave)(SessionKey::FLASH_DATA, ['toast' => ['title' => 'Saved']]);
    $this->besideNextRequest = function (Closure $other): void {
        $isDone = false;
        DB::listen(function () use (&$isDone, $other): void {
            if (! $isDone) {
                $isDone = true;
                $other();
            }
        });
    };
});

dataset('session stores', [
    'database' => ['database', null],
    'cache' => ['memcached', 'array'],
    'any other' => ['array', null],
]);

it('keeps the message another request leaves while this one runs', function (string $driver, ?string $store, string $address, array $headers): void {
    config()->set(['session.driver' => $driver, 'session.store' => $store]);
    ($this->openPage)();

    ($this->besideNextRequest)($this->leaveMessage);
    $this->get($this->{$address}, $headers)->assertOk();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->hasFlash('toast.title', 'Saved'));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missingFlash('toast'));
})->with('session stores')->with([
    'a read of the inbox' => ['inbox', ['Accept' => 'application/json']],
    'a page read ahead' => ['page', ['Purpose' => 'prefetch', 'X-Inertia' => 'true']],
    'a visit' => ['page', []],
]);

it('leaves a waiting message for the visit', function (string $driver, ?string $store, string $address, array $headers): void {
    config()->set(['session.driver' => $driver, 'session.store' => $store]);
    ($this->openPage)();
    ($this->leaveMessage)();

    $this->get($this->{$address}, $headers)->assertOk();
    $this->get($this->{$address}, $headers)->assertOk();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->hasFlash('toast.title', 'Saved'));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missingFlash('toast'));
})->with('session stores')->with([
    'a read of the inbox' => ['inbox', ['Accept' => 'application/json']],
    'a page read ahead' => ['page', ['Purpose' => 'prefetch', 'X-Inertia' => 'true']],
]);

it('shows the errors of a refused form once', function (string $driver, ?string $store): void {
    config()->set(['session.driver' => $driver, 'session.store' => $store]);
    ($this->openPage)();
    ($this->leave)('errors', (new ViewErrorBag)->put('default', new MessageBag(['name' => 'Taken'])));

    $this->getJson($this->inbox)->assertOk();

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('errors.name', 'Taken'));
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->missing('errors.name'));
})->with('session stores');

it('keeps a session in use alive', function (string $driver, ?string $store): void {
    config()->set(['session.driver' => $driver, 'session.store' => $store, 'session.lifetime' => 120]);
    ($this->openPage)();
    $token = ($this->stored)()['_token'];

    foreach (range(1, 3) as $ignored) {
        $this->travel(90)->minutes();
        $this->getJson($this->inbox)->assertOk();
    }

    expect(($this->stored)()['_token'])->toBe($token);
})->with('session stores');

it('never brings an ended session back', function (string $driver, ?string $store): void {
    config()->set(['session.driver' => $driver, 'session.store' => $store, 'session.lifetime' => 120]);
    ($this->openPage)();
    $token = ($this->stored)()['_token'];

    $this->travel(121)->minutes();
    Auth::forgetGuards();
    $this->get($this->page, ['Purpose' => 'prefetch', 'X-Inertia' => 'true'])->assertRedirect();

    expect(($this->stored)()['_token'])->not->toBe($token);
})->with('session stores');

it('does not take a JSON answer for the page to go back to', function (): void {
    config()->set('session.driver', 'database');
    ($this->openPage)();

    $this->getJson($this->inbox)->assertOk();

    expect(($this->stored)()['_previous']['url'])->toBe($this->page);
});
