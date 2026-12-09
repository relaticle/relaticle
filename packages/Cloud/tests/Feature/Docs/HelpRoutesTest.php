<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Models\User;
use App\Support\Auth\LoginDestination;
use App\Support\Locales;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Docs\Support\DocsHub;
use Relaticle\Cloud\Docs\Support\DocsNavigation;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\Documentation\Support\HeadingAnchors;
use Relaticle\Ink\Models\Post;

dataset('documentation shell pages', [
    '/help',
    '/help/getting-started',
    '/help/getting-started/create-your-first-company',
    '/developers',
    '/developers/mcp',
    '/developers/mcp/laravel-agent-kit',
]);

mutates(DocsNavigation::class, DocsHub::class);

it('links every hub question and start step to a real page in every locale', function (string $locale): void {
    $hub = app(DocsHub::class);
    $repository = app(DocsRepository::class);
    $questions = Locales::within($locale, fn (): array => [...$hub->questions(DocUrl::HELP), ...$hub->questions(DocUrl::DOCS)]);
    $startHere = Locales::within($locale, fn (): array => $hub->startHere());

    expect(array_column($questions, 'path'))->toBe([
        'help/custom-attributes/add-and-manage-fields',
        'help/workspace/manage-members-and-roles',
        'help/records/restore-deleted-records',
        'help/ai-assistant/approve-what-the-assistant-changes',
        'docs/self-hosting/overview',
        'docs/self-hosting/overview',
        'docs/rest-api/authentication',
        'docs/rest-api/rate-limits',
    ])
        ->and(array_map(fn (DocPage $page): string => $page->path, $startHere))->toBe([
            'help/getting-started/create-your-first-company',
            'help/getting-started/add-your-first-person',
            'help/getting-started/track-a-deal-through-the-pipeline',
            'help/getting-started/import-your-existing-data',
            'help/getting-started/use-custom-attributes',
            'help/getting-started/invite-your-team',
            'help/getting-started/find-anything-with-search-and-filters',
        ]);

    foreach ($questions as $question) {
        $page = $repository->find($question['path'], $locale);
        $section = parse_url($question['url'], PHP_URL_FRAGMENT);

        expect($page)->toBeInstanceOf(DocPage::class)
            ->and(Str::before($question['url'], '#'))->toBe(Locales::within($locale, fn (): string => DocUrl::page($page)))
            ->and($question['question'])->toEndWith('?')
            ->and($question['question'])->not->toStartWith('cloud::');

        if ($section !== null) {
            expect(app(HeadingAnchors::class)($page->body))->toContain($section);
        }
    }

    expect(array_column($questions, 'url'))->toBe(array_values(array_unique(array_column($questions, 'url'))));
})->with(['en', 'de', 'es', 'fr', 'it']);

it('opens the docker and upgrade questions at the heading their english section translates to', function (string $locale): void {
    $repository = app(DocsRepository::class);
    $anchors = app(HeadingAnchors::class);
    $english = $anchors($repository->find('docs/self-hosting/overview', 'en')->body);
    $translated = $anchors($repository->find('docs/self-hosting/overview', $locale)->body);
    $sections = array_map(
        fn (array $question): ?string => parse_url($question['url'], PHP_URL_FRAGMENT),
        array_values(array_filter(
            Locales::within($locale, fn (): array => app(DocsHub::class)->questions(DocUrl::DOCS)),
            fn (array $question): bool => $question['path'] === 'docs/self-hosting/overview',
        )),
    );

    expect($english)->toContain('quick-start', 'upgrade')
        ->and($translated)->toHaveSameSize($english)
        ->and($sections)->toBe([
            $translated[array_search('quick-start', $english, true)],
            $translated[array_search('upgrade', $english, true)],
        ]);
})->with(['en', 'de', 'es', 'fr', 'it']);

