@php
    $title = __('API Reference');
    $description = __('cloud::docs.api_reference.description');
@endphp

<x-cloud::docs.shell
    area="api"
    :title="$title . ' - ' . config('app.name')"
    :description="$description"
    :sidebar="false"
    :landmark="! $specExists"
    :markdown-url="route('scribe').'.md'">
    <x-cloud::docs.agent-index :area="\Relaticle\Documentation\Support\DocUrl::DOCS" />

    @if($specExists)
        <x-slot:head>
            @vite('packages/Cloud/resources/js/api-reference.js')
        </x-slot:head>

        <header class="max-w-3xl">
            <h1 class="font-display text-3xl font-bold tracking-[-0.02em] text-gray-950 dark:text-white">{{ $title }}</h1>
            <p class="mt-3 text-[15px] leading-relaxed text-gray-600 dark:text-gray-400">{{ __('cloud::docs.api_reference.markdown_intro') }}</p>
            <ul class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm font-medium">
                <li><a href="{{ route('openapi.json') }}" class="text-gray-950 underline decoration-gray-300 underline-offset-4 hover:decoration-gray-950 dark:text-white dark:decoration-gray-600 dark:hover:decoration-white">{{ __('cloud::docs.api_reference.spec_json') }}</a></li>
                <li><a href="{{ route('openapi.yaml') }}" class="text-gray-950 underline decoration-gray-300 underline-offset-4 hover:decoration-gray-950 dark:text-white dark:decoration-gray-600 dark:hover:decoration-white">{{ __('cloud::docs.api_reference.spec_yaml') }}</a></li>
                <li><a href="{{ $guideUrl }}" class="text-gray-950 underline decoration-gray-300 underline-offset-4 hover:decoration-gray-950 dark:text-white dark:decoration-gray-600 dark:hover:decoration-white">{{ __('cloud::docs.api_reference.guide') }}</a></li>
            </ul>
        </header>

        <div class="relative -mx-5 mt-8 -mb-9 border-t border-[var(--surface-card-border)] sm:-mx-8 lg:-mx-12 lg:-mb-12">
            <div id="api-reference"
                 data-spec-url="{{ route('openapi.json') }}"
                 class="min-h-[calc(100vh-var(--spacing)*14-1px)]"></div>
            <p class="absolute inset-x-0 top-0 hidden px-5 py-9 text-sm text-gray-500 sm:px-8 lg:px-12 dark:text-gray-400 [#api-reference:empty+&]:block" role="status">
                {{ __('cloud::docs.api_reference.loading') }}
            </p>
        </div>
        <noscript>
            <style>#api-reference + [role="status"] { display: none !important; }</style>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                {{ __('cloud::docs.api_reference.noscript', ['url' => route('openapi.json')]) }}
            </p>
        </noscript>
    @else
        <div data-api-reference-pending class="mx-auto max-w-2xl py-16 text-center">
            <span class="inline-flex size-11 items-center justify-center rounded-xl border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)] text-gray-900 dark:text-white">
                <x-cloud::docs.doc-icon topic="api-reference" class="size-5" />
            </span>
            <h1 class="font-display mt-5 text-3xl font-bold tracking-[-0.02em] text-gray-950 dark:text-white">{{ $title }}</h1>
            <p class="mt-3 text-[15px] leading-relaxed text-gray-500 dark:text-gray-400">{{ __('cloud::docs.api_reference.pending') }}</p>
            <div class="mt-7">
                <x-cloud::marketing.button variant="secondary" size="sm" href="{{ $guideUrl }}" icon-trailing="lucide-arrow-right">
                    {{ __('cloud::docs.api_reference.pending_link') }}
                </x-cloud::marketing.button>
            </div>
        </div>
    @endif
</x-cloud::docs.shell>
