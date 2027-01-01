<?php

declare(strict_types=1);

use App\Models\User;
use App\Providers\MacroServiceProvider;
use App\Support\AppRoutes;
use App\Web\Account\Controllers\ProfileController;
use App\Web\Account\Controllers\SecurityController;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Relaticle\Chat\ChatServiceProvider;

mutates(
    ProfileController::class,
    SecurityController::class,
    SettingsMenu::class,
    AppRoutes::class,
    MacroServiceProvider::class,
    ChatServiceProvider::class,
);

describe('app routes - path mode (default)', function (): void {
    it('registers the app routes below the app path with no domain constraint', function (): void {
        $login = Route::getRoutes()->getByName('app.login');

        expect($login->getDomain())->toBeNull()
            ->and($login->uri())->toBe(config('app.app_panel_path', 'app').'/login')
            ->and(Route::getRoutes()->getByName('app.companies.index')->uri())->toBe(config('app.app_panel_path', 'app').'/{workspace}/companies');
    });

    it('serves login page at the app path', function (): void {
        $panelPath = config('app.app_panel_path', 'app');

        $this->get("/{$panelPath}/login")->assertOk();
    });

    it('heads each settings page of the member with its menu label', function (string $route): void {
        $user = User::factory()->withWorkspace()->create();
        $this->actingAs($user);

        $this->get(route($route, $user->currentWorkspace))->assertOk()->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('strings.title', fn (string $title): bool => collect($page->toArray()['props']['menu'])->firstWhere('isActive', true)['label'] === $title));
    })->with(['app.settings.profile', 'app.settings.security', 'app.settings.notifications', 'app.settings.access-tokens', 'app.settings.appearance']);
});

describe('getAppUrl macro - path mode', function (): void {
    beforeEach(function (): void {
        config([
            'app.app_panel_domain' => null,
            'app.app_panel_path' => 'app',
            'app.url' => 'https://example.com',
        ]);
    });

    it('returns path-based URL with default path', function (): void {
        expect(url()->getAppUrl('login'))->toBe('https://example.com/app/login')
            ->and(url()->getAppUrl())->toBe('https://example.com/app');
    });

    it('handles custom panel path', function (): void {
        config(['app.app_panel_path' => 'crm']);

        expect(url()->getAppUrl('login'))->toBe('https://example.com/crm/login');
    });

    it('handles port in APP_URL for Docker deployments', function (): void {
        config(['app.url' => 'http://localhost:8080']);

        expect(url()->getAppUrl('login'))->toBe('http://localhost:8080/app/login');
    });

    it('handles IP address with port', function (): void {
        config(['app.url' => 'http://192.168.1.100:8080']);

        expect(url()->getAppUrl('dashboard'))->toBe('http://192.168.1.100:8080/app/dashboard');
    });

    it('handles nested path segments', function (): void {
        expect(url()->getAppUrl('workspaces/1/companies'))->toBe('https://example.com/app/workspaces/1/companies');
    });

    it('handles path with leading slash', function (): void {
        expect(url()->getAppUrl('/login'))->toBe('https://example.com/app/login');
    });

    it('handles http scheme', function (): void {
        config(['app.url' => 'http://example.com']);

        expect(url()->getAppUrl('login'))->toBe('http://example.com/app/login');
    });

    it('strips trailing slash from APP_URL', function (): void {
        config(['app.url' => 'https://example.com/']);

        expect(url()->getAppUrl('login'))->toBe('https://example.com/app/login');
    });
});

describe('getAppUrl macro - domain mode', function (): void {
    beforeEach(function (): void {
        config([
            'app.app_panel_domain' => 'app.example.com',
            'app.url' => 'https://example.com',
        ]);
    });

    it('returns domain-based URL when APP_PANEL_DOMAIN is set', function (): void {
        expect(url()->getAppUrl('login'))->toBe('https://app.example.com/login')
            ->and(url()->getAppUrl())->toBe('https://app.example.com');
    });

    it('uses scheme from APP_URL', function (): void {
        config([
            'app.app_panel_domain' => 'crm.example.com',
            'app.url' => 'http://example.com',
        ]);

        expect(url()->getAppUrl('login'))->toBe('http://crm.example.com/login');
    });

    it('handles nested path segments', function (): void {
        expect(url()->getAppUrl('workspaces/1/companies'))->toBe('https://app.example.com/workspaces/1/companies');
    });

    it('handles path with leading slash', function (): void {
        expect(url()->getAppUrl('/login'))->toBe('https://app.example.com/login');
    });

    it('preserves port from APP_URL', function (): void {
        config([
            'app.app_panel_domain' => 'app.localhost',
            'app.url' => 'http://localhost:8080',
        ]);

        expect(url()->getAppUrl('login'))->toBe('http://app.localhost:8080/login')
            ->and(url()->getAppUrl())->toBe('http://app.localhost:8080');
    });
});