it('finds the page of every hub question with its search words in every locale', function (string $locale): void {
    $questions = Locales::within($locale, fn (): array => [
        ...app(DocsHub::class)->questions(DocUrl::HELP),
        ...app(DocsHub::class)->questions(DocUrl::DOCS),
    ]);

    $records = app(BuildSearchIndex::class)($locale)['records'];

    foreach ($questions as $question) {
        preg_match_all('/[\p{L}\p{N}]{2,}/u', mb_strtolower($question['search']), $words);
        $matching = array_filter(
            $records,
            fn (array $record): bool => $record['path'] === $question['path'] && array_all(
                $words[0],
                fn (string $word): bool => str_contains(mb_strtolower("{$record['title']} {$record['section']} {$record['content']}"), $word),
            ),
        );

        expect($words[0])->not->toBeEmpty()
            ->and($matching)->not->toBeEmpty();
    }
})->with(['en', 'de', 'es', 'fr', 'it']);

it('opens the help hub with search, start here, then categories', function (): void {
    $document = HTMLDocument::createFromString($this->get('/help')->assertOk()->getContent(), LIBXML_NOERROR);
    $hub = app(DocsHub::class);
    $hrefs = fn (string $selector): array => array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($document->querySelectorAll($selector)),
    );
    $sections = array_map(
        fn (Element $section): string => (string) $section->getAttribute('data-hub-section'),
        iterator_to_array($document->querySelectorAll('[data-hub-section]')),
    );

    expect($sections)->toBe(['search', 'start-here', 'categories'])
        ->and($hrefs('[data-hub-section="search"] a[data-hub-question]'))->toBe(array_column($hub->questions(DocUrl::HELP), 'url'))
        ->and($hrefs('[data-hub-section="start-here"] ol a'))->toBe(array_map(DocUrl::page(...), $hub->startHere()))
        ->and($hrefs('[data-hub-section="categories"] [data-hub-category]'))->toBe(array_column($hub->topics(), 'url'))
        ->and($hrefs('[data-hub-section="categories"] [data-hub-category]'))->not->toContain(url('/help/getting-started'))
        ->and($hub->topics())->toHaveCount(count(app(DocsNavigation::class)->forArea(DocUrl::HELP)) - 1);
});

it('renders the German help hub with German questions and start steps', function (): void {
    $document = HTMLDocument::createFromString($this->get('/de/help')->assertOk()->getContent(), LIBXML_NOERROR);
    $questions = Locales::within('de', fn (): array => app(DocsHub::class)->questions(DocUrl::HELP));
    $texts = array_map(
        fn (Element $link): string => trim((string) $link->textContent),
        iterator_to_array($document->querySelectorAll('a[data-hub-question]')),
    );

    expect($texts)->toBe(array_column($questions, 'question'))
        ->and($texts)->not->toBe(array_column(Locales::within('en', fn (): array => app(DocsHub::class)->questions(DocUrl::HELP)), 'question'))
        ->and($document->querySelector('[data-hub-section="start-here"] ol a')?->getAttribute('href'))->toStartWith(DocUrl::root().'/de/help/')
        ->and(trim((string) $document->querySelector('[data-hub-section="categories"] a[href="'.app(DocsNavigation::class)->apiReference()['url'].'"]')?->textContent))->toBe(Locales::within('de', fn (): string => app(DocsNavigation::class)->apiReference()['title']));
});

it('renders the help hub with category cards', function (): void {
    $this->get('/help')->assertOk()->assertSee('Getting started', false);
});

it('renders a category page', function (): void {
    $this->get('/help/getting-started')
        ->assertOk()
        ->assertSee('Getting started', false)
        ->assertSee('Create your first company', false);
});

it('renders an article with its rendered body', function (): void {
    $this->get('/help/getting-started/create-your-first-company')
        ->assertOk()
        ->assertSee('Create your first company', false);
});

it('tells the reader a paused trial workspace is deleted after 60 days with no sign-in', function (): void {
    withHostedBilling();

    $this->get('/help/workspace/billing-and-plans')
        ->assertOk()
        ->assertSeeText('We keep a paused trial workspace for 60 days after the last sign-in. If no one signs in or chooses a plan in that time, we delete it and its records. We email the owner twice first.');
});

it('says the personal workspace cannot be deleted from the delete page only', function (): void {
    $this->get('/help/workspace/rename-or-delete-your-workspace')
        ->assertOk()
        ->assertSeeText("You can't delete your original personal workspace from this page.");
});

