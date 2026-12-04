@use(Relaticle\Cloud\Docs\Support\DocsNavigation)
@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@use(Relaticle\Documentation\Support\DocUrl)
@props([
    'area',
    'title',
    'description',
    'ogTitle' => null,
    'ogDescription' => null,
    'ogType' => 'website',
    'nav' => [],
    'currentPath' => null,
    'markdownUrl' => null,
    'robots' => null,
    'alternates' => null,
    'sidebar' => true,
    'landmark' => true,
])

@php
    $tabs = [
        DocUrl::HELP => ['label' => __('cloud::docs.tabs.help'), 'url' => DocUrl::area(DocUrl::HELP)],
        DocUrl::DOCS => ['label' => __('cloud::docs.tabs.developers'), 'url' => DocUrl::area(DocUrl::DOCS)],
        'api' => ['label' => __('cloud::docs.tabs.api'), 'url' => app(DocsNavigation::class)->apiReference()['url']],
    ];
    $tabCurrent = trim((string) parse_url($tabs[$area]['url'] ?? '', PHP_URL_PATH), '/') === trim(request()->path(), '/') ? 'page' : 'true';
    $assistantName = config()->string('chat.assistant_name');
    $answerConfig = auth()->user()?->hasVerifiedEmail() ? [
        'store' => route('docs.answer', absolute: false),
        'text' => [
            'needs_review' => __('cloud::docs.answer.needs_review', ['name' => $assistantName]),
            'failed' => __('cloud::docs.answer.failed', ['name' => $assistantName]),
            'timeout' => __('cloud::docs.answer.timeout', ['name' => $assistantName]),
            'error' => __('cloud::docs.answer.error'),
            'reload' => __('cloud::docs.answer.reload'),
        ],
    ] : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <x-cloud::layout.head
        :title="$title"
        :description="$description"
        :og-title="$ogTitle ?? $title"
        :og-description="$ogDescription ?? $description"
        :og-type="$ogType"
        :robots="$robots"
        :alternates="$alternates"
        :markdown-url="$markdownUrl"
        :llms-txt-url="\Relaticle\Documentation\Support\DocUrl::root().'/llms.txt'" />

    {{-- documentation.js before app.js on purpose: app.js calls Alpine.start()
         as it executes, and the shell's x-data reaches for window.RelaticleDocs
         the moment Alpine initialises. --}}
    @vite([
        'packages/Cloud/resources/css/cloud.css',
        'packages/Cloud/resources/css/documentation.css',
        'packages/Cloud/resources/js/documentation.js',
        'resources/js/app.js',
    ])
    {{ $head ?? '' }}

    @include('filament.app.analytics', ['panel' => false])
</head>
<body class="min-h-screen bg-white font-sans text-gray-700 antialiased dark:bg-gray-950 dark:text-gray-300">

<div
    x-data="{
        @if($answerConfig !== null)
            ...window.RelaticleDocs.answerPanel(@js($answerConfig)),
        @endif
        sidebarOpen: false,
        searchOpen: false,
        query: '',
        area: '',
        areas: {},
        searchStatus: 'loading',
        searching: false,
        results: [],
        searchCalls: 0,
        active: 0,
        warmPromise: null,
        warm() {
            if (this.warmPromise !== null) {
                return this.warmPromise;
            }

            this.searchStatus = 'loading';

            return this.warmPromise = (window.RelaticleDocs?.loadSearch() ?? Promise.reject())
                .then((areas) => {
                    this.areas = areas;
                    this.searchStatus = 'ready';
                    this.runSearch();
                })
                .catch(() => {
                    this.searchStatus = 'missing';
                    this.warmPromise = null;
                });
        },
        async runSearch() {
            const call = ++this.searchCalls;
            this.searching = true;
            let results = null;

            try {
                results = await (window.RelaticleDocs?.search(this.query, this.area) ?? []);
            } catch {}

            if (call === this.searchCalls) {
                this.results = results ?? [];
                this.active = Math.min(this.active, Math.max(this.results.length - 1, 0));
                this.searching = false;

                {{-- A miss under an area filter may be answered in the other area, so only an unfiltered search counts. --}}
                if (results?.length === 0 && this.searchStatus === 'ready' && this.area === '') {
                    window.RelaticleDocs.noteMiss(this.query, @js(route('docs.search-gaps', absolute: false)));
                }
            }
        },
        openSearch(query = '') {
            this.searchOpen = true;
            this.query = query;
            this.active = 0;
            this.warm();
            this.$refs.searchDialog.showModal();
            this.$nextTick(() => {
                this.$refs.searchInput?.focus();
                this.$refs.searchInput?.setSelectionRange(query.length, query.length);
            });
        },
        closeSearch() {
            this.searchOpen = false;
            this.$refs.searchDialog.close();
        },
        move(delta) {
            if (this.results.length === 0) return;
            this.active = (this.active + delta + this.results.length) % this.results.length;
            document.getElementById('docs-search-result-' + this.active)?.scrollIntoView({ block: 'nearest' });
        },
    }"
    x-init="
        $watch('query', () => runSearch());
        $watch('area', () => { active = 0; runSearch(); });
        $watch('sidebarOpen', (open) => open ? $nextTick(() => $refs.drawerClose.focus()) : $refs.drawerOpen.focus());
    "
    x-effect="document.body.style.overflow = (sidebarOpen || searchOpen) ? 'hidden' : ''"
    x-on:keydown.cmd.k.window.prevent="openSearch()"
    x-on:keydown.ctrl.k.window.prevent="openSearch()"
    x-on:keydown.escape.window="sidebarOpen = false"
