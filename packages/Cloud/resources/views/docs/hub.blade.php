@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@use(Relaticle\Documentation\Support\DocUrl)
@php
    $baseTitle = __('Developer Documentation');
    $pageDescription = __('Self-host Relaticle with Docker, build integrations on the REST API, and connect AI agents over MCP. Guides for developers building on Relaticle CRM.');
    $pathKeys = array_column($paths, 'path');
    $more = array_values(array_filter($nav, fn (array $section): bool => ! in_array($section['path'], $pathKeys, true)));
@endphp

<x-cloud::docs.shell
    :area="DocUrl::DOCS"
    :title="$baseTitle . ' - ' . config('app.name')"
    :description="$pageDescription"
    :nav="$nav"
    :sidebar="false"
    :header-search="false"
    :markdown-url="DocUrl::area(DocUrl::DOCS).'.md'">
    <div class="mx-auto max-w-5xl">
        <x-cloud::docs.agent-index :area="DocUrl::DOCS" />
        <p class="text-micro font-semibold tracking-[0.08em] text-primary-600 uppercase dark:text-primary-400">
            {{ __('Build on Relaticle') }}
        </p>
        <h1 class="font-display mt-3 text-4xl font-bold tracking-[-0.02em] text-gray-950 sm:text-[2.75rem] dark:text-white">
            {{ $baseTitle }}
        </h1>
        <p class="mt-4 max-w-2xl text-lg leading-relaxed text-gray-500 dark:text-gray-400">
            {{ $pageDescription }}
        </p>

        <x-cloud::docs.hub-search :questions="$questions" :label="__('Search the docs')" />
    </div>

    <div class="mx-auto mt-16 max-w-5xl space-y-16">
        <section data-hub-section="paths" aria-labelledby="hub-paths">
            <h2 id="hub-paths" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
                {{ __('cloud::docs.hub.paths') }}
            </h2>

            <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                @foreach([...array_map(fn (array $section): array => [...$section, 'topic' => $section['path']], $paths), [...$apiReference, 'topic' => 'api-reference']] as $card)
                    <li>
                        <a href="{{ $card['url'] }}"
                           data-hub-category
                           class="group flex h-full items-start gap-4 rounded-xl border border-[var(--surface-card-border)] p-5 transition-colors hover:border-gray-300 hover:bg-[var(--surface-row-hover-bg)] dark:hover:border-white/15">
                            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400">
                                <x-cloud::docs.doc-icon :topic="$card['topic']" class="size-[18px]" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="font-display block text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                                    {{ $card['title'] }}
                                </span>
                                <span class="mt-1 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $card['description'] }}</span>
                            </span>
                            <x-lucide-arrow-right class="mt-1 size-4 shrink-0 text-gray-300 transition-all group-hover:translate-x-0.5 group-hover:text-primary-500 dark:text-gray-600" />
                        </a>
                    </li>
                @endforeach
            </ul>

            @if($more !== [])
                <p data-hub-more class="mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-gray-500 dark:text-gray-400">
                    <span>{{ __('cloud::docs.hub.more') }}</span>
                    @foreach($more as $section)
                        <a href="{{ $section['url'] }}" class="group inline-flex min-h-6 items-center gap-1 font-medium text-gray-900 transition-colors hover:text-primary-600 dark:text-white dark:hover:text-primary-400">
                            {{ $section['title'] }}
                            <x-lucide-arrow-right class="size-3.5 transition-transform group-hover:translate-x-0.5" />
                        </a>
                    @endforeach
                </p>
            @endif
        </section>

        <x-cloud::docs.hub-agents />

        <section class="rounded-xl border border-gray-200/80 bg-[var(--surface-card-bg)] p-6 sm:flex sm:items-center sm:justify-between sm:gap-6 dark:border-white/[0.06]">
            <div>
                <h2 class="font-display text-base font-semibold tracking-tight text-gray-950 dark:text-white">{{ __('Using Relaticle, not building on it?') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('The help center covers the day-to-day: records, pipelines, imports, and team access.') }}
                </p>
            </div>
            <div class="mt-4 shrink-0 sm:mt-0">
                <x-cloud::marketing.button variant="secondary" size="sm" href="{{ DocUrl::area(DocUrl::HELP) }}" icon-trailing="lucide-arrow-right">
                    {{ __('Visit the help center') }}
                </x-cloud::marketing.button>
            </div>
        </section>
    </div>

    @php
        $jsonLd = (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->breadcrumbs([
            ['name' => $baseTitle, 'url' => LocalizedUrl::route('documentation.index')],
        ]);
    @endphp

    {!! $jsonLd->toScript() !!}
</x-cloud::docs.shell>