it('offers a direct contact path from the hub', function (): void {
    $this->get('/help')
        ->assertOk()
        ->assertSee(route('contact'), false);
});

it('404s an unknown category and an unknown article', function (): void {
    $this->get('/help/no-such-category')->assertNotFound();
    $this->get('/help/getting-started/no-such-article')->assertNotFound();
});

it('lists the email category on the hub while email integration is on', function (): void {
    Feature::activate(EmailIntegration::class);
    app()->forgetInstance(DocsRepository::class);

    $this->get('/help')->assertOk()->assertSee('/help/email-and-calendar', false);
    $this->get('/help/email-and-calendar/connect-your-google-account')->assertOk();
    $this->get('/help/email-and-calendar/connect-your-microsoft-account')->assertOk();
});

it('hides the email category and its articles while email integration is off', function (): void {
    Feature::deactivate(EmailIntegration::class);
    app()->forgetInstance(DocsRepository::class);

    $this->get('/help')->assertOk()->assertDontSee('/help/email-and-calendar', false);
    $this->get('/help/email-and-calendar')->assertNotFound();
    $this->get('/help/email-and-calendar/connect-your-google-account')->assertNotFound();
    $this->get('/help/email-and-calendar/connect-your-microsoft-account')->assertNotFound();
    expect(array_column(app(BuildSearchIndex::class)('en')['records'], 'path'))->each->not->toStartWith('help/email-and-calendar');
    $this->get('/help/llms.txt')->assertOk()->assertDontSee('email-and-calendar', false);
});

it('serves an article as markdown to an agent', function (): void {
    $markdown = $this->get('/help/getting-started/create-your-first-company', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->toContain('Create your first company')
        ->and($markdown)->not->toContain('Start for free');
});

it('strips the related-articles nav from the markdown response but keeps the body', function (): void {
    $markdown = $this->get('/help/getting-started/create-your-first-company', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    expect($markdown)->toContain('A company record tracks a business')
        ->and($markdown)->not->toContain('Add your first person');
});

it('renders documentation pages in their own shell, not the marketing chrome', function (string $path): void {
    $html = $this->get($path)->assertOk()->getContent();

    // The marketing header component is the thing the docs surface must not
    // mount -- its id is the only stable marker of that specific chrome.
    expect($html)->not->toContain('id="main-header"')
        ->and($html)->toContain('Search the docs');
})->with('documentation shell pages');

it('marks the current tab and shows only that area in the sidebar', function (string $path): void {
    $area = str_starts_with($path, '/help') ? DocUrl::HELP : DocUrl::DOCS;
    $otherArea = $area === DocUrl::HELP ? DocUrl::DOCS : DocUrl::HELP;
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);
    $read = fn (string $selector, string $attribute): array => array_map(
        fn (Element $element): string => (string) $element->getAttribute($attribute),
        iterator_to_array($document->querySelectorAll($selector)),
    );
    $sidebarLinks = $read('aside nav[aria-label="Documentation navigation"] a', 'href');
    $sectionTitles = array_map(
        fn (Element $summary): string => trim((string) $summary->textContent),
        iterator_to_array($document->querySelectorAll('aside nav[aria-label="Documentation navigation"] details > summary')),
    );

    expect($read('nav[aria-label="Documentation sections"] a', 'data-docs-tab'))->toBe(['help', 'docs', 'api', 'help', 'docs', 'api'])
        ->and($read('nav[aria-label="Documentation sections"] a[aria-current]', 'data-docs-tab'))->toBe([$area, $area])
        ->and($read('nav[aria-label="Documentation sections"] a[aria-current]', 'aria-current'))->toBe(['true', 'true'])
        ->and($sectionTitles)->toBe(array_column(app(DocsNavigation::class)->forArea($area), 'title'))
        ->and($sidebarLinks)->not->toBeEmpty()
        ->and($sidebarLinks)->each->not->toStartWith(DocUrl::area($otherArea).'/');
})->with([
    '/help/getting-started',
    '/help/getting-started/create-your-first-company',
    '/developers/mcp',
    '/developers/mcp/laravel-agent-kit',
]);

it('renders each hub without the sidebar or the header search field, with the phone drawer, and links each target once in the page', function (string $locale, string $path): void {
    $prefix = $locale === 'en' ? '' : "/{$locale}";
    $document = HTMLDocument::createFromString($this->get($prefix.$path)->assertOk()->getContent(), LIBXML_NOERROR);
    $header = $document->querySelector('header');
    $targets = array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($document->querySelectorAll('main a[href]')),
    );

    expect($document->querySelector('aside'))->toBeNull()
        ->and($document->querySelector('dialog#docs-drawer nav[aria-label="'.Locales::within($locale, fn (): string => __('Documentation navigation')).'"] details'))->not->toBeNull()
        ->and($document->querySelector('button[aria-controls="docs-drawer"][aria-label="'.Locales::within($locale, fn (): string => __('Open navigation')).'"]'))->not->toBeNull()
        ->and($header->querySelector('[data-docs-search-field]'))->toBeNull()
        ->and($header->querySelector('nav[aria-label="'.Locales::within($locale, fn (): string => __('Documentation sections')).'"] a[aria-current="page"]'))->not->toBeNull()
        ->and($document->querySelectorAll('main [data-hub-section="search"]')->length)->toBe(1)
        ->and($targets)->not->toBeEmpty()
        ->and($targets)->toBe(array_values(array_unique($targets)));
})->with(['en', 'de', 'es', 'fr', 'it'])->with(['/help', '/developers']);

