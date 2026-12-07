@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@php
    $facts = \Relaticle\Cloud\Marketing\Support\CompetitorFacts::all()['relaticle'];
    $countedAt = \Illuminate\Support\Facades\Date::parse('2026-12-04');

    $releases = [
        '2025-04' => 3, '2025-05' => 4, '2025-06' => 2, '2025-07' => 2, '2025-08' => 1, '2025-09' => 2,
        '2025-10' => 2, '2025-11' => 1, '2025-12' => 2, '2026-01' => 3, '2026-02' => 7, '2026-03' => 4,
        '2026-04' => 7, '2026-05' => 8, '2026-06' => 13, '2026-07' => 8, '2026-08' => 15, '2026-09' => 6,
        '2026-10' => 12, '2026-11' => 13,
    ];
    $majors = ['2025-04' => 'v1', '2025-09' => 'v2', '2026-02' => 'v3'];
    $peak = max($releases);
    $latest = [['v3.14.1', '2026-11-29'], ['v3.14.0', '2026-11-26'], ['v3.13.0', '2026-11-23'], ['v3.12.0', '2026-11-21'], ['v3.11.1', '2026-11-20'], ['v3.11.0', '2026-11-19']];
    $founderPhoto = file_exists(public_path('images/about/founder.jpg')) ? asset('images/about/founder.jpg') : null;
    $numbers = [
        [__('Releases'), array_sum($releases), $facts['source_urls']['repository'].'/releases'],
        [__('Major versions'), count($majors), null],
        [__('Contributors'), 11, $facts['source_urls']['repository'].'/graphs/contributors'],
        [__('First commit'), __('Aug 2024'), null],
    ];

    $milestones = [
        ['2024-08-28', null, __('The first commit'), __('Relaticle starts as a Laravel and Filament project on a laptop.')],
        ['2024-09-25', null, __('The code goes up on GitHub'), __('The repository opens under the relaticle organization.')],
        ['2025-04-26', 'v1.0.0', __('Version 1'), __('Companies, people, opportunities, tasks and notes, with custom attributes on each.')],
        ['2025-09-26', 'v2.0.0', __('Version 2'), __('A second major release of the CRM core.')],
        ['2026-02-16', 'v3.0.0', __('Version 3'), __('A new import wizard and a rebuilt way to match companies.')],
        ['2026-03-31', 'v3.1.0', __('REST API and MCP server'), __('Claude, ChatGPT and other agents can work in a workspace through the MCP server.')],
        ['2026-06-08', 'v3.3.0', __(':name ships', ['name' => config('chat.assistant_name')]), __(':name, the built-in AI assistant, reads your records and proposes changes you approve.', ['name' => config('chat.assistant_name')])],
        ['2026-08-06', null, __('Relaticle, Inc.'), __('The company is incorporated in Delaware, United States.')],
        ['2026-11-08', 'v3.9.0', __(':name on your own models', ['name' => config('chat.assistant_name')]), __('Self-hosted installs can point the assistant at Ollama or any OpenAI-compatible server.')],
    ];

    $principles = [
        ['lucide-server', __('Your data can live on your server.'), __('The core is open source under :license. Run it yourself, or let us run it on Relaticle Cloud.', ['license' => $facts['license']])],
        ['lucide-users', __('No price per seat.'), __('Every plan includes unlimited users. Adding a teammate never changes the bill.')],
        ['lucide-shield-check', __('The assistant asks before it writes.'), __(':name proposes each change as a card. Nothing is saved until you approve it.', ['name' => config('chat.assistant_name')])],
        ['lucide-git-commit-horizontal', __('Shipped in the open.'), __('Every release has public notes on GitHub, and every line of the core is there to read.')],
    ];

    $links = [
        ['ri-github-fill', 'GitHub', 'https://github.com/ManukMinasyan'],
        ['ri-twitter-x-fill', 'X', 'https://x.com/MinasyanManuk'],
        ['ri-linkedin-box-fill', 'LinkedIn', 'https://www.linkedin.com/in/manukminasyan'],
    ];
    $linkClass = 'inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 bg-white px-3.5 text-sm font-medium text-gray-700 transition hover:border-primary-300 hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-primary dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:border-primary-400 dark:hover:text-primary-300';
