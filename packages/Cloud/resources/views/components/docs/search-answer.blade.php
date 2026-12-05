@use(Relaticle\Cloud\Marketing\Enums\ConnectableAssistant)

{{--
    Signed in with a verified email, the shell spreads RelaticleDocs.answerPanel() into its state, so this reads
    `answer`, `canAsk()` and `ask()`. A guest gets the ChatGPT and Claude links instead.
--}}
@php
    $assistantName = config()->string('chat.assistant_name');
    $queryToken = 'RELATICLE_DOCS_QUERY';
@endphp

@if(auth()->user()?->hasVerifiedEmail())
    <section data-docs-answer
             x-show="query.trim().length >= 3 || answer.status !== 'idle'"
             aria-label="{{ __('cloud::docs.answer.label', ['name' => $assistantName]) }}"
             class="border-b border-gray-200/70 px-4 py-3 dark:border-white/[0.06]">
        <div x-show="answer.status === 'idle' || canAsk()" class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:gap-4">
            <p class="min-w-0 flex-1 text-xs/5 text-gray-600 dark:text-gray-400">
                {{ __('cloud::docs.answer.intro', ['name' => $assistantName, 'workspace' => auth()->user()->currentWorkspace?->name]) }}
            </p>
            <button type="button"
                    data-docs-answer-ask
                    x-on:click="ask()"
                    x-bind:disabled="!canAsk()"
                    class="inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 self-start rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:cursor-not-allowed disabled:opacity-50 sm:self-auto">
                <x-lucide-sparkles class="h-3.5 w-3.5" />
                {{ __('cloud::docs.answer.ask', ['name' => $assistantName]) }}
            </button>
        </div>

        <div aria-live="polite" x-show="answer.status !== 'idle'" x-bind:class="canAsk() ? 'mt-3 border-t border-gray-200/70 pt-3 dark:border-white/[0.06]' : ''">
            <p x-show="['sending', 'running'].includes(answer.status)" data-docs-answer-status="running" class="flex items-center gap-2 text-[13px] text-gray-600 dark:text-gray-300">
                <x-lucide-loader-circle class="h-3.5 w-3.5 shrink-0 animate-spin text-primary-600 dark:text-primary-400" />
                {{ __('cloud::docs.answer.running', ['name' => $assistantName]) }}
            </p>

            <div x-show="answer.status === 'done'" data-docs-answer-body
                 x-html="answer.html"
                 class="docs-answer prose-docs docs-scroll max-h-[16rem] overflow-y-auto"></div>

            <p x-show="answer.message !== ''" data-docs-answer-message
               x-text="answer.message"
               class="text-[13px] text-gray-700 dark:text-gray-300"></p>

            <div x-show="answer.continueUrl || answer.actionUrl" class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-1.5">
                <a x-show="answer.continueUrl && !['sending', 'running'].includes(answer.status)"
                   x-bind:href="answer.continueUrl"
                   data-docs-answer-continue
                   class="inline-flex items-center gap-1 text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">
                    {{ __('cloud::docs.answer.continue', ['name' => $assistantName]) }}
                    <x-lucide-arrow-right class="h-3.5 w-3.5" />
                </a>
                <a x-show="answer.actionUrl"
                   x-bind:href="answer.actionUrl"
                   class="inline-flex items-center gap-1 text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">
                    {{ __('cloud::docs.answer.credits') }}
                    <x-lucide-arrow-right class="h-3.5 w-3.5" />
                </a>
            </div>
        </div>
    </section>
@else
    @php
        $guestPrompt = __('cloud::docs.answer.guest_prompt', ['url' => url(\Relaticle\Documentation\Support\DocUrl::root().'/llms.txt'), 'query' => $queryToken]);
    @endphp
    <div x-show="query.trim().length >= 3"
         data-docs-assistants
         class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-gray-200/70 px-4 py-2.5 dark:border-white/[0.06]">
        <span class="text-xs text-gray-600 dark:text-gray-400">{{ __('cloud::docs.answer.guest_intro') }}</span>
        @foreach([[ConnectableAssistant::ChatGPT, __('cloud::docs.menu.open_in_chatgpt')], [ConnectableAssistant::Claude, __('cloud::docs.menu.open_in_claude')]] as [$assistant, $label])
            <a data-docs-assistant="{{ $assistant->value }}"
               data-href="{{ $assistant->promptUrl($guestPrompt) }}"
               x-bind:href="$el.dataset.href.replace(@js($queryToken), encodeURIComponent(query.trim()))"
               target="_blank"
               rel="noopener noreferrer"
               class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 px-2.5 py-0.5 text-xs font-medium text-gray-700 transition-colors hover:border-gray-300 hover:text-gray-900 dark:border-white/10 dark:text-gray-300 dark:hover:border-white/20 dark:hover:text-white">
                <x-dynamic-component :component="$assistant->icon()" class="size-3.5 shrink-0" />
                {{ $label }}
            </a>
        @endforeach
    </div>
@endif