it('keeps the header search field on every page that is not a hub', function (string $path): void {
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);

    expect($document->querySelector('header [data-docs-search-field]'))->not->toBeNull();
})->with(['/help/getting-started', '/help/getting-started/create-your-first-company', '/developers/mcp', '/developers/api']);

it('collapses every sidebar section but the one that holds the current page', function (string $path, string $current, int $currentLinks): void {
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);
    $sections = iterator_to_array($document->querySelectorAll('aside nav[aria-label="Documentation navigation"] details'));
    $open = array_values(array_filter($sections, fn (Element $section): bool => $section->hasAttribute('open')));

    expect($sections)->toHaveSameSize(app(DocsNavigation::class)->forArea(str_starts_with($path, '/help') ? DocUrl::HELP : DocUrl::DOCS))
        ->and($open)->toHaveCount(1)
        ->and($open[0]->getAttribute('data-nav-section'))->toBe($current)
        ->and($open[0]->querySelectorAll('a[aria-current="page"]')->length)->toBe($currentLinks)
        ->and($document->querySelectorAll('aside nav a[aria-current="page"]')->length)->toBe($currentLinks);
})->with([
    'a help article in a lower section' => ['/help/workspace/manage-your-profile', 'help/workspace', 1],
    'a help category' => ['/help/getting-started', 'help/getting-started', 1],
    'a help category in a lower section' => ['/help/workspace', 'help/workspace', 1],
    'a developer overview' => ['/developers/rest-api', 'docs/rest-api', 1],
    'a developer page' => ['/developers/mcp/laravel-agent-kit', 'docs/mcp', 1],
]);

it('keeps the api reference out of the rest api sidebar section and in the header tab', function (): void {
    $apiReference = app(DocsNavigation::class)->apiReference()['url'];
    $document = HTMLDocument::createFromString($this->get('/developers/rest-api/authentication')->assertOk()->getContent(), LIBXML_NOERROR);

    expect(array_merge(...array_map(fn (array $section): array => array_column($section['links'], 'url'), app(DocsNavigation::class)->forArea(DocUrl::DOCS))))->not->toContain($apiReference)
        ->and($document->querySelector('aside nav a[href="'.$apiReference.'"]'))->toBeNull()
        ->and($document->querySelector('header [data-docs-tab="api"]')?->getAttribute('href'))->toBe($apiReference);
});

