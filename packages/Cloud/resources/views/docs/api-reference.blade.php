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

        <div class="relative -mx-5 -my-9 sm:-mx-8 lg:-mx-12 lg:-my-12">
            <div id="api-reference"
                 data-spec-url="{{ route('openapi.json') }}"
                 @if(filled(config('documentation.mcp_url')))
                     data-mcp-name="{{ \Relaticle\Cloud\Docs\Support\DocsMcpLinks::NAME }}"
                     data-mcp-url="{{ config('documentation.mcp_url') }}"
                 @endif
                 class="min-h-[calc(100vh-3.5rem)] lg:min-h-[calc(100vh-var(--spacing)*25-2px)]"></div>
            <p class="absolute inset-x-0 top-0 hidden px-5 py-9 text-sm text-gray-500 sm:px-8 lg:px-12 dark:text-gray-400 [#api-reference:empty+&]:block" role="status">
                {{ __('cloud::docs.api_reference.loading') }}
            </p>
        </div>
        <noscript>
            <style>#api-reference + [role="status"] { display: none !important; }</style>
            <h1 class="font-display text-3xl font-bold tracking-[-0.02em] text-gray-950 dark:text-white">{{ $title }}</h1>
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
