@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@use(Relaticle\Documentation\Support\DocUrl)
@php
    $baseTitle = __('Help center');
    $pageTitle = __('Help center: Records, imports and setup');
    $pageDescription = __('Guides for setting up your workspace, importing records, and using Relaticle day to day.');
@endphp

<x-cloud::docs.shell
    :area="DocUrl::HELP"
    :title="$pageTitle . ' - ' . config('app.name')"
    :description="$pageDescription"
    :nav="$nav"
    :sidebar="false"
    :header-search="false"
    :markdown-url="DocUrl::area(DocUrl::HELP).'.md'">
    <div class="mx-auto max-w-5xl">
        <x-cloud::docs.agent-index :area="DocUrl::HELP" />
        <p class="text-micro font-semibold tracking-[0.08em] text-primary-600 uppercase dark:text-primary-400">
            {{ $baseTitle }}
        </p>
        <h1 class="font-display mt-3 text-4xl font-bold tracking-[-0.02em] text-gray-950 sm:text-[2.75rem] dark:text-white">
            {{ __('How can we help?') }}
        </h1>
        <p class="mt-4 max-w-2xl text-lg leading-relaxed text-gray-500 dark:text-gray-400">
            {{ $pageDescription }}
        </p>

        <x-cloud::docs.hub-search :questions="$questions" :label="__('Search help articles and guides')" />
    </div>

    <div class="mx-auto mt-16 max-w-5xl space-y-16">
        @if($startHere !== [])
            <section data-hub-section="start-here" aria-labelledby="hub-start-here">
                <h2 id="hub-start-here" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
                    {{ __('cloud::docs.hub.start_here') }}
                </h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.start_here_intro') }}</p>

                <ol class="mt-5 divide-y divide-[var(--surface-card-border)] overflow-hidden rounded-xl border border-[var(--surface-card-border)]">
                    @foreach($startHere as $step)
                        <li>
                            <a href="{{ DocUrl::page($step) }}" class="group flex items-start gap-4 px-5 py-4 transition-colors hover:bg-[var(--surface-row-hover-bg)]">
                                <span aria-hidden="true" class="mt-px flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600 tabular-nums dark:bg-primary-500/10 dark:text-primary-400">
                                    {{ $loop->iteration }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="font-display block text-sm font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                                        {{ $step->title }}
                                    </span>
                                    <span class="mt-0.5 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $step->description }}</span>
                                </span>
                                <x-lucide-arrow-right class="mt-1 size-4 shrink-0 text-gray-300 transition-all group-hover:translate-x-0.5 group-hover:text-primary-500 dark:text-gray-600" />
                            </a>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <section data-hub-section="categories" aria-labelledby="hub-categories">
            <h2 id="hub-categories" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
                {{ __('cloud::docs.hub.browse') }}
            </h2>

            <ul class="mt-4 grid border-t border-[var(--surface-card-border)] sm:grid-cols-2 sm:gap-x-10">
                @foreach($topics as $section)
                    <li class="border-b border-[var(--surface-card-border)]">
                        <a href="{{ $section['url'] }}"
                           data-hub-category
                           class="group flex h-full items-start gap-4 py-5">
                            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400">
                                <x-cloud::docs.doc-icon :topic="$section['path']" class="size-[18px]" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="font-display text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">{{ $section['title'] }}</span>
                                    <span class="shrink-0 text-xs text-gray-500 tabular-nums dark:text-gray-400">{{ trans_choice('{1}:count article|[2,*]:count articles', count($section['links']), ['count' => count($section['links'])]) }}</span>
                                </span>
                                <span class="mt-1 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $section['description'] }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>

            <p class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-gray-500 dark:text-gray-400">
                <span>{{ __('cloud::docs.hub.building') }}</span>
                @foreach([[DocUrl::area(DocUrl::DOCS), __('cloud::docs.tabs.developers')], [$apiReference['url'], $apiReference['title']]] as [$url, $label])
                    <a href="{{ $url }}" class="group inline-flex items-center gap-1 font-medium text-gray-900 transition-colors hover:text-primary-600 dark:text-white dark:hover:text-primary-400">
                        {{ $label }}
                        <x-lucide-arrow-right class="size-3.5 transition-transform group-hover:translate-x-0.5" />
                    </a>
                @endforeach
            </p>
        </section>

        <section class="rounded-xl border border-gray-200/80 bg-[var(--surface-card-bg)] p-6 lg:flex lg:items-center lg:justify-between lg:gap-6 dark:border-white/[0.06]">
            <div>
                <h2 class="font-display text-base font-semibold tracking-tight text-gray-950 dark:text-white">{{ __('Still stuck?') }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {{ __('Message the team directly, ask other Relaticle users in Discord, or open an issue on GitHub.') }}
                </p>
            </div>
            <div class="mt-4 flex shrink-0 flex-wrap gap-2 lg:mt-0">
                <x-cloud::marketing.button variant="secondary" size="sm" href="{{ LocalizedUrl::route('contact') }}" icon="lucide-mail">
                    {{ __('Contact us') }}
                </x-cloud::marketing.button>
                <x-cloud::marketing.button variant="secondary" size="sm" href="{{ route('discord') }}" icon="ri-discord-fill" :external="true">
                    {{ __('Join Discord') }}
                </x-cloud::marketing.button>
                <x-cloud::marketing.button variant="secondary" size="sm" href="https://github.com/Relaticle/relaticle/issues" icon="ri-github-fill" :external="true">
                    {{ __('Open an issue') }}
                </x-cloud::marketing.button>
            </div>
        </section>
    </div>

    @php
        $jsonLd = (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->breadcrumbs([
            ['name' => $baseTitle, 'url' => LocalizedUrl::route('help.index')],
        ]);
    @endphp

    {!! $jsonLd->toScript() !!}
</x-cloud::docs.shell>
