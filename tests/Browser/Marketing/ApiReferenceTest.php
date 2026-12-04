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

it('offers the docs mcp server in the reference sidebar', function (): void {
    $page = $this->visit('/developers/api')->resize(1280, 900)
        ->assertSee('Fixture Ledger API')
        ->assertVisible('#api-reference .scalar-mcp-layer')
        ->assertScript('document.querySelector(\'#api-reference a[href*="utm_source=powered-by"]\').checkVisibility()', false);

    $cursor = $page->script('[...document.querySelectorAll("#api-reference .scalar-mcp-layer a")].map((link) => link.getAttribute("href")).find((href) => href.startsWith("cursor://"))');
    parse_str((string) parse_url((string) $cursor, PHP_URL_QUERY), $query);

    expect($query['name'] ?? null)->toBe('relaticle-docs')
        ->and(json_decode(base64_decode((string) ($query['config'] ?? '')), true))->toBe(['name' => 'relaticle-docs', 'url' => config('documentation.mcp_url')]);

    $page->assertNoJavaScriptErrors();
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
        ->click('button[aria-label="Light theme"]');

    $page->script('document.querySelector("#api-reference .scalar-app").dataset.mountMark = "first"');

    $read = <<<'JS'
        (() => {
            const app = document.querySelector('#api-reference .scalar-app');
            return [app.dataset.mountMark ?? 'remounted', getComputedStyle(app).getPropertyValue('--scalar-background-1')];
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
