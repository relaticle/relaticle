<?php

declare(strict_types=1);

use App\Filament\Exports\CompanyExporter;
use App\Http\Middleware\DenyIndexingOnSecondaryHosts;
use App\Http\Middleware\RedirectToPrimaryHost;
use App\Models\Export;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;

mutates(RedirectToPrimaryHost::class, DenyIndexingOnSecondaryHosts::class);

describe('public pages on secondary hosts', function (): void {
    it('permanently redirects a public page to the primary host', function (): void {
        $this->get('http://sysadmin.relaticle.test/.well-known/security.txt')
            ->assertStatus(301)
            ->assertRedirect('http://relaticle.test/.well-known/security.txt');
    });

    it('preserves the path and query string when redirecting', function (): void {
        $this->get('http://api.relaticle.test/.well-known/security.txt?utm_source=newsletter')
            ->assertRedirect('http://relaticle.test/.well-known/security.txt?utm_source=newsletter');
    });

    it('redirects on any unrecognised subdomain, not only configured ones', function (): void {
        $this->get('http://landing-typo.relaticle.test/.well-known/security.txt')
            ->assertRedirect('http://relaticle.test/.well-known/security.txt');
    });

    it('serves public pages normally on the primary host', function (): void {
        $this->get('http://relaticle.test/.well-known/security.txt')
            ->assertOk()
            ->assertHeaderMissing('X-Robots-Tag');
    });
});

describe('app plumbing on secondary hosts', function (): void {
    it('opens the app under an address that APP_URL does not name', function (): void {
        $this->get('http://crm.example.test/app/login')->assertOk();

        $user = User::factory()->withWorkspace()->create();

        $this->actingAs($user)->get("http://crm.example.test/app/{$user->currentWorkspace->slug}/companies")->assertOk();
    });

    it('leaves POST requests untouched', function (): void {
        $this->post('http://app.relaticle.test/logout')
            ->assertStatus(302)
            ->assertRedirect('http://app.relaticle.test/login');
    });

    it('leaves authenticated GET routes untouched', function (): void {
        $user = User::factory()->withPersonalWorkspace()->unverified()->create();

        $primaryStatus = $this->actingAs($user)->get('http://relaticle.test/email/verify')->status();
        $secondary = $this->actingAs($user)->get('http://app.relaticle.test/email/verify');

        expect($secondary->status())->toBe($primaryStatus)->not->toBe(301);
    });

    it('leaves signed routes untouched so host-bound signatures fail loudly instead of silently breaking', function (): void {
        $user = User::factory()->withPersonalWorkspace()->unverified()->create();

        $this->actingAs($user)
            ->get('http://app.relaticle.test/email/verify/'.$user->getKey().'/invalid-hash?signature=invalid')
            ->assertForbidden();
    });

    it('leaves the broadcasting auth endpoint untouched', function (): void {
        $primaryStatus = $this->get('http://relaticle.test/broadcasting/auth')->status();
        $secondary = $this->get('http://app.relaticle.test/broadcasting/auth');

        expect($secondary->status())->toBe($primaryStatus)->not->toBe(301);
    });

    it('keeps the socialite redirect on the requesting host so the oauth redirect_uri does not change', function (): void {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.redirect' => '/auth/callback/google',
        ]);

        $location = (string) $this->get('http://app.relaticle.test/auth/redirect/google')
            ->assertStatus(302)
            ->headers->get('Location');

        expect($location)->toStartWith('https://accounts.google.com/o/oauth2/auth');
        expect(urldecode($location))->toContain('redirect_uri=http://app.relaticle.test/auth/callback/google');
    });

    it('exchanges the socialite code with the redirect_uri of the requesting host', function (): void {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.redirect' => '/auth/callback/google',
        ]);

        $driver = Mockery::mock(GoogleProvider::class);
        $driver->shouldReceive('redirectUrl')->once()->with('http://app.relaticle.test/auth/callback/google')->andReturnSelf();
        $driver->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get('http://app.relaticle.test/auth/callback/google?code=accepted')
            ->assertRedirect();
    });

    it('keeps an absolute socialite callback as configured', function (): void {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.redirect' => 'https://login.example.com/auth/callback/google',
        ]);

        $location = (string) $this->get('http://app.relaticle.test/auth/redirect/google')
            ->assertStatus(302)
            ->headers->get('Location');

        expect(urldecode($location))->toContain('redirect_uri=https://login.example.com/auth/callback/google');
    });

    it('serves the guest passkey sign-in options on the app host so the ceremony stays same-origin', function (): void {
        $this->get('http://app.relaticle.test/passkeys/login/options')
            ->assertOk()
            ->assertJsonStructure(['options' => ['challenge']]);
    });

    it('leaves filament export downloads untouched', function (): void {
        $user = User::factory()->withPersonalWorkspace()->create();

        $export = new Export;
        $export->user()->associate($user);
        $export->forceFill([
            'exporter' => CompanyExporter::class,
            'file_disk' => 'local',
            'total_rows' => 1,
        ])->save();

        $uri = "filament/exports/{$export->getKey()}/download";

        $primaryStatus = $this->get("http://relaticle.test/{$uri}")->status();
        $secondary = $this->get("http://app.relaticle.test/{$uri}");

        expect($secondary->status())->toBe($primaryStatus)->not->toBe(301);
    });
});

describe('indexing on secondary hosts', function (): void {
    it('marks every secondary-host response noindex', function (): void {
        $this->get('http://sysadmin.relaticle.test/.well-known/security.txt')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });

    it('marks the api root banner noindex even though it short-circuits the stack', function (): void {
        config(['app.api_domain' => 'api.relaticle.test']);

        $this->get('http://api.relaticle.test/')
            ->assertOk()
            ->assertJsonPath('name', 'Relaticle API')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });

    it('marks the mcp browser banner noindex', function (): void {
        config(['app.mcp_domain' => 'mcp.relaticle.test']);

        $this->get('http://mcp.relaticle.test/', ['Sec-Fetch-Mode' => 'navigate', 'Accept' => 'text/html'])
            ->assertOk()
            ->assertJsonPath('name', 'Relaticle MCP Server')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });
});
