@props(['questions' => [], 'label'])

{{-- A question links to the page that answers it, and with JavaScript it opens
     the shell's search instead, filled with the words that find that page. --}}
<section data-hub-section="search" aria-label="{{ __('Search the docs') }}" class="mt-8 max-w-3xl">
    <button type="button"
            x-on:click="openSearch()"
            x-on:mouseenter="warm()"
            x-on:focus="warm()"
            class="flex w-full cursor-pointer items-center gap-3 rounded-xl border border-[var(--surface-input-border)] bg-[var(--surface-input-bg)] px-4 py-3.5 text-left text-gray-500 transition-colors hover:border-gray-300 hover:text-gray-700 dark:text-gray-400 dark:hover:border-white/15 dark:hover:text-gray-200">
        <x-lucide-search class="size-5 shrink-0 text-gray-400" />
        <span class="flex-1 text-sm sm:text-base">{{ $label }}</span>
        <kbd class="hidden rounded border border-gray-200 bg-white px-2 py-1 font-sans text-xs font-medium text-gray-500 sm:block dark:border-white/10 dark:bg-white/5 dark:text-gray-400">⌘K</kbd>
    </button>

    @if($questions !== [])
        <h2 class="mt-6 text-micro font-semibold tracking-[0.08em] text-gray-500 uppercase dark:text-gray-400">
            {{ __('cloud::docs.hub.questions_heading') }}
        </h2>
        <ul class="mt-2 grid gap-x-8 sm:grid-cols-2">
            @foreach($questions as $question)
                <li>
                    <a href="{{ $question['url'] }}"
                       data-hub-question
                       aria-haspopup="dialog"
                       data-search="{{ $question['search'] }}"
                       x-on:click="if ($event.button === 0 && !$event.ctrlKey && !$event.metaKey && !$event.shiftKey && !$event.altKey) { $event.preventDefault(); openSearch($el.dataset.search); }"
                       x-on:mouseenter="warm()"
                       class="group flex items-start gap-2.5 py-1.5 text-sm text-gray-600 transition-colors hover:text-primary-600 dark:text-gray-300 dark:hover:text-primary-400">
                        <x-lucide-search class="mt-[3px] size-3.5 shrink-0 text-gray-400 transition-colors group-hover:text-primary-500 dark:text-gray-500" />
                        <span>{{ $question['question'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
