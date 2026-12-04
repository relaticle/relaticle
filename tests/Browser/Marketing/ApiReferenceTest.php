<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;

pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    Storage::fake('local');
    Storage::disk('local')->put('scribe/openapi.yaml', <<<'YAML'
        openapi: 3.1.0
        info:
          title: Fixture Ledger API
          version: 1.0.0
        servers:
          - url: http://localhost
        components:
          securitySchemes:
            default:
              type: http
              scheme: bearer
        security:
          - default: []
        tags:
          - name: Ledgers
        paths:
          /api/v1/ledgers:
            get:
              tags: [Ledgers]
              summary: List ledgers
              responses:
                '200':
                  description: The ledgers.
        YAML);
});

it('renders the reference from the spec with the bearer field in its auth section', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900);

    $page->assertSee('Fixture Ledger API')
        ->assertVisible('#api-reference .scalar-reference-intro-auth input')
        ->assertScript(<<<'JS'
            (() => {
                const input = document.querySelector('#api-reference .scalar-reference-intro-auth input');
                return document.getElementById(input.getAttribute('aria-labelledby')).textContent.includes('Bearer');
            })()
        JS, true)
        ->assertNoSmoke();
});

it('flips the reference background with the site theme without remounting it', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900);

    $page->assertSee('Fixture Ledger API')
        ->click('button[aria-label="Light theme"]');

    $read = <<<'JS'
        (() => {
            const app = document.querySelector('#api-reference .scalar-app');
            app.dataset.mountMark ??= 'first';
            return [app.dataset.mountMark, getComputedStyle(app).getPropertyValue('--scalar-background-1')];
        })()
    JS;

    [$lightMark, $light] = $page->script($read);

    $page->click('button[aria-label="Dark theme"]');

    [$darkMark, $dark] = $page->script($read);

    expect($lightMark)->toBe('first')
        ->and($darkMark)->toBe('first')
        ->and($dark)->not->toBe($light)
        ->and($page->script('document.body.classList.contains("dark-mode")'))->toBeTrue();
});
