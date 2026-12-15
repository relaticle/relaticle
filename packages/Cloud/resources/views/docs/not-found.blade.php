<x-cloud::docs.shell
    :area="$area"
    :title="__('Page not found').' - '.config('app.name')"
    :description="__('The page may have moved, or the link may be wrong.')"
    robots="noindex"
    :sidebar="false"
    :header-search="false">
    <div class="mx-auto max-w-3xl">
        <p class="text-micro font-semibold tracking-[0.08em] text-primary-600 uppercase dark:text-primary-400">
            {{ __('Error 404') }}
        </p>
        <h1 class="font-display mt-3 text-4xl font-bold tracking-[-0.02em] text-gray-950 dark:text-white">
            {{ __('Page not found') }}
        </h1>
        <p class="mt-4 text-lg leading-relaxed text-gray-500 dark:text-gray-400">
            @if($suggestion)
                {{ __('Nothing lives at this address. You were probably looking for :page.', ['page' => $suggestion['label']]) }}
            @else
                {{ __('The page may have moved, or the link may be wrong.') }}
            @endif
        </p>

        @if($suggestion)
            <div class="mt-7">
                <x-cloud::marketing.button size="sm" :href="$suggestion['url']" icon-trailing="lucide-arrow-right" data-docs-suggestion>
                    {{ __('Go to :page', ['page' => $suggestion['label']]) }}
                </x-cloud::marketing.button>
            </div>
        @endif

        <x-cloud::docs.hub-search :label="__('Search the docs')" />

        <section aria-labelledby="docs-not-found-categories" class="mt-14">
            <h2 id="docs-not-found-categories" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
                {{ __('cloud::docs.hub.browse') }}
            </h2>
            <ul class="mt-4 divide-y divide-gray-200/80 overflow-hidden rounded-xl border border-gray-200/80 dark:divide-white/[0.06] dark:border-white/[0.06]">
                @foreach($nav as $section)
                    <li>
                        <a href="{{ $section['url'] }}" class="group flex items-center gap-4 px-5 py-4 transition-colors hover:bg-[var(--surface-row-hover-bg)]">
                            <span class="min-w-0 flex-1">
                                <span class="font-display block text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">{{ $section['title'] }}</span>
                                <span class="mt-0.5 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $section['description'] }}</span>
                            </span>
                            <x-lucide-arrow-right class="size-4 shrink-0 text-gray-300 transition-transform group-hover:translate-x-0.5 dark:text-gray-600" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-cloud::docs.shell>
