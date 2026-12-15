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
          - name: Entries
        paths:
          /api/v1/ledgers:
            get:
              tags: [Ledgers]
              summary: List ledgers
              responses:
                '200':
                  description: The ledgers.
          /api/v1/ledgers/{id}:
            get:
              tags: [Ledgers]
              summary: Show a ledger
              parameters:
                - name: id
                  in: path
                  required: true
                  schema:
                    type: integer
              responses:
                '200':
                  description: The ledger.
          /api/v1/entries:
            get:
              tags: [Entries]
              summary: List entries
              responses:
                '200':
                  description: The entries.
            post:
              tags: [Entries]
              summary: Create an entry
              responses:
                '201':
                  description: The entry.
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
        ->assertScript('document.querySelectorAll("main").length', 1)
        ->assertNoSmoke()
        ->assertNoAccessibilityIssues();
});

it('leaves the scalar mcp button and credit out of the reference sidebar', function (): void {
    config()->set('documentation.mcp_url', 'https://relaticle.test/docs-mcp');

    $this->visit('/developers/api')->resize(1280, 900)
        ->assertSee('Fixture Ledger API')
        ->assertScript('document.querySelectorAll("#api-reference .scalar-mcp-layer").length', 0)
        ->assertScript('document.querySelector(\'#api-reference a[href*="utm_source=powered-by"]\').checkVisibility()', false)
        ->assertNoJavaScriptErrors();
});

it('opens only the docs search dialog on the search shortcut', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900)
        ->assertSee('Fixture Ledger API');

    $page->keys('#api-reference', 'ControlOrMeta+k');

    expect($page->wait(0.5)->script(<<<'JS'
        [...document.querySelectorAll('dialog, [role="dialog"]')]
            .filter((dialog) => dialog.checkVisibility())
            .map((dialog) => dialog.closest('#api-reference') === null && dialog.contains(document.activeElement))
    JS))->toBe([true]);
});

it('lands a deep link on the operation slug built from its method and path', function (): void {
    $page = $this->visit('/openapi.json')->resize(1280, 900);

    $page->navigate($page->script('location.origin').'/developers/api#tag/ledgers/get-api-v1-ledgers-id')
        ->assertSee('Fixture Ledger API');

    expect($page->wait(1.5)->script(<<<'JS'
        (() => {
            const operation = document.querySelector('[id$="/tag/ledgers/get-api-v1-ledgers-id"]');
            return operation === null ? null : Math.round(operation.getBoundingClientRect().top) < 300;
        })()
    JS))->toBeTrue();
});

it('flips the reference background with the site theme without remounting it', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900);

    $page->assertSee('Fixture Ledger API')
        ->click('header button[aria-label="Light theme"]');

    $page->script('document.querySelector("#api-reference .scalar-app").dataset.mountMark = "first"');

    $read = <<<'JS'
        (() => {
            const app = document.querySelector('#api-reference .scalar-app');
            return [app.dataset.mountMark ?? 'remounted', getComputedStyle(app).getPropertyValue('--scalar-background-1')];
        })()
    JS;

    [$lightMark, $light] = $page->script($read);

    $page->click('header button[aria-label="Dark theme"]');

    [$darkMark, $dark] = $page->script($read);

    expect($lightMark)->toBe('first')
        ->and($darkMark)->toBe('first')
        ->and($dark)->not->toBe($light)
        ->and($page->script('document.body.classList.contains("dark-mode")'))->toBeTrue();
});

it('keeps the reference on the docs theme when scalar writes back its mounted mode', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900);

    $modes = '[...document.body.classList].filter((name) => name.endsWith("-mode"))';

    $page->assertSee('Fixture Ledger API')
        ->click('header button[aria-label="Dark theme"]');

    $page->script('(document.body.classList.toggle("dark-mode", false), document.body.classList.toggle("light-mode", true))');

    expect($page->script($modes))->toBe(['dark-mode']);

    $page->click('header button[aria-label="System theme"]');

    expect($page->script($modes))->toBe(['light-mode']);
});

it('fills the window below the one row docs header with the reference', function (int $width): void {
    $this->visit('/developers/api')->resize($width, 900)
        ->assertScript(<<<'JS'
            parseFloat(getComputedStyle(document.getElementById('api-reference')).minHeight)
                === window.innerHeight - document.querySelector('header').getBoundingClientRect().height
        JS, true);
})->with([390, 1280]);
