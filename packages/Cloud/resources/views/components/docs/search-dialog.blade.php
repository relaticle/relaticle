@use(Relaticle\Documentation\Support\SearchStopWords)
@props(['areas'])

@php($asksRela = (bool) auth()->user()?->hasVerifiedEmail())

{{--
    Driven by the shell's Alpine state (searchOpen, query, area, searchStatus, results),
    so the header button, the mobile icon, and the hub's search field all open
    the same dialog.
--}}
<dialog x-ref="searchDialog"
        x-on:cancel.prevent="closeSearch()"
        data-search-stop-words="{{ json_encode(SearchStopWords::for(app()->getLocale()), JSON_UNESCAPED_UNICODE) }}"
        class="fixed inset-0 m-0 h-full max-h-none w-full max-w-none bg-transparent text-inherit backdrop:bg-transparent"
        aria-label="{{ __('Search the docs') }}">
    <div x-show="searchOpen"
         x-transition.opacity.duration.150ms
         class="fixed inset-0 bg-gray-950/40 backdrop-blur-[2px] dark:bg-black/60"
         x-on:click="closeSearch()"></div>

    <nav x-show="searchOpen"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="scale-[0.98] opacity-0"
         x-transition:enter-end="scale-100 opacity-100"
         class="relative mx-auto mt-[12vh] w-[calc(100%-2rem)] max-w-xl overflow-hidden rounded-xl border border-gray-200 bg-white shadow-2xl shadow-gray-950/10 dark:border-white/[0.08] dark:bg-gray-900 dark:shadow-black/40">
        <div class="flex items-center gap-3 border-b border-gray-200/70 px-4 dark:border-white/[0.06]">
            <x-lucide-search class="h-4 w-4 shrink-0 text-gray-400" />
            <input x-ref="searchInput"
                   x-model="query"
                   x-on:input="active = 0"
                   x-on:keydown.arrow-down.prevent="move(1)"
                   x-on:keydown.arrow-up.prevent="move(-1)"
                   x-on:keydown.enter.prevent="document.getElementById($el.getAttribute('aria-activedescendant'))?.click()"
                   type="text"
                   role="combobox"
                   aria-autocomplete="list"
                   aria-controls="docs-search-results"
                   :aria-expanded="results.length > 0"
                   :aria-activedescendant="results.length > 0 ? 'docs-search-result-' + active : null"
                   placeholder="{{ __('Search the docs') }}"
                   aria-label="{{ __('Search the docs') }}"
                   autocomplete="off"
                   class="w-full border-0 bg-transparent py-3.5 text-sm text-gray-900 placeholder-gray-600 focus:ring-0 focus:outline-none dark:text-white dark:placeholder-gray-400">
            <kbd class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-pico font-medium text-gray-600 dark:bg-white/10 dark:text-gray-400">esc</kbd>
        </div>

        <div x-show="searchStatus === 'ready'"
             role="group"
             aria-label="{{ __('cloud::docs.search.filter') }}"
             class="flex flex-wrap items-center gap-1.5 border-b border-gray-200/70 px-4 py-2 dark:border-white/[0.06]">
            @foreach(['' => __('cloud::docs.search.all'), ...$areas] as $value => $label)
                <button type="button"
                        data-search-area="{{ $value }}"
                        @if($value !== '') x-show="areas[@js($value)] > 0" @endif
                        x-on:click="area = @js($value); $refs.searchInput.focus()"
                        :aria-pressed="area === @js($value) ? 'true' : 'false'"
                        :class="area === @js($value)
                            ? 'border-primary-500/40 bg-primary-50 text-primary-700 dark:border-primary-400/40 dark:bg-primary-500/10 dark:text-primary-300'
                            : 'border-gray-200 text-gray-600 hover:border-gray-300 hover:text-gray-900 dark:border-white/10 dark:text-gray-400 dark:hover:border-white/20 dark:hover:text-white'"
                        class="cursor-pointer rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        @if($asksRela)
            <x-cloud::docs.search-answer />
        @endif

        <span class="sr-only" aria-live="polite"
              x-text="query.trim() === '' || searchStatus !== 'ready' || searching ? '' : results.filter((result) => result.kind === 'page').length + ' {{ __('results') }}'"></span>

        <ul id="docs-search-results"
            x-show="results.length > 0"
            role="listbox"
            class="docs-scroll max-h-[22rem] overflow-y-auto p-2">
            <template x-for="(result, index) in results" :key="result.id">
                <li role="none"
                    :class="result.kind === 'section' ? 'ml-3 border-l border-gray-200 pl-1.5 dark:border-white/10' : (index > 0 ? 'mt-2' : '')">
                    <a :href="result.url"
                       role="option"
                       tabindex="-1"
                       :id="'docs-search-result-' + index"
                       :data-search-row="result.kind"
                       :aria-selected="index === active"
                       x-on:click="if ($event.button === 0 && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) closeSearch()"
                       x-on:mousemove="active = index"
                       :class="index === active ? 'bg-primary-50 dark:bg-primary-500/10' : ''"
                       class="block rounded-lg px-3 py-2 transition-colors">
                        <span x-show="result.crumb !== ''"
                              x-text="result.crumb"
                              class="mb-0.5 block text-pico font-semibold tracking-[0.06em] text-gray-600 uppercase dark:text-gray-400"></span>
                        <template x-if="result.kind === 'section'">
                            <span class="sr-only" data-search-page x-text="result.page + ': '"></span>
                        </template>
                        <span x-text="result.title"
                              data-search-title
                              :class="result.kind === 'page' ? 'font-semibold text-gray-900 dark:text-white' : 'font-medium text-gray-700 dark:text-gray-200'"
                              class="block text-[13px]"></span>
                        <span x-show="result.snippet.length > 0" class="mt-0.5 block truncate text-xs text-gray-600 dark:text-gray-300">
                            <template x-for="(segment, part) in result.snippet" :key="part">
                                <span x-text="segment.text" :class="segment.mark && 'docs-search-mark'"></span>
                            </template>
                        </span>
                    </a>
                </li>
            </template>
        </ul>

        <p x-show="searchStatus === 'loading'" class="px-4 py-10 text-center text-[13px] text-gray-500 dark:text-gray-400">
            {{ __('Loading the index…') }}
        </p>

        <p x-show="searchStatus === 'missing'" data-search-missing class="px-4 py-10 text-center text-[13px] text-gray-500 dark:text-gray-400">
            {{ __('cloud::docs.search.not_built') }}
        </p>

        {{-- The answer row is the next step whenever it shows, so Discord is offered only when it does not. --}}
        <p x-show="searchStatus === 'ready' && !searching && query.trim() !== '' && results.length === 0"
           data-search-empty
           class="px-4 py-10 text-center text-[13px] text-gray-500 dark:text-gray-400">
            {{ __('Nothing matched that.') }}
            <a x-show="query.trim().length < 3{{ $asksRela ? " && answer.status === 'idle'" : '' }}"
               data-search-discord
               href="{{ route('discord') }}" target="_blank" rel="noopener noreferrer"
               class="font-medium text-primary-600 underline underline-offset-4 dark:text-primary-400">{{ __('Ask in Discord') }}</a>
        </p>

        @unless($asksRela)
            <x-cloud::docs.search-answer />
        @endunless

        <div class="flex items-center gap-4 border-t border-gray-200/70 px-4 py-2.5 text-pico text-gray-600 dark:border-white/[0.06] dark:text-gray-400">
            <span x-show="results.length > 0" data-search-hints class="flex items-center gap-4">
                <span class="flex items-center gap-1">
                    <kbd class="rounded bg-gray-100 px-1 py-0.5 font-medium dark:bg-white/10">↑</kbd>
                    <kbd class="rounded bg-gray-100 px-1 py-0.5 font-medium dark:bg-white/10">↓</kbd>
                    {{ __('to navigate') }}
                </span>
                <span class="flex items-center gap-1">
                    <kbd class="rounded bg-gray-100 px-1 py-0.5 font-medium dark:bg-white/10">↵</kbd>
                    {{ __('to open') }}
                </span>
            </span>
            <span class="ml-auto hidden sm:block">{{ __('Searching help and developer docs') }}</span>
        </div>
    </nav>
</dialog>