it('puts the tabs, search, theme control and the sign in links of a guest in one header row', function (): void {
    $document = HTMLDocument::createFromString($this->get('/help')->assertOk()->getContent(), LIBXML_NOERROR);
    $header = $document->querySelector('header');
    $footer = $document->querySelector('footer');

    expect($document->querySelectorAll('header > div')->length)->toBe(1)
        ->and($header->querySelectorAll('nav[aria-label="Documentation sections"] a')->length)->toBe(3)
        ->and($header->querySelector('button[aria-label="System theme"]'))->not->toBeNull()
        ->and($header->querySelector('a[data-analytics-intent="login"]')?->getAttribute('href'))->toBe(route('login'))
        ->and($header->querySelector('a[data-analytics-intent="signup"]')?->getAttribute('href'))->toBe(route('login'))
        ->and($header->querySelector('a[href*="github.com"]'))->toBeNull()
        ->and($header->querySelector('a[href="'.route('discord').'"]'))->toBeNull()
        ->and($footer->querySelector('a[href*="github.com"]'))->not->toBeNull()
        ->and($footer->querySelector('a[href="'.route('discord').'"]'))->not->toBeNull();
});

it('swaps the sign in links for one link to the workspace once signed in', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $destination = app(LoginDestination::class)->resolve($user, null);

    $document = HTMLDocument::createFromString($this->actingAs($user)->get('/help')->assertOk()->getContent(), LIBXML_NOERROR);
    $header = $document->querySelector('header');
    $workspaceLinks = array_values(array_filter(
        iterator_to_array($header->querySelectorAll('a')),
        fn (Element $link): bool => str_contains($link->textContent, __('Go to your workspace')),
    ));

    expect($workspaceLinks)->toHaveCount(1)
        ->and($workspaceLinks[0]->getAttribute('href'))->toBe($destination)
        ->and($header->querySelector('a[data-analytics-intent="login"]'))->toBeNull()
        ->and($header->querySelector('a[data-analytics-intent="signup"]'))->toBeNull();
});

it('renders a missing docs page inside the docs shell with search and the area categories', function (string $locale, string $area, string $path): void {
    $prefix = $locale === 'en' ? '' : "/{$locale}";
    $html = $this->get($prefix.$path, ['Accept' => 'text/html'])->assertNotFound()->getContent();
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $links = array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($document->querySelectorAll('main a')),
    );
    $categories = Locales::within($locale, fn (): array => array_column(app(DocsNavigation::class)->forArea($area), 'url'));

    expect($document->querySelector('#main-header'))->toBeNull()
        ->and($document->documentElement->getAttribute('lang'))->toBe($locale)
        ->and($document->querySelector("header [data-docs-tab=\"{$area}\"][aria-current]"))->not->toBeNull()
        ->and($document->querySelector('main [data-hub-section="search"]'))->not->toBeNull()
        ->and($document->querySelector('main h1')?->textContent)->toContain(Locales::within($locale, fn (): string => __('Page not found')))
        ->and($document->querySelector('meta[name="robots"]')?->getAttribute('content'))->toContain('noindex')
        ->and($links)->toContain(...$categories);
})->with(['en', 'de', 'es', 'fr', 'it'])->with([
    'a missing help article' => [DocUrl::HELP, '/help/import/no-such-article'],
    'a developer path no route matches' => [DocUrl::DOCS, '/developers/rest-api/no/such-page'],
]);

it('answers a missing docs page on the api domain with json, not the docs shell', function (): void {
    config()->set('app.api_domain', 'api.relaticle.test');

    $this->get('http://api.relaticle.test/help/import/no/such/page', ['Accept' => 'text/html'])
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertDontSee('data-hub-section', escape: false);
});

it('points a missing help article at the category its path names', function (): void {
    $html = $this->get('/help/import/no-such-article', ['Accept' => 'text/html'])->assertNotFound()->getContent();
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $import = app(DocsRepository::class)->findCategory('help/import');

    expect($document->querySelector('main [data-docs-suggestion]')?->getAttribute('href'))->toBe(DocUrl::category($import));
});

it('lists one sidebar section per developer category, in the order of the hub paths, each linking its overview once', function (): void {
    $sections = collect(app(DocsNavigation::class)->forArea(DocUrl::DOCS));
    $html = $this->get('/developers/mcp/laravel-agent-kit')->assertOk()->getContent();
    $sidebar = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('aside nav[aria-label="Documentation navigation"]');

    expect($sections->pluck('path')->all())->toBe(['docs/mcp', 'docs/rest-api', 'docs/self-hosting', 'docs/contributing'])
        ->and(array_column(app(DocsHub::class)->paths(), 'path'))->toBe($sections->pluck('path')->take(3)->all());

    foreach ($sections as $section) {
        expect($html)->toContain(e($section['title']))
            ->and($sidebar->querySelectorAll('a[href="'.$section['url'].'"]')->length)->toBe(1, "{$section['path']} links its overview more than once");
    }
});

