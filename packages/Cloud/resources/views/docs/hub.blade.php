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
        <section data-hub-section="agent-prompt"
                 aria-labelledby="hub-agent-prompt"
                 x-data="{ copied: false, timer: null }"
                 class="overflow-hidden rounded-xl border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)]">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-b border-[var(--surface-card-border)] px-5 py-4">
                <div class="min-w-0">
                    <h2 id="hub-agent-prompt" class="font-display text-[15px] font-semibold tracking-tight text-gray-950 dark:text-white">
                        {{ __('cloud::docs.hub.agent_prompt') }}
                    </h2>
                    <p class="mt-0.5 text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.agent_prompt_intro') }}</p>
                </div>
                <button type="button"
                        data-copy-prompt
                        x-on:click="navigator.clipboard.writeText($refs.prompt.textContent.trim()).then(() => { copied = true; clearTimeout(timer); timer = setTimeout(() => copied = false, 2000); }, () => {})"
                        class="inline-flex h-8 shrink-0 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-[13px] font-medium text-gray-700 transition-colors hover:border-gray-300 hover:text-gray-900 dark:border-white/10 dark:bg-white/5 dark:text-gray-300 dark:hover:border-white/20 dark:hover:text-white">
                    <x-lucide-copy x-show="! copied" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                    <x-lucide-check x-cloak x-show="copied" class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                    <span x-text="copied ? @js(__('Copied')) : @js(__('cloud::docs.hub.copy_prompt'))">{{ __('cloud::docs.hub.copy_prompt') }}</span>
                </button>
            </div>
            <p x-ref="prompt" data-agent-prompt class="px-5 py-4 font-mono text-[13px] leading-relaxed break-words text-gray-700 dark:text-gray-300">{{ __('cloud::docs.hub.agent_prompt_text', ['url' => DocUrl::llmsTxt(DocUrl::DOCS)]) }}</p>
        </section>

        <section data-hub-section="paths" aria-labelledby="hub-paths">
            <h2 id="hub-paths" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
                {{ __('cloud::docs.hub.paths') }}
            </h2>

            <ul class="mt-5 grid gap-3 md:grid-cols-3">
                @foreach($paths as $section)
                    <li>
                        <a href="{{ $section['url'] }}"
                           data-hub-category
                           class="group flex h-full flex-col rounded-xl border border-[var(--surface-card-border)] p-5 transition-colors hover:border-gray-300 hover:bg-[var(--surface-row-hover-bg)] dark:hover:border-white/15">
                            <span class="inline-flex size-9 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400">
                                <x-cloud::docs.doc-icon :topic="$section['path']" class="size-[18px]" />
                            </span>
                            <span class="font-display mt-4 block text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                                {{ $section['title'] }}
                            </span>
                            <span class="mt-1 block flex-1 text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $section['description'] }}</span>
                            <span class="mt-4 inline-flex items-center gap-1 text-xs font-medium text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                                {{ __('Read guide') }}
                                <x-lucide-arrow-right class="size-3 transition-transform group-hover:translate-x-0.5" />
                            </span>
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

        <x-cloud::docs.hub-agents :guide="$assistantGuide" />

        <section data-hub-section="api-reference" aria-labelledby="hub-api-reference">
            <a href="{{ $apiReference['url'] }}"
               class="group flex items-center gap-4 rounded-xl border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)] p-5 transition-colors hover:border-gray-300 dark:hover:border-white/15">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg border border-[var(--surface-card-border)] bg-white text-gray-900 dark:bg-white/[0.04] dark:text-white">
                    <x-cloud::docs.doc-icon topic="api-reference" class="size-[18px]" />
                </span>
                <span class="min-w-0 flex-1">
                    <span id="hub-api-reference" class="font-display block text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                        {{ $apiReference['title'] }}
                    </span>
                    <span class="mt-0.5 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $apiReference['description'] }}</span>
                </span>
                <x-lucide-arrow-right class="size-4 shrink-0 text-gray-300 transition-all group-hover:translate-x-0.5 group-hover:text-primary-500 dark:text-gray-600" />
            </a>
        </section>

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