>
    <nav aria-label="{{ __('Skip links') }}">
        <a href="#docs-content"
           class="sr-only focus:not-sr-only focus:absolute focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-gray-900 focus:shadow-lg focus:ring-2 focus:ring-primary dark:focus:bg-gray-900 dark:focus:text-white">
            {{ __('Skip to content') }}
        </a>
    </nav>

    <header class="sticky top-0 z-40 border-b border-gray-200/70 bg-white/85 backdrop-blur-md dark:border-white/[0.06] dark:bg-gray-950/85">
        <div class="mx-auto flex h-14 w-full max-w-[90rem] items-center gap-3 px-4 sm:px-6">
            <button type="button"
                    x-ref="drawerOpen"
                    x-on:click="sidebarOpen = true"
                    class="-ml-1.5 rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900 lg:hidden dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                    aria-label="{{ __('Open navigation') }}">
                <x-lucide-menu class="h-5 w-5" />
            </button>

            <a href="{{ LocalizedUrl::route('home') }}" class="flex shrink-0 items-center gap-2.5" aria-label="{{ __('Relaticle home') }}">
                <x-brand.logomark size="sm" />
                <span class="hidden items-center gap-2.5 sm:flex">
                    <span class="font-display text-[15px] font-bold tracking-tight text-gray-900 dark:text-white">Relaticle</span>
                    <span aria-hidden="true" class="h-3.5 w-px bg-gray-200 dark:bg-white/15"></span>
                </span>
            </a>
            <a href="{{ LocalizedUrl::route('help.index') }}"
               class="font-display text-[15px] font-semibold tracking-tight text-gray-500 transition-colors hover:text-gray-900 dark:text-gray-400 dark:hover:text-white">
                {{ __('Docs') }}
            </a>

            <div class="ml-auto flex items-center gap-2">
                <x-cloud::layout.community-links class="hidden sm:flex"/>

                <button type="button"
                        x-on:click="openSearch()"
                        x-on:mouseenter="warm()"
                        x-on:focus="warm()"
                        class="hidden w-60 cursor-pointer items-center gap-2.5 rounded-lg border border-[var(--surface-input-border)] bg-[var(--surface-input-bg)] px-3 py-1.5 text-left text-[13px] text-gray-500 transition-colors hover:border-gray-300 hover:text-gray-700 md:flex dark:text-gray-400 dark:hover:border-white/15 dark:hover:text-gray-200">
                    <x-lucide-search class="h-4 w-4 shrink-0" />
                    <span class="min-w-0 flex-1 truncate">{{ __('Search the docs') }}</span>
                    <kbd class="rounded border border-gray-200 bg-white px-1.5 font-sans text-pico font-medium text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">⌘K</kbd>
                </button>
                <button type="button"
                        x-on:click="openSearch()"
                        class="rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900 md:hidden dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                        aria-label="{{ __('Search the docs') }}">
                    <x-lucide-search class="h-5 w-5" />
                </button>

                <span aria-hidden="true" class="mx-1 hidden h-5 w-px bg-gray-200 sm:block dark:bg-white/10"></span>

                <a href="{{ route('login') }}" referrerpolicy="no-referrer-when-downgrade" data-analytics-intent="login" data-analytics-placement="docs"
                   class="hidden rounded-lg px-2 py-1.5 text-[13px] font-medium text-gray-600 transition-colors hover:text-gray-900 sm:block dark:text-gray-400 dark:hover:text-white">
                    {{ __('Sign in') }}
                </a>
                <x-cloud::marketing.button size="sm" href="{{ route('login') }}" class="whitespace-nowrap" data-analytics-intent="signup" data-analytics-placement="docs">
                    {{ __('Start for free') }}
                </x-cloud::marketing.button>
            </div>
        </div>

        <div class="hidden border-t border-gray-200/70 lg:block dark:border-white/[0.06]">
            <nav aria-label="{{ __('Documentation sections') }}" class="mx-auto flex h-11 w-full max-w-[90rem] items-stretch gap-6 px-6">
                @foreach($tabs as $tabArea => $tab)
                    <a href="{{ $tab['url'] }}"
                       data-docs-tab="{{ $tabArea }}"
                       @class([
                           '-mb-px flex items-center border-b-2 text-[13px] font-medium transition-colors',
                           'border-primary-500 text-gray-900 dark:border-primary-400 dark:text-white' => $tabArea === $area,
                           'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-900 dark:text-gray-400 dark:hover:border-white/25 dark:hover:text-white' => $tabArea !== $area,
                       ])
                       @if($tabArea === $area) aria-current="{{ $tabCurrent }}" @endif>
                        {{ $tab['label'] }}
                    </a>
                @endforeach
            </nav>
        </div>
    </header>

    {{-- Content precedes the navigation in the source so agents and screen readers
         reach it first; the grid draws the sidebar back on the left. --}}
    <div @class(['mx-auto w-full max-w-[90rem] lg:grid lg:grid-rows-[auto_1fr]', 'lg:grid-cols-[16rem_minmax(0,1fr)]' => $sidebar])>
        {{-- A page whose content brings its own <main> takes the wrapper as a div, so the skip link still lands. --}}
        <{{ $landmark ? 'main' : 'div' }} id="docs-content" tabindex="-1" @class(['px-5 py-9 sm:px-8 lg:row-start-1 lg:px-12 lg:py-12', 'lg:col-start-2' => $sidebar])>
            {{ $slot }}
        </{{ $landmark ? 'main' : 'div' }}>

        @if($sidebar)
            <aside class="sticky top-[calc(var(--spacing)*25+2px)] hidden h-[calc(100vh-var(--spacing)*25-2px)] border-r border-gray-200/70 lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:block dark:border-white/[0.06]">
                <nav aria-label="{{ __('Documentation navigation') }}" class="docs-scroll h-full overflow-y-auto px-6 py-9">
                    <x-cloud::docs.sidebar-nav :nav="$nav" :current-path="$currentPath" />
                </nav>
            </aside>
        @endif

        <footer @class(['border-t border-gray-200/70 px-5 py-8 sm:px-8 lg:row-start-2 lg:px-12 dark:border-white/[0.06]', 'lg:col-start-2' => $sidebar])>
            <div class="flex flex-col gap-4 text-[13px] text-gray-500 sm:flex-row sm:items-center sm:justify-between dark:text-gray-400">
                <p>&copy; {{ date('Y') }} Relaticle</p>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                    <a href="{{ LocalizedUrl::route('home') }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ __('Product') }}</a>
                    <a href="{{ LocalizedUrl::route('pricing') }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ __('Pricing') }}</a>
                    <a href="{{ route('discord') }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 transition-colors hover:text-gray-900 dark:hover:text-white">
                        <x-ri-discord-fill class="h-4 w-4" />
                        {{ __('Discord') }}
                    </a>
                    <a href="https://github.com/Relaticle/relaticle" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 transition-colors hover:text-gray-900 dark:hover:text-white">
                        <x-ri-github-fill class="h-4 w-4" />
                        {{ __('GitHub') }}
                    </a>
                    <x-cloud::language-switcher />
                    <x-theme-switcher />
                </div>
            </div>
        </footer>
    </div>

    {{-- Mobile navigation drawer --}}
    <div x-cloak x-show="sidebarOpen" class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('Browse the docs') }}">
        <div x-show="sidebarOpen" x-transition.opacity.duration.200ms class="fixed inset-0 bg-gray-950/40 dark:bg-black/60" x-on:click="sidebarOpen = false"></div>
        <div x-show="sidebarOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="-translate-x-full"
             x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="translate-x-0"
             x-transition:leave-end="-translate-x-full"
             class="docs-scroll fixed inset-y-0 left-0 w-[17.5rem] overflow-y-auto border-r border-gray-200 bg-white px-6 py-5 dark:border-white/[0.06] dark:bg-gray-950">
            <div class="mb-5 flex items-center justify-between">
                <span class="font-display text-sm font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('Browse the docs') }}</span>
                <button type="button"
                        x-ref="drawerClose"
                        x-on:click="sidebarOpen = false"
                        class="-mr-1.5 rounded-lg p-1.5 text-gray-500 transition-colors hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                        aria-label="{{ __('Close navigation') }}">
                    <x-lucide-x class="h-5 w-5" />
                </button>
            </div>
            <nav aria-label="{{ __('Documentation sections') }}" class="mb-7 flex gap-1 rounded-lg bg-gray-100 p-1 dark:bg-white/5">
                @foreach($tabs as $tabArea => $tab)
                    <a href="{{ $tab['url'] }}"
                       data-docs-tab="{{ $tabArea }}"
                       @class([
                           'flex-1 rounded-md px-2 py-1.5 text-center text-[13px] font-medium transition-colors',
                           'bg-white text-gray-900 shadow-sm dark:bg-white/10 dark:text-white' => $tabArea === $area,
                           'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' => $tabArea !== $area,
                       ])
                       @if($tabArea === $area) aria-current="{{ $tabCurrent }}" @endif>
                        {{ $tab['label'] }}
                    </a>
                @endforeach
            </nav>
            @if($sidebar)
                <nav aria-label="{{ __('Documentation navigation') }}">
                    <x-cloud::docs.sidebar-nav :nav="$nav" :current-path="$currentPath" />
                </nav>
            @endif
        </div>
    </div>

    <x-cloud::docs.search-dialog :areas="array_map(fn (array $tab): string => $tab['label'], $tabs)" />
</div>

</body>
</html>