@endphp

<x-cloud::guest-layout
    :title="__('About Relaticle') . ' - Relaticle'"
    :description="__('Relaticle is an open-source CRM built in the open by Relaticle, Inc. Meet the founder, see the history, and read what we believe.')"
>
    <section class="bg-surface border-rail relative overflow-hidden border-b">
        <div class="absolute inset-0 bg-[linear-gradient(to_right,rgba(0,0,0,0.015)_1px,transparent_1px),linear-gradient(to_bottom,rgba(0,0,0,0.015)_1px,transparent_1px)] bg-[size:3rem_3rem] [mask-image:radial-gradient(ellipse_70%_50%_at_50%_30%,black_30%,transparent_100%)] dark:bg-[linear-gradient(to_right,rgba(255,255,255,0.025)_1px,transparent_1px),linear-gradient(to_bottom,rgba(255,255,255,0.025)_1px,transparent_1px)]" aria-hidden="true"></div>

        <div class="border-rail relative mx-auto max-w-6xl sm:border-x">
            <div class="flex flex-col items-center px-6 pb-12 pt-10 text-center md:px-10 md:pb-14 md:pt-14">
                <a href="{{ $facts['source_urls']['repository'] }}" target="_blank" rel="noopener" class="group inline-flex items-center gap-2 rounded-full border border-gray-200/80 bg-white/80 px-4 py-1.5 text-xs font-medium text-gray-600 shadow-[0_1px_2px_rgba(0,0,0,0.04)] backdrop-blur-sm transition-all duration-200 hover:border-gray-300 dark:border-white/[0.08] dark:bg-white/[0.04] dark:text-gray-300 dark:hover:border-white/[0.15]">
                    <x-ri-github-fill class="h-3.5 w-3.5" aria-hidden="true"/>
                    <span>{{ __('Open source since 2024') }}</span>
                    <span class="h-3 w-px bg-gray-200 dark:bg-white/10" aria-hidden="true"></span>
                    <span class="font-semibold text-gray-900 tabular-nums dark:text-white">{{ __(':stars stars', ['stars' => $formattedGithubStars]) }}</span>
                    <x-lucide-arrow-up-right class="h-3 w-3 text-gray-400 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5 dark:text-gray-500" aria-hidden="true"/>
                </a>

                <h1 class="type-display mt-7 max-w-3xl md:mt-8">
                    <span class="block font-normal text-gray-500">{{ __('A CRM built') }}</span>
                    <span class="mt-[0.1em] block font-bold tracking-tight text-gray-950 dark:text-white">{{ __('in the open') }}</span>
                </h1>

                <p class="mt-5 max-w-2xl text-base leading-relaxed text-gray-500 sm:text-lg dark:text-gray-400">
                    {{ __('Relaticle is an open-source CRM made by Relaticle, Inc. The code has been public since 2024, and every release ships with notes anyone can read.') }}
                </p>

                <div class="mt-7 flex w-full max-w-sm flex-col gap-3 sm:w-auto sm:max-w-none sm:flex-row">
                    <x-cloud::marketing.button href="#founder" iconTrailing="lucide-arrow-down">{{ __('Meet the founder') }}</x-cloud::marketing.button>
                    <x-cloud::marketing.button variant="secondary" href="{{ $facts['source_urls']['repository'] }}" external icon="ri-github-fill">{{ __('Read the code') }}</x-cloud::marketing.button>
                </div>
            </div>

            <div class="px-3 pb-3 sm:px-6 sm:pb-6">
                <x-cloud::marketing.stage light="inside" class="bg-tint rounded-3xl px-3 py-6 sm:px-10 sm:py-12">
                    <x-cloud::marketing.mac-window class="mx-auto max-w-4xl" data-about-ledger>
                        <x-slot:address>github.com/relaticle/relaticle/releases</x-slot:address>

                        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_16rem]">
                            <figure class="p-5 sm:p-7" data-about-releases>
                                <figcaption class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                                    <span>
                                        <span class="block text-sm font-semibold text-gray-950 dark:text-white">{{ __('Releases per month') }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Every version since v1.0.0') }}</span>
                                    </span>
                                    <span class="flex items-center gap-3 font-mono text-[11px] text-gray-500 dark:text-gray-400" aria-hidden="true">
                                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-sm bg-primary-600 dark:bg-primary-400"></span>{{ __('Major') }}</span>
                                        <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-sm bg-primary-200 dark:bg-primary-400/40"></span>{{ __('Minor and patch') }}</span>
                                    </span>
                                </figcaption>

                                <div class="relative mt-6 flex h-40 items-end gap-1 bg-[repeating-linear-gradient(to_top,var(--color-gray-100)_0,var(--color-gray-100)_1px,transparent_1px,transparent_25%)] sm:h-48 sm:gap-1.5 dark:bg-[repeating-linear-gradient(to_top,rgb(255_255_255/0.08)_0,rgb(255_255_255/0.08)_1px,transparent_1px,transparent_25%)]" role="img" aria-label="{{ __(':count releases between April 2025 and November 2026', ['count' => array_sum($releases)]) }}">
                                    @foreach ($releases as $month => $count)
                                        <div class="group relative flex h-full flex-1 flex-col justify-end">
                                            @isset($majors[$month])
                                                <span class="mb-1.5 self-center rounded-full bg-primary-50 px-1.5 font-mono text-[10px] font-medium leading-4 text-primary-700 ring-1 ring-primary-600/10 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/20">{{ $majors[$month] }}</span>
                                            @endisset
                                            <span @class([
                                                'about-bar block w-full rounded-t-[3px] transition-colors',
                                                'bg-primary-600 dark:bg-primary-400' => isset($majors[$month]),
                                                'bg-primary-200 group-hover:bg-primary-400 dark:bg-primary-400/40 dark:group-hover:bg-primary-400/70' => ! isset($majors[$month]),
                                            ]) style="height: {{ max(4, round($count / $peak * 100)) }}%; animation-delay: {{ $loop->index * 35 }}ms"></span>
                                            <span class="pointer-events-none absolute -top-7 left-1/2 z-10 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-gray-950 px-2 py-1 text-[11px] text-white group-hover:block dark:bg-white dark:text-gray-950">{{ \Illuminate\Support\Facades\Date::parse($month.'-01')->isoFormat('MMM YYYY') }} &middot; {{ $count }}</span>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="mt-2 flex justify-between font-mono text-[11px] text-gray-500 dark:text-gray-400" aria-hidden="true">
                                    <span>{{ __('Apr 2025') }}</span>
                                    <span>{{ __('Jan 2026') }}</span>
                                    <span>{{ __('Nov 2026') }}</span>
                                </div>
                            </figure>

                            <div class="flex flex-col border-t border-gray-100 p-5 sm:p-7 lg:border-l lg:border-t-0 dark:border-white/[0.06]">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Latest releases') }}</p>
                                <ul class="mt-4 space-y-1">
                                    @foreach ($latest as [$tag, $date])
                                        <li>
                                            <a href="{{ $facts['source_urls']['repository'] }}/releases/tag/{{ $tag }}" target="_blank" rel="noopener" class="-mx-2 flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 transition hover:bg-gray-50 dark:hover:bg-white/5">
                                                <span class="flex items-center gap-2">
                                                    <span @class(['size-1.5 rounded-full', 'bg-emerald-500' => $loop->first, 'bg-gray-300 dark:bg-gray-600' => ! $loop->first]) aria-hidden="true"></span>
                                                    <span class="font-mono text-xs font-medium text-gray-900 dark:text-white">{{ $tag }}</span>
                                                    @if ($loop->first)
                                                        <span class="rounded-full bg-emerald-50 px-1.5 text-[10px] font-medium leading-4 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">{{ __('Latest') }}</span>
                                                    @endif
                                                </span>
                                                <time datetime="{{ $date }}" class="text-xs text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Facades\Date::parse($date)->isoFormat('MMM D') }}</time>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                <a href="{{ $facts['source_urls']['repository'] }}/releases" target="_blank" rel="noopener" class="group mt-5 inline-flex items-center gap-1 text-xs font-medium text-primary-700 lg:mt-auto lg:pt-5 dark:text-primary-300">
                                    {{ __('All releases on GitHub') }}
                                    <x-lucide-arrow-up-right class="size-3 transition group-hover:translate-x-0.5 group-hover:-translate-y-0.5" aria-hidden="true"/>
                                </a>
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 border-t border-gray-100 sm:grid-cols-4 dark:border-white/[0.06]">
                            @foreach ($numbers as [$label, $value, $href])
                                <div @class(['border-gray-100 p-5 sm:p-6 dark:border-white/[0.06]', 'border-l' => $loop->index % 2 === 1, 'sm:border-l' => $loop->index > 0, 'border-t sm:border-t-0' => $loop->index > 1])>
                                    <dt class="type-label text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="mt-1.5 text-2xl font-semibold tracking-tight text-gray-950 tabular-nums dark:text-white">
                                        @if ($href)
                                            <a href="{{ $href }}" target="_blank" rel="noopener" class="hover:text-primary dark:hover:text-primary-300">{{ $value }}</a>
                                        @else
                                            {{ $value }}
                                        @endif
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </x-cloud::marketing.mac-window>

                    <p class="mt-5 text-center text-xs text-gray-500 dark:text-gray-400">{{ __('Release and contributor counts as of :date.', ['date' => $countedAt->isoFormat('LL')]) }}</p>
                </x-cloud::marketing.stage>
            </div>
        </div>
    </section>

    <style>
        .about-bar { transform-origin: bottom; animation: about-bar-grow 0.7s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
        @keyframes about-bar-grow { from { transform: scaleY(0); } }
        @media (prefers-reduced-motion: reduce) {
            .about-bar { animation: none; }
        }
    </style>

    <x-cloud::marketing.frame id="founder" aria-labelledby="founder-title">
        <x-cloud::marketing.frame-header :label="__('Founder')" :lead="__('Made by Manuk Minasyan.')">
            {{ __('Founder and CEO of Relaticle, Inc.') }}
        </x-cloud::marketing.frame-header>
        <h2 id="founder-title" class="sr-only">{{ __('The founder') }}</h2>
        <div class="bg-rail grid grid-cols-1 gap-px lg:grid-cols-12">
            <div class="bg-surface p-6 md:p-10 lg:col-span-5">
                <div class="relative mx-auto aspect-[4/5] w-full max-w-72 overflow-hidden rounded-2xl bg-gradient-to-br from-primary-500 via-primary-600 to-indigo-700 shadow-[0_20px_40px_-20px_rgba(93,84,232,0.45)] ring-1 ring-black/5 dark:ring-white/10" data-founder-photo>
                    @if ($founderPhoto)
                        <img src="{{ $founderPhoto }}" alt="{{ __('Manuk Minasyan') }}" class="absolute inset-0 size-full object-cover" loading="lazy"/>
                    @else
                        <div class="bg-dots absolute inset-0 opacity-30" aria-hidden="true"></div>
                        <span class="absolute inset-0 flex items-center justify-center pb-12 font-display text-6xl font-semibold tracking-tight text-white/90" aria-hidden="true">MM</span>
                    @endif
                    <span class="absolute inset-x-3 bottom-3 flex items-center justify-between rounded-xl bg-white/90 px-4 py-3 backdrop-blur dark:bg-gray-950/80">
                        <span>
                            <span class="block text-sm font-semibold text-gray-950 dark:text-white">Manuk Minasyan</span>
                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Founder and CEO') }}</span>
                        </span>
                        <img src="{{ asset('brand/kit/logos/symbol-color.svg') }}" alt="" width="28" height="28" class="size-7" onerror="this.remove()"/>
                    </span>
                </div>
            </div>

            <div class="bg-surface flex flex-col justify-center gap-8 p-6 md:p-10 lg:col-span-7" data-founder-bio>
                <p class="text-lg leading-relaxed text-gray-700 sm:text-xl sm:leading-relaxed dark:text-gray-200">{{ __("Hi, I'm Manuk, I'm the founder of Relaticle, an open-source CRM. I've been on GitHub since 2012, and I've made Vue packages, then Laravel and Filament packages. I wrote Flowforge, which is Kanban boards for Filament. Relaticle's pipeline board runs on Flowforge. I started working on Relaticle in August 2024, mostly on my own. Relaticle is hosted at relaticle.com, or you can self-host it.") }}</p>

                <div class="border-rail flex flex-wrap gap-2 border-t pt-6">
                    @foreach ($links as [$icon, $label, $url])
                        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="{{ $linkClass }}">
                            <x-dynamic-component :component="$icon" class="size-4" aria-hidden="true"/><span @class(['sr-only' => $label === 'X'])>{{ $label === 'X' ? __('Manuk on X') : $label }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </x-cloud::marketing.frame>

    <x-cloud::marketing.frame id="history" aria-labelledby="history-title">
        <x-cloud::marketing.frame-header :label="__('History')" :lead="__('From a first commit to a company.')">
            {{ __('The dates come from the repository and its releases.') }}
        </x-cloud::marketing.frame-header>
        <h2 id="history-title" class="sr-only">{{ __('History') }}</h2>
        <ol class="relative px-6 py-10 md:px-10 md:py-14">
            <span class="absolute bottom-14 left-[calc(1.5rem+5px)] top-14 w-px bg-gradient-to-b from-gray-200 via-gray-200 to-transparent md:left-[calc(2.5rem+5px)] lg:left-[calc(2.5rem+9rem+1.25rem+5px)] dark:from-white/25 dark:via-white/25" aria-hidden="true"></span>
            @foreach ($milestones as [$date, $tag, $title, $body])
                <li class="relative grid grid-cols-[11px_1fr] gap-x-5 pb-8 last:pb-0 lg:grid-cols-[9rem_11px_1fr]" data-milestone>
                    <time datetime="{{ $date }}" class="col-start-2 font-mono text-xs leading-6 text-gray-500 lg:col-start-1 lg:row-start-1 lg:text-right dark:text-gray-400">{{ \Illuminate\Support\Facades\Date::parse($date)->isoFormat('LL') }}</time>
                    <span @class([
                        'relative z-10 col-start-1 row-span-2 row-start-1 mt-1.5 size-[11px] rounded-full ring-4 ring-[var(--color-surface)] lg:col-start-2',
                        'bg-primary-600 dark:bg-primary-400' => $tag !== null,
                        'bg-gray-300 dark:bg-gray-400' => $tag === null,
                    ]) aria-hidden="true"></span>
                    <div class="col-start-2 lg:col-start-3 lg:row-start-1">
                        <h3 class="flex flex-wrap items-center gap-2 text-base font-semibold text-gray-950 dark:text-white">
                            {{ $title }}
                            @if ($tag)
                                <a href="{{ $facts['source_urls']['repository'] }}/releases/tag/{{ $tag }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-primary-50 px-2 py-0.5 font-mono text-[11px] font-medium text-primary-700 hover:bg-primary-100 dark:bg-primary-400/10 dark:text-primary-300">{{ $tag }}</a>
                            @endif
                        </h3>
                        <p class="type-prose mt-1 max-w-2xl text-gray-600 dark:text-gray-300">{{ $body }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </x-cloud::marketing.frame>

    <x-cloud::marketing.frame id="principles" aria-labelledby="principles-title">
        <x-cloud::marketing.frame-header :label="__('What we believe')" :lead="__('Four rules the product keeps.')">
            {{ __('Each one is something you can check in the app or the code.') }}
        </x-cloud::marketing.frame-header>
        <h2 id="principles-title" class="sr-only">{{ __('What we believe') }}</h2>
        <div class="bg-rail grid grid-cols-1 gap-px sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($principles as $index => [$icon, $title, $body])
                <article class="bg-surface group relative p-6 md:p-8" data-principle>
                    <div class="flex items-center justify-between">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-primary-50 text-primary-700 ring-1 ring-primary-600/10 transition group-hover:bg-primary-600 group-hover:text-white dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/20">
                            <x-dynamic-component :component="$icon" class="size-5" aria-hidden="true"/>
                        </span>
                        <span class="type-label text-gray-400 dark:text-gray-500" aria-hidden="true">0{{ $index + 1 }}</span>
                    </div>
                    <h3 class="mt-8 text-lg font-semibold leading-snug tracking-tight text-gray-950 dark:text-white">{{ $title }}</h3>
                    <p class="type-prose mt-2 text-gray-600 dark:text-gray-300">{{ $body }}</p>
                </article>
            @endforeach
        </div>
    </x-cloud::marketing.frame>

    <x-cloud::marketing.frame id="company" aria-labelledby="company-title">
        <div class="bg-rail grid grid-cols-1 gap-px lg:grid-cols-12">
            <div class="bg-surface p-6 md:p-10 lg:col-span-4">
                <x-cloud::marketing.eyebrow class="mb-4">{{ __('Company') }}</x-cloud::marketing.eyebrow>
                <h2 id="company-title" class="type-title text-gray-950 dark:text-white">{{ __('Relaticle, Inc.') }}</h2>
                <p class="type-prose mt-3 text-gray-700 dark:text-gray-200">{{ __('The company behind the product and the hosted service at relaticle.com.') }}</p>
                <div class="mt-6">
                    <x-cloud::marketing.button variant="secondary" href="{{ LocalizedUrl::route('contact') }}" iconTrailing="lucide-arrow-right">{{ __('Contact us') }}</x-cloud::marketing.button>
                </div>
            </div>
            <dl class="bg-surface lg:col-span-8">
                <div class="bg-rail grid gap-px sm:grid-cols-2">
                    @foreach ([__('Legal name') => __('Relaticle, Inc.'), __('Incorporated') => __('Delaware, United States, August 2026'), __('Project started') => __('August 2024'), __('License') => $facts['license'], __('Tech stack') => $facts['stack'], __('Press') => __('Logos, screenshots and facts in the press kit')] as $label => $value)
                        <div class="bg-surface p-6 md:p-8">
                            <dt><x-cloud::marketing.eyebrow>{{ $label }}</x-cloud::marketing.eyebrow></dt>
                            <dd class="mt-2 text-base leading-relaxed text-gray-950 dark:text-white">
                                @if ($label === __('Press'))
                                    <a href="{{ LocalizedUrl::route('press') }}" class="underline decoration-gray-300 underline-offset-4 hover:decoration-gray-950 dark:decoration-gray-600 dark:hover:decoration-white">{{ $value }}</a>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </div>
            </dl>
        </div>
    </x-cloud::marketing.frame>

    <x-cloud::marketing.closing-band :title="__('Try what we are building.')" :continuation="__('Or run it on your own server.')"/>
</x-cloud::guest-layout>