it('keeps the previous and next links of a developer page inside its category', function (): void {
    $html = $this->get('/developers/mcp/laravel-agent-kit')->assertOk()->getContent();

    $pagination = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('nav[aria-label="Article pagination"]');
    $targets = array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($pagination?->querySelectorAll('a') ?? []),
    );

    expect($targets)->toBe([
        route('documentation.page', ['category' => 'mcp', 'slug' => 'any-mcp-client']),
        route('documentation.page', ['category' => 'mcp', 'slug' => 'reference']),
    ]);
});

it('serves the .md variant the article copy-page action fetches', function (): void {
    $this->get('/help/getting-started/create-your-first-company.md')
        ->assertOk()
        ->assertHeader('content-type', 'text/markdown; charset=UTF-8');
});

it('offers to open the markdown in chatgpt and claude from the page menu', function (string $path, string $locale): void {
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);
    $actions = array_map(
        fn (Element $action): string => (string) $action->getAttribute('data-page-action'),
        iterator_to_array($document->querySelectorAll('[data-page-action]')),
    );
    $markdownUrl = url("{$path}.md");
    $prompt = rawurlencode(__('cloud::docs.menu.prompt', ['url' => $markdownUrl], $locale));

    $menuActions = array_map(
        fn (Element $action): string => (string) $action->getAttribute('data-page-action'),
        iterator_to_array($document->querySelectorAll('[data-page-menu] [data-page-action]')),
    );

    expect($actions)->toBe(['copy', 'markdown', 'chatgpt', 'claude'])
        ->and($menuActions)->toBe(['markdown', 'chatgpt', 'claude'])
        ->and(trim((string) $document->querySelector('[data-page-action="copy"]')?->textContent))->toBe(__('Copy page', [], $locale));

    foreach (['chatgpt' => 'https://chatgpt.com/?q=', 'claude' => 'https://claude.ai/new?q='] as $action => $base) {
        $link = $document->querySelector("[data-page-action=\"{$action}\"]");

        expect($link?->getAttribute('href'))->toBe($base.$prompt)
            ->and($link?->getAttribute('href'))->toContain(rawurlencode($markdownUrl))
            ->and($link?->getAttribute('target'))->toBe('_blank')
            ->and($link?->getAttribute('rel'))->toBe('noopener');
    }
})->with([
    'help article' => ['/help/getting-started/create-your-first-company', 'en'],
    'developer page' => ['/developers/mcp/laravel-agent-kit', 'en'],
    'developer overview' => ['/developers/mcp', 'en'],
    'german help article' => ['/de/help/getting-started/create-your-first-company', 'de'],
]);

it('keeps the docs mcp server out of the page menu', function (): void {
    $html = $this->get('/developers/mcp/laravel-agent-kit')->assertOk()->getContent();
    $menu = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('nav[aria-label="Page actions"]');

    expect(config('documentation.mcp_url'))->toBe(url('/docs-mcp'))
        ->and($menu?->innerHTML)->not->toContain('docs-mcp')
        ->and($menu?->querySelector('[role="group"]'))->toBeNull();
});

it('titles an article under one row of breadcrumb and page menu, with no eyebrow', function (string $path, array $category): void {
    $categoryUrl = route(...$category);
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);
    $row = $document->querySelector('main h1')?->previousElementSibling;
    $categoryLinks = array_filter(
        iterator_to_array($document->querySelectorAll('main a')),
        fn (Element $link): bool => $link->getAttribute('href') === $categoryUrl,
    );

    expect($row?->querySelector('nav[aria-label="Breadcrumb"]'))->not->toBeNull()
        ->and($row?->querySelector('nav[aria-label="Page actions"]'))->not->toBeNull()
        ->and($categoryLinks)->toHaveCount(1);
})->with([
    'help article' => ['/help/getting-started/create-your-first-company', ['help.category', ['category' => 'getting-started']]],
    'developer page' => ['/developers/mcp/laravel-agent-kit', ['documentation.show', ['category' => 'mcp']]],
]);

