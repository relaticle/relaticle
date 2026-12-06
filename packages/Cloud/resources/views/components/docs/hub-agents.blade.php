@use(Relaticle\Cloud\Docs\Support\DocsMcpLinks)
@use(Relaticle\Cloud\Marketing\Enums\ConnectableAssistant)
@use(Relaticle\Documentation\Support\DocUrl)
@props(['guide' => null])

@php
    $mcpUrl = config('documentation.mcp_url');
    $mcpCopies = filled($mcpUrl) ? [
        ['mcp-url', 'lucide-link', __('cloud::docs.menu.copy_endpoint'), $mcpUrl],
        ['mcp-claude-code', 'lucide-square-terminal', __('cloud::docs.menu.copy_claude_code'), DocsMcpLinks::claudeCode($mcpUrl)],
    ] : [];
    $action = 'inline-flex h-8 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-[13px] font-medium text-gray-700 transition-colors hover:border-gray-300 hover:text-gray-900 dark:border-white/10 dark:bg-white/5 dark:text-gray-300 dark:hover:border-white/20 dark:hover:text-white';
@endphp

@if($guide !== null || $mcpCopies !== [])
    <section data-hub-section="agents" aria-labelledby="hub-agents">
        <h2 id="hub-agents" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
            {{ __('cloud::docs.hub.connect_agent') }}
        </h2>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.connect_agent_intro') }}</p>

        <ul class="mt-5 grid gap-3 md:grid-cols-2">
            @if($guide !== null)
                <li>
                    <a href="{{ DocUrl::page($guide) }}"
                       class="group flex h-full flex-col rounded-xl border border-[var(--surface-card-border)] p-5 transition-colors hover:border-gray-300 hover:bg-[var(--surface-row-hover-bg)] dark:hover:border-white/15">
                        <span class="flex items-center justify-between">
                            <span class="flex gap-2" aria-hidden="true">
                                @foreach(ConnectableAssistant::cases() as $assistant)
                                    <span class="inline-flex size-9 items-center justify-center rounded-lg border border-[var(--surface-card-border)] bg-white text-gray-900 dark:bg-white/[0.04] dark:text-white">
                                        <x-dynamic-component :component="$assistant->icon()" class="size-[18px]" />
                                    </span>
                                @endforeach
                            </span>
                            <x-lucide-arrow-right class="size-4 text-gray-300 transition-all group-hover:translate-x-0.5 group-hover:text-primary-500 dark:text-gray-600" />
                        </span>
                        <span class="font-display mt-4 block text-[15px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">{{ $guide->title }}</span>
                        <span class="mt-1 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $guide->description }}</span>
                    </a>
                </li>
            @endif

            @if($mcpCopies !== [])
                <li x-data="{ copied: null, timer: null }"
                    class="flex h-full flex-col rounded-xl border border-[var(--surface-card-border)] p-5">
                    <span class="inline-flex size-9 items-center justify-center rounded-lg border border-[var(--surface-card-border)] bg-white text-gray-900 dark:bg-white/[0.04] dark:text-white">
                        <x-lucide-book-open class="size-[18px]" />
                    </span>
                    <h3 class="font-display mt-4 text-[15px] font-semibold tracking-tight text-gray-900 dark:text-white">{{ __('cloud::docs.menu.connect_mcp') }}</h3>
                    <p class="mt-1 flex-1 text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.docs_mcp_intro') }}</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach($mcpCopies as [$key, $icon, $label, $text])
                            <button type="button"
                                    data-hub-action="{{ $key }}"
                                    data-copy="{{ $text }}"
                                    x-on:click="navigator.clipboard.writeText($el.dataset.copy).then(() => { copied = $el.dataset.hubAction; clearTimeout(timer); timer = setTimeout(() => copied = null, 2000); }, () => {})"
                                    class="{{ $action }}">
                                <x-dynamic-component :component="$icon" x-show="copied !== '{{ $key }}'" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                                <x-lucide-check x-cloak x-show="copied === '{{ $key }}'" class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                <span x-text="copied === '{{ $key }}' ? @js(__('Copied')) : @js($label)">{{ $label }}</span>
                            </button>
                        @endforeach
                        <a href="{{ DocsMcpLinks::cursor($mcpUrl) }}" data-hub-action="mcp-cursor" class="{{ $action }}">
                            <x-lucide-square-arrow-out-up-right class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                            {{ __('cloud::docs.menu.add_to_cursor') }}
                        </a>
                    </div>
                </li>
            @endif
        </ul>
    </section>
@endif
