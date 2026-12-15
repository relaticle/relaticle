@use(Relaticle\Cloud\Docs\Support\DocsMcpLinks)
@use(Relaticle\Documentation\Support\DocUrl)

@php
    $mcpUrl = config('documentation.mcp_url');
    $mcpCopies = filled($mcpUrl) ? [
        ['mcp-url', 'lucide-link', __('cloud::docs.menu.copy_endpoint'), $mcpUrl],
        ['mcp-claude-code', 'lucide-square-terminal', __('cloud::docs.menu.copy_claude_code'), DocsMcpLinks::claudeCode($mcpUrl)],
    ] : [];
    $action = 'inline-flex h-8 shrink-0 cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 text-[13px] font-medium text-gray-700 transition-colors hover:border-gray-300 hover:text-gray-900 dark:border-white/10 dark:bg-white/5 dark:text-gray-300 dark:hover:border-white/20 dark:hover:text-white';
@endphp

<section data-hub-section="agents"
         aria-labelledby="hub-agents"
         x-data="{ copied: null, timer: null, copy(key, text) { navigator.clipboard.writeText(text).then(() => { this.copied = key; clearTimeout(this.timer); this.timer = setTimeout(() => this.copied = null, 2000); }, () => {}); } }">
    <h2 id="hub-agents" class="font-display text-lg font-semibold tracking-tight text-gray-950 dark:text-white">
        {{ __('cloud::docs.hub.agent_prompt') }}
    </h2>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.agent_prompt_intro') }}</p>

    <div class="mt-5 overflow-hidden rounded-xl border border-[var(--surface-card-border)] bg-[var(--surface-card-bg)]">
        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-start sm:gap-6">
            <p x-ref="prompt" data-agent-prompt class="min-w-0 flex-1 font-mono text-[13px] leading-relaxed break-words text-gray-700 dark:text-gray-300">{{ __('cloud::docs.hub.agent_prompt_text', ['url' => DocUrl::llmsTxt(DocUrl::DOCS)]) }}</p>
            <button type="button"
                    data-copy-prompt
                    x-on:click="copy('prompt', $refs.prompt.textContent.trim())"
                    class="{{ $action }} self-start">
                <x-lucide-copy x-show="copied !== 'prompt'" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                <x-lucide-check x-cloak x-show="copied === 'prompt'" class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                <span x-text="copied === 'prompt' ? @js(__('Copied')) : @js(__('cloud::docs.hub.copy_prompt'))">{{ __('cloud::docs.hub.copy_prompt') }}</span>
            </button>
        </div>

        @if($mcpCopies !== [])
            <div data-hub-docs-mcp class="border-t border-[var(--surface-card-border)] px-5 py-4">
                <h3 class="flex items-center gap-2 font-display text-[14px] font-semibold tracking-tight text-gray-900 dark:text-white">
                    <x-lucide-book-open class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                    {{ __('cloud::docs.menu.connect_mcp') }}
                </h3>
                <p class="mt-1 text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ __('cloud::docs.hub.docs_mcp_intro') }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach($mcpCopies as [$key, $icon, $label, $text])
                        <button type="button"
                                data-hub-action="{{ $key }}"
                                data-copy="{{ $text }}"
                                x-on:click="copy($el.dataset.hubAction, $el.dataset.copy)"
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
            </div>
        @endif
    </div>
</section>