it('ends every article with one band of feedback, then previous and next, then the edit and discord row', function (string $path, string $source, array $parts): void {
    $document = HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR);
    $band = $document->querySelectorAll('[data-docs-end]');
    $part = fn (Element $child): string => match (true) {
        $child->matches('form[data-doc-feedback]') => 'feedback',
        $child->matches('nav[aria-label="Article pagination"]') => 'pagination',
        $child->matches('[data-docs-end-links]') => 'links',
        default => $child->tagName,
    };
    $hrefs = array_map(
        fn (Element $link): string => (string) $link->getAttribute('href'),
        iterator_to_array($document->querySelectorAll('main a')),
    );

    expect($band)->toHaveCount(1)
        ->and(array_map($part, iterator_to_array($band->item(0)->children)))->toBe($parts)
        ->and(array_count_values($hrefs)[route('discord')] ?? 0)->toBe(1)
        ->and(array_count_values($hrefs)["https://github.com/Relaticle/relaticle/edit/main/packages/Documentation/resources/content/{$source}.md"] ?? 0)->toBe(1);
})->with([
    'help article' => ['/help/getting-started/create-your-first-company', 'help/getting-started/create-your-first-company', ['feedback', 'links']],
    'developer page' => ['/developers/mcp/laravel-agent-kit', 'docs/mcp/laravel-agent-kit', ['feedback', 'pagination', 'links']],
]);

it('caps keep reading at three articles', function (): void {
    $root = storage_path('framework/testing/keep-reading-'.Str::random(8));
    $this->beforeApplicationDestroyed(fn (): bool => File::deleteDirectory($root));
    File::ensureDirectoryExists("{$root}/help/open");
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nBody.\n");

    foreach (range(1, 4) as $number) {
        File::put("{$root}/help/open/other-{$number}.md", "---\ntitle: Other {$number}\ndescription: Another page.\norder: {$number}\n---\n\nOther body.\n");
    }

    File::put("{$root}/help/open/start.md", "---\ntitle: Start\ndescription: The page.\norder: 9\nrelated: [help/open/other-1, help/open/other-2, help/open/other-3, help/open/other-4]\n---\n\nStart body.\n");
    Config::set('documentation.content_path', $root);
    Config::set('documentation.cache.enabled', false);
    app()->forgetInstance(DocsRepository::class);

    $related = HTMLDocument::createFromString($this->get('/help/open/start')->assertOk()->getContent(), LIBXML_NOERROR)
        ->querySelectorAll('nav[aria-label="Related articles"] a');

    expect(array_map(fn (Element $link): string => trim((string) $link->querySelector('span')?->textContent), iterator_to_array($related)))
        ->toBe(['Other 1', 'Other 2', 'Other 3']);
});

it('keeps the shell chrome out of the markdown variant', function (): void {
    $markdown = $this->get('/help/getting-started/create-your-first-company', ['Accept' => 'text/markdown'])
        ->assertOk()
        ->getContent();

    // Search dialog, off-canvas nav and skip link are browser-only affordances:
    // an agent asking for markdown has no use for any of them.
    expect($markdown)->not->toContain('Searching help and developer docs')
        ->and($markdown)->not->toContain('Browse the docs')
        ->and($markdown)->not->toContain('Skip to content')
        ->and($markdown)->toContain('A company record tracks a business');
});

it('links to help and developers from the marketing header, mobile nav, and footer', function (): void {
    $html = $this->get('/')->assertOk()->getContent();

    // A future nav refactor that silently drops one of these anchors still
    // passes an "assertSee" style check -- count the occurrences instead.
    expect(substr_count($html, route('help.index')))->toBeGreaterThanOrEqual(3)
        ->and(substr_count($html, route('documentation.index')))->toBeGreaterThanOrEqual(3);
});