describe('getPublicUrl macro', function (): void {
    it('returns APP_URL based URL', function (): void {
        config(['app.url' => 'https://example.com']);

        expect(url()->getPublicUrl('about'))->toBe('https://example.com/about');
    });

    it('returns clean base URL when path is empty', function (): void {
        config(['app.url' => 'https://example.com']);

        expect(url()->getPublicUrl())->toBe('https://example.com');
    });

    it('preserves port in URL', function (): void {
        config(['app.url' => 'http://localhost:8080']);

        expect(url()->getPublicUrl('about'))->toBe('http://localhost:8080/about');
    });

    it('is not affected by app panel domain config', function (): void {
        config([
            'app.app_panel_domain' => 'app.example.com',
            'app.url' => 'https://example.com',
        ]);

        expect(url()->getPublicUrl('about'))->toBe('https://example.com/about');
    });
});

/**
 * Chat cites every record as a `/r/{type}/{id}` chip. Production subdomain-routes
 * the app (APP_PANEL_DOMAIN), which strips the "/app" prefix off the workspace
 * routes and leaves `{workspace:slug}/people/{record}` matching `/r/people/{id}`
 * as a person of workspace "r". App routes carry the domain and
 * Laravel matches every domain route ahead of every domainless one, so the chip
 * resolved locally and 404'd in production until ChatServiceProvider started
 * registering its routes on the app domain during the register phase.
 */
$recordPermalinkTypes = ['company', 'people', 'opportunity', 'task', 'note', 'custom_attribute'];

describe('chat record permalinks - path mode (default)', function () use ($recordPermalinkTypes): void {
    it('routes each permalink to the chat redirect', function (string $type): void {
        $this->get("/r/{$type}/01ABC");

        expect(Route::currentRouteName())->toBe('chat.record-redirect');
    })->with($recordPermalinkTypes);
});

describe('chat record permalinks - domain mode', function () use ($recordPermalinkTypes): void {
    beforeEach(function (): void {
        putenv('APP_PANEL_DOMAIN=app.example.com');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
        RouteServiceProvider::loadCachedRoutesUsing(null);
        LoadConfiguration::alwaysUse(null);
        $this->refreshApplication();
    });

    afterEach(function (): void {
        putenv('APP_PANEL_DOMAIN');
        CachedState::$cachedRoutes = null;
        CachedState::$cachedConfig = null;
    });

    it('routes each permalink to the chat redirect, not to a record page', function (string $type): void {
        $this->get("http://app.example.com/r/{$type}/01ABC");

        expect(Route::currentRouteName())->toBe('chat.record-redirect');
    })->with($recordPermalinkTypes);

    it('registers the app routes on the app domain with no path prefix', function (): void {
        $login = Route::getRoutes()->getByName('app.login');

        expect($login->getDomain())->toBe('app.example.com')
            ->and($login->uri())->toBe('login');
    });

    it('leaves record URLs to the app', function (): void {
        $this->get('http://app.example.com/acme/people/01ABC');

        expect(Route::currentRouteName())->toBe('app.people.view');
    });

    it('reads one segment as a workspace only when no fixed address has it', function (string $path, string $route): void {
        $this->get("http://app.example.com/{$path}");

        expect(Route::currentRouteName())->toBe($route);
    })->with([
        'the second step of a sign-in' => ['two-factor-challenge', 'two-factor.login'],
        'a forgotten password' => ['forgot-password', 'password.request'],
        'a workspace' => ['acme', 'app.home'],
    ]);
});

it('gives every chat route throttle its own bucket so limiters cannot starve each other', function (): void {
    $throttles = collect(app('router')->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'chat.'))
        ->flatMap(fn ($route) => collect($route->gatherMiddleware())
            ->filter(fn ($m): bool => is_string($m) && str_starts_with($m, 'throttle:'))
            ->map(fn (string $m): array => ['route' => (string) $route->getName(), 'middleware' => $m]))
        ->values();

    // Positive control first. Without it this test passes vacuously: rename the
    // route prefix, move the throttles into a group, or change how gatherMiddleware
    // stringifies them, and the collection is empty and the assertion below is green
    // while the protection it guards is gone.
    expect($throttles->count())->toBeGreaterThanOrEqual(10);

    // An inline throttle must carry a key prefix (the third argument). The default
    // signature is just the user id, so two unprefixed limiters on different routes
    // share one bucket and starve each other.
    $unprefixed = $throttles
        ->filter(fn (array $t): bool => preg_match('/^throttle:\d+,\d+(,\s*)?$/', $t['middleware']) === 1)
        ->map(fn (array $t): string => $t['route'].' '.$t['middleware'])
        ->values();

    expect($unprefixed->all())->toBe([]);
});

it('does not let one chat route consume another route\'s rate limit allowance', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    // Exhaust the mentions bucket (60/min).
    foreach (range(1, 61) as $ignored) {
        $response = $this->get(route('chat.mentions', ['q' => 'a']));
    }

    expect($response->status())->toBe(429);

    // A different route with its own bucket must be unaffected. This is the exact
    // regression the routes file documents: unprefixed limiters shared one bucket,
    // so mention autocompletes consumed the transcribe allowance.
    $conversations = $this->get(route('chat.conversations'));

    expect($conversations->status())->not->toBe(429);
});

test('profile and security have separate settings', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);

    $this->get(route('app.settings.profile', $user->currentWorkspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Account/Profile')
        ->has('profile')
        ->missing('passkeys')
        ->missing('sessions'));

    $this->get(route('app.settings.security', $user->currentWorkspace))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->has('passkeys')
        ->has('sessions')
        ->missing('profile'));
});
