@props(['links' => []])

@if($links !== [])
    <section data-hub-section="agents" aria-labelledby="hub-agents">
        <h2 id="hub-agents" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
            {{ __('cloud::docs.hub.connect_agent') }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.connect_agent_intro') }}</p>

        <ul class="mt-5 grid gap-3 sm:grid-cols-3">
            @foreach($links as $link)
                <li>
                    <a href="{{ $link['url'] }}"
                       class="group flex h-full flex-col rounded-xl border border-[var(--surface-card-border)] p-5 transition-colors hover:border-gray-300 hover:bg-[var(--surface-row-hover-bg)] dark:hover:border-white/15">
                        <span class="flex items-center justify-between">
                            <span class="inline-flex size-9 items-center justify-center rounded-lg border border-[var(--surface-card-border)] bg-white text-gray-900 dark:bg-white/[0.04] dark:text-white">
                                @if($link['icon'] !== null)
                                    <x-dynamic-component :component="$link['icon']" class="size-[18px]" />
                                @else
                                    <x-cloud::docs.doc-icon :topic="$link['topic']" class="size-[18px]" />
                                @endif
                            </span>
                            <x-lucide-arrow-right class="size-4 text-gray-300 transition-all group-hover:translate-x-0.5 group-hover:text-primary-500 dark:text-gray-600" />
                        </span>
                        <span class="font-display mt-4 block text-[15px] font-semibold tracking-tight text-gray-900 dark:text-white">{{ $link['title'] }}</span>
                        <span class="mt-1 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $link['description'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