function writeGermanHelp(string $root): void
{
    File::ensureDirectoryExists("{$root}/help/guides");
    File::ensureDirectoryExists("{$root}/de/help/guides");
    File::put("{$root}/help/guides/_index.md", "---\ntitle: Guides\ndescription: English guides.\norder: 1\n---\n\nBody.\n");
    File::put("{$root}/help/guides/widgets.md", "---\ntitle: Widgets\ndescription: English widgets.\norder: 1\n---\n\nEnglish text.\n");
    File::put("{$root}/help/guides/gadgets.md", "---\ntitle: Gadgets\ndescription: English gadgets.\norder: 2\n---\n\nEnglish text.\n");
    File::put("{$root}/de/help/guides/_index.md", "---\ntitle: Anleitungen\ndescription: Deutsche Anleitungen.\norder: 1\n---\n\nInhalt.\n");
    File::put("{$root}/de/help/guides/widgets.md", "---\ntitle: Widgets deutsch\ndescription: Deutsche Widgets.\norder: 1\n---\n\nSiehe [Gadgets](/de/help/guides/gadgets).\n");

    Config::set('documentation.content_path', $root);
    Config::set('documentation.cache.enabled', false);
    Artisan::call('docs:stamp-translations');
    app()->forgetInstance(DocsRepository::class);
}

it('serves a German help page from content/de and 404s one with no German file', function (): void {
    $root = storage_path('framework/testing/help-routes-'.Str::random(8));
    writeGermanHelp($root);

    $this->get('/de/help/guides/widgets')->assertOk()->assertSee('Widgets deutsch', false);
    $this->get('/de/help/guides/gadgets')->assertNotFound();
    $this->get('/help/guides/gadgets')->assertOk()->assertSee('Gadgets', false);

    File::deleteDirectory($root);
});

it('lists only the German pages on the German help hub and category', function (): void {
    $root = storage_path('framework/testing/help-routes-'.Str::random(8));
    writeGermanHelp($root);

    $this->get('/de/help')->assertOk()->assertSee('Anleitungen', false)->assertDontSee('Gadgets', false);
    $this->get('/de/help/guides')->assertOk()->assertSee('Widgets deutsch', false)->assertDontSee('Gadgets', false);

    File::deleteDirectory($root);
});

it('builds the German search index with prefixed urls', function (): void {
    $root = storage_path('framework/testing/help-routes-'.Str::random(8));
    writeGermanHelp($root);

    $records = app(BuildSearchIndex::class)('de')['records'];
    $english = app(BuildSearchIndex::class)('en')['records'];

    File::deleteDirectory($root);

    expect(array_column($records, 'title'))->each->toBe('Widgets deutsch')
        ->and(array_column($records, 'url'))->each->toContain('/de/help/guides/widgets')
        ->and(array_column($english, 'title'))->toContain('Gadgets');
});

it('keeps the language prefix written in a German article body', function (): void {
    $root = storage_path('framework/testing/help-routes-'.Str::random(8));
    writeGermanHelp($root);

    $html = $this->get('/de/help/guides/widgets')->assertOk()->getContent();

    File::deleteDirectory($root);

    expect($html)->toContain('href="/de/help/guides/gadgets"')
        ->and($html)->not->toContain('/de/de/');
});

it('keeps llms.txt in English', function (): void {
    $root = storage_path('framework/testing/help-routes-'.Str::random(8));
    writeGermanHelp($root);

    $body = $this->get('/help/llms.txt')->assertOk()->getContent();

    File::deleteDirectory($root);

    expect($body)->toContain('[Widgets]')
        ->and($body)->not->toContain('Widgets deutsch');
});

it('lists only English posts in llms.txt', function (): void {
    Post::factory()->published()->create(['locale' => 'en', 'slug' => 'only-english']);
    Post::factory()->published()->create(['locale' => 'de', 'slug' => 'nur-deutsch']);

    $this->get('/llms.txt')
        ->assertOk()
        ->assertSee('/blog/only-english')
        ->assertDontSee('/blog/nur-deutsch');
});

it('writes the updated date of a help page in its language', function (): void {
    $updated = app(DocsRepository::class)->find('help/import/prepare-your-csv', 'es')->updated;

    $this->get('/es/help/import/prepare-your-csv')
        ->assertOk()
        ->assertSee($updated->locale('es')->isoFormat('LL'))
        ->assertDontSee($updated->locale('es')->isoFormat('MMMM D, YYYY'));
});
