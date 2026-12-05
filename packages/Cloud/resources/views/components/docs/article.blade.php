@use(Relaticle\Cloud\Marketing\Enums\ConnectableAssistant)
@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@use(Relaticle\Documentation\Support\DocUrl)
@props([
    'page',
    'body',
    'breadcrumbs' => [],
    'headings' => [],
    'previous' => null,
    'next' => null,
    'related' => null,
])

@php
    $related = collect($related)->take(3);
    $markdownUrl = DocUrl::markdown($page);
    $assistantPrompt = __('cloud::docs.menu.prompt', ['url' => url($markdownUrl)]);
    $assistantLinks = [
        [ConnectableAssistant::ChatGPT, __('cloud::docs.menu.open_in_chatgpt')],
        [ConnectableAssistant::Claude, __('cloud::docs.menu.open_in_claude')],
    ];
    $hasToc = count($headings) >= 2;
    $menuItem = 'flex h-menu-row w-full items-center gap-2 rounded-menu-item px-2 text-[13px] font-medium text-gray-700 transition-colors hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-white/5';
    $endLink = 'inline-flex min-h-6 items-center gap-2 text-gray-500 transition-colors hover:text-gray-900 dark:text-gray-400 dark:hover:text-white';
@endphp

<div class="flex gap-12">
    <div class="min-w-0 flex-1">
    <div class="mx-auto w-full max-w-[45rem]">
        @if($page->staleTranslation)
            <x-cloud::docs.stale-translation />
        @endif

        <div class="mb-6 flex items-center justify-between gap-4">
            <nav aria-label="{{ __('Breadcrumb') }}" class="min-w-0 text-[13px] text-gray-500 dark:text-gray-400">
                <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    @foreach($breadcrumbs as $crumb)
                        @if($loop->last)
                            <li aria-current="page" class="text-gray-900 max-sm:hidden dark:text-white">{{ $crumb['name'] }}</li>
                        @else
                            <li @class(['max-sm:hidden' => $loop->remaining > 1])>
                                <a href="{{ $crumb['url'] }}" class="inline-flex min-h-6 items-center gap-1 transition-colors hover:text-gray-900 dark:hover:text-white">
                                    <x-lucide-chevron-left class="size-3.5 shrink-0 sm:hidden" aria-hidden="true" />
                                    {{ $crumb['name'] }}
                                </a>
                            </li>
                            <li aria-hidden="true" class="text-gray-300 max-sm:hidden dark:text-gray-600">/</li>
                        @endif
                    @endforeach
                </ol>
            </nav>

            {{-- A landmark so the markdown response drops it: agents fetching
                 the .md variant have no use for its own download controls. --}}
            <nav aria-label="{{ __('Page actions') }}"
                 x-data="{
                     open: false,
                     copied: false,
                     copiedTimer: null,
                     confirm() {
                         clearTimeout(this.copiedTimer);
                         this.copied = false;
                         {{-- Clearing first gives the status region a chance to announce on a repeat copy. --}}
                         this.$nextTick(() => {
                             this.copied = true;
                             this.copiedTimer = setTimeout(() => { this.copied = false; }, 2000);
                         });
                     },
                     copyMarkdown() {
                         this.open = false;
                         {{-- Safari drops a clipboard write made after the click's activation, so the write starts now and waits on the fetch. --}}
                         const markdown = fetch('{{ $markdownUrl }}').then(async (response) => {
                             if (! response.ok) {
                                 throw new Error(response.statusText);
                             }

                             return new Blob([await response.text()], { type: 'text/plain' });
                         });
                         markdown.catch(() => {});

                         const written = window.ClipboardItem
                             ? navigator.clipboard.write([new ClipboardItem({ 'text/plain': markdown })])
                             : markdown.then((blob) => blob.text()).then((text) => navigator.clipboard.writeText(text));

                         written.then(() => this.confirm(), () => {});
                     },
                 }"
                 x-on:click.outside="open = false"
                 x-on:keydown.escape.stop="if (open) { open = false; $refs.trigger.focus() }"
                 x-on:focusout="$el.contains($event.relatedTarget) || (open = false)"
                 class="relative shrink-0">
                <span role="status" data-page-copy-status class="sr-only" x-text="copied ? @js(__('Copied')) : ''"></span>
                <div class="flex items-center rounded-lg border border-gray-200 dark:border-white/10">
                    <button type="button"
                            data-page-action="copy"
                            x-on:click="copyMarkdown()"
                            class="flex cursor-pointer items-center gap-1.5 rounded-l-lg px-2.5 py-1.5 text-xs font-medium text-gray-600 transition-colors hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                        <x-lucide-copy x-show="!copied" class="h-3.5 w-3.5" />
                        <x-lucide-check x-cloak x-show="copied" class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                        <span x-text="copied ? @js(__('Copied')) : @js(__('Copy page'))">{{ __('Copy page') }}</span>
                    </button>
                    <button type="button"
                            x-ref="trigger"
                            x-on:mousedown.prevent
                            x-on:click="open = !open; $el.focus()"
                            x-bind:aria-expanded="open"
                            class="cursor-pointer rounded-r-lg border-l border-gray-200 px-1.5 py-1.5 text-gray-500 transition-colors hover:bg-gray-50 hover:text-gray-900 dark:border-white/10 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                            aria-label="{{ __('More page actions') }}">
                        <x-lucide-chevron-down class="h-3.5 w-3.5" />
                    </button>
                </div>

                {{-- Safari moves focus to <main> on mousedown, so the focusout close would hide the item before its click. --}}
                <div x-cloak
                     x-show="open"
                     x-on:mousedown.prevent
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 -translate-y-1"
                     x-transition:enter-end="opacity-100 translate-y-0"
                     data-page-menu
                     class="absolute right-0 z-40 mt-1.5 w-64 rounded-menu border border-gray-200 bg-white p-1 shadow-lg dark:border-white/10 dark:bg-gray-900">
                    <a href="{{ $markdownUrl }}" data-page-action="markdown" class="{{ $menuItem }}">
                        <x-lucide-file-code class="size-menu-icon shrink-0 text-gray-500 dark:text-gray-400" />
                        {{ __('View as Markdown') }}
                    </a>
                    @foreach($assistantLinks as [$assistant, $label])
                        <a href="{{ $assistant->promptUrl($assistantPrompt) }}"
                           target="_blank"
                           rel="noopener"
                           data-page-action="{{ $assistant->value }}"
                           class="{{ $menuItem }}">
                            <x-dynamic-component :component="$assistant->icon()" class="size-menu-icon shrink-0 text-gray-500 dark:text-gray-400" />
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </nav>
        </div>

        <h1 @if($page->staleTranslation) lang="en" @endif class="font-display text-[2rem]/[1.2] font-bold tracking-[-0.02em] text-balance text-gray-950 sm:text-[2.25rem]/[1.2] dark:text-white">
            {{ $page->title }}
        </h1>

        @if(filled($page->description))
            <p @if($page->staleTranslation) lang="en" @endif class="mt-3.5 max-w-[38rem] text-[17px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $page->description }}</p>
        @endif

        @if($hasToc)
            {{-- Sticky inside the article column, so it stays reachable until the article ends. --}}
            <nav aria-label="{{ __('On this page') }}"
                 data-docs-toc-bar
                 class="sticky top-[calc(var(--spacing)*14+1px)] z-30 -mx-5 mt-7 border-b border-gray-200/70 bg-white/90 backdrop-blur-md sm:-mx-8 lg:-mx-12 xl:hidden dark:border-white/[0.06] dark:bg-gray-950/90">
                <details x-data
                         x-on:click.outside="$el.open = false"
                         x-on:keydown.escape="if ($el.open) { $el.open = false; $el.querySelector('summary').focus() }"
                         x-on:click="$event.target.closest('a') && ($el.open = false)"
                         x-on:focusout="$el.contains($event.relatedTarget) || ($el.open = false)"
                         class="group">
                    <summary class="flex h-11 cursor-pointer list-none items-center gap-2 px-5 text-[13px] select-none sm:px-8 lg:px-12 [&::-webkit-details-marker]:hidden">
                        <x-lucide-list class="size-4 shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                        <span class="shrink-0 font-medium text-gray-900 dark:text-white">{{ __('On this page') }}</span>
                        <span data-docs-toc-current @if($page->staleTranslation) lang="en" @endif class="min-w-0 truncate text-gray-500 dark:text-gray-400"></span>
                        <x-lucide-chevron-down class="ml-auto size-4 shrink-0 text-gray-500 transition-transform group-open:rotate-180 dark:text-gray-400" aria-hidden="true" />
                    </summary>
                    {{-- Safari moves focus out on mousedown, so the focusout close would hide a link before its click. --}}
                    <div x-on:mousedown.prevent class="docs-scroll absolute inset-x-0 top-full max-h-[60vh] overflow-y-auto border-b border-gray-200 bg-white px-5 py-3 shadow-lg sm:px-8 lg:px-12 dark:border-white/10 dark:bg-gray-950">
                        <ul @if($page->staleTranslation) lang="en" @endif class="space-y-0.5 border-l border-gray-200 text-[13px] dark:border-white/10">
                            @foreach($headings as $heading)
                                <li>
                                    <a href="#{{ $heading['anchor'] }}" class="docs-toc-link -ml-px block border-l border-transparent py-1.5 pl-3.5 transition-colors">
                                        {{ $heading['text'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </details>
            </nav>
        @endif

        <article id="documentation-content" @if($page->staleTranslation) lang="en" @endif data-copy-label="{{ __('cloud::docs.copy_code') }}" class="prose-docs mt-9">
            <x-cloud::docs.agent-index :area="$page->area" :lang="$page->staleTranslation ? app()->getLocale() : null" />
            <x-cloud::markdown-body :html="$body" />
        </article>

        @if($related->isNotEmpty())
            <nav aria-label="{{ __('Related articles') }}" class="mt-14 border-t border-gray-200/80 pt-8 dark:border-white/[0.06]">
                <h2 class="text-micro font-semibold tracking-[0.08em] text-gray-500 uppercase dark:text-gray-400">{{ __('Keep reading') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100 dark:divide-white/[0.05]">
                    @foreach($related as $relatedPage)
                        <li>
                            <a href="{{ DocUrl::page($relatedPage) }}" class="group block py-3">
                                <span class="font-display block text-[14px] font-semibold tracking-tight text-gray-900 transition-colors group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">{{ $relatedPage->title }}</span>
                                <span class="mt-0.5 block text-[13px] leading-relaxed text-gray-500 dark:text-gray-400">{{ $relatedPage->description }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        <div data-docs-end class="mt-12 flex flex-col gap-8 border-t border-gray-200/80 pt-8 dark:border-white/[0.06]">
            {{-- FormData carries the honeypot fields, which ProtectAgainstSpam requires on every post,
                 and _token, because a beacon cannot send the CSRF header. --}}
            <form action="{{ route('docs.feedback', absolute: false) }}"
                  method="post"
                  data-doc-feedback
                  x-data="{
                      step: 'ask',
                      sending: false,
                      counted: false,
                      failure: '',
                      toggleComment() {
                          this.step = this.step === 'comment' ? 'ask' : 'comment';
                          if (this.step === 'comment') {
                              this.$nextTick(() => this.$refs.comment.focus());
                          }
                      },
                      async send(helpful) {
                          const data = new FormData(this.$root);
                          data.set('helpful', helpful ? '1' : '0');
                          this.counted = true;
                          this.sending = true;
                          this.failure = '';
                          try {
                              const response = await fetch(this.$root.action, {
                                  method: 'POST',
                                  body: data,
                                  headers: {
                                      'Accept': 'application/json',
                                      'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
                                  },
                              });
                              if (response.ok) {
                                  this.step = 'sent';
                                  this.$nextTick(() => this.$refs.thanks.focus());
                              } else {
                                  this.failure = response.status === 419 ? @js(__('cloud::docs.feedback.reload')) : @js(__('cloud::docs.feedback.failed'));
                              }
                          } catch {
                              this.counted = false;
                              this.failure = @js(__('cloud::docs.feedback.failed'));
                          }
                          this.sending = false;
                      },
                      leave() {
                          if (this.step !== 'comment' || this.counted) {
                              return;
                          }
                          const data = new FormData(this.$root);
                          data.set('helpful', '0');
                          this.counted = true;
                          this.step = 'sent';
                          navigator.sendBeacon(this.$root.action, data);
                      },
                  }"
                  x-on:submit.prevent="send(false)"
                  x-on:pagehide.window="leave()">
                @csrf
                <x-honeypot />
                <input type="hidden" name="path" value="{{ $page->path }}">
                <input type="hidden" name="locale" value="{{ $page->staleTranslation ? LocalizedUrl::DEFAULT_LOCALE : app()->getLocale() }}">

                <div x-show="step !== 'sent'" role="group" aria-labelledby="doc-feedback-question" class="flex flex-wrap items-center gap-3">
                    <p id="doc-feedback-question" class="text-[13px] font-medium text-gray-700 dark:text-gray-300">{{ __('cloud::docs.feedback.question') }}</p>
                    <div class="flex gap-2">
                        <button type="button"
                                data-feedback-answer="yes"
                                x-on:click="send(true)"
                                x-bind:disabled="sending"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 transition-colors hover:bg-gray-50 hover:text-gray-900 disabled:cursor-default disabled:opacity-60 dark:border-white/10 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white">
                            <x-lucide-thumbs-up class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ __('cloud::docs.feedback.yes') }}
                        </button>
                        <button type="button"
                                data-feedback-answer="no"
                                x-on:click="toggleComment()"
                                x-bind:disabled="sending"
                                x-bind:aria-expanded="step === 'comment'"
                                aria-controls="doc-feedback-comment"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-medium text-gray-600 transition-colors hover:bg-gray-50 hover:text-gray-900 disabled:cursor-default disabled:opacity-60 dark:border-white/10 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white aria-expanded:border-gray-500 aria-expanded:bg-gray-100 aria-expanded:text-gray-900 dark:aria-expanded:border-white/30 dark:aria-expanded:bg-white/10 dark:aria-expanded:text-white">
                            <x-lucide-thumbs-down class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ __('cloud::docs.feedback.no') }}
                        </button>
                    </div>
                </div>

                <p data-feedback-thanks x-ref="thanks" tabindex="-1" hidden x-bind:hidden="step !== 'sent'"
                   class="text-[13px] font-medium text-gray-700 outline-none dark:text-gray-300">{{ __('cloud::docs.feedback.thanks') }}</p>
                <p role="status" data-feedback-status class="text-[13px] text-red-600 dark:text-red-400" x-bind:class="failure && 'mt-2'" x-text="failure"></p>

                <div id="doc-feedback-comment" hidden x-bind:hidden="step !== 'comment'" class="mt-4 max-w-[38rem]">
                    <label for="doc-feedback-comment-input" class="block text-[13px] font-medium text-gray-700 dark:text-gray-300">
                        {{ __('cloud::docs.feedback.comment_label') }}
                    </label>
                    <p id="doc-feedback-comment-hint" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ __('cloud::docs.feedback.comment_hint') }}</p>
                    <textarea id="doc-feedback-comment-input"
                              name="comment"
                              x-ref="comment"
                              rows="3"
                              maxlength="500"
                              aria-describedby="doc-feedback-comment-hint"
                              class="mt-2 block w-full resize-none rounded-lg border border-gray-200 bg-white px-3 py-2 text-[13px] text-gray-900 outline-none transition-colors focus:border-primary focus:ring-2 focus:ring-primary/20 dark:border-white/[0.08] dark:bg-white/[0.03] dark:text-white"></textarea>
                    <button type="submit"
                            data-feedback-send
                            x-bind:disabled="sending"
                            class="mt-2 inline-flex cursor-pointer items-center rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-white transition-opacity hover:opacity-90 disabled:cursor-default disabled:opacity-60">
                        {{ __('cloud::docs.feedback.send') }}
                    </button>
                </div>
            </form>

            @if($previous || $next)
                <nav aria-label="{{ __('Article pagination') }}" class="grid gap-3 sm:grid-cols-2">
                    @if($previous)
                        <a href="{{ DocUrl::page($previous) }}"
                           class="group rounded-xl border border-gray-200/80 p-4 transition-colors hover:border-gray-300 dark:border-white/[0.06] dark:hover:border-white/15">
                            <span class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <x-lucide-arrow-left class="h-3.5 w-3.5 transition-transform group-hover:-translate-x-0.5" />
                                {{ __('Previous') }}
                            </span>
                            <span class="font-display mt-1 block text-[13px] font-semibold tracking-tight text-gray-900 dark:text-white">{{ $previous->title }}</span>
                        </a>
                    @endif

                    @if($next)
                        <a href="{{ DocUrl::page($next) }}"
                           class="group rounded-xl border border-gray-200/80 p-4 text-right transition-colors hover:border-gray-300 sm:col-start-2 dark:border-white/[0.06] dark:hover:border-white/15">
                            <span class="flex items-center justify-end gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('Next') }}
                                <x-lucide-arrow-right class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5" />
                            </span>
                            <span class="font-display mt-1 block text-[13px] font-semibold tracking-tight text-gray-900 dark:text-white">{{ $next->title }}</span>
                        </a>
                    @endif
                </nav>
            @endif

            <div data-docs-end-links class="flex flex-wrap items-center gap-x-6 gap-y-2 text-[13px]">
                <a href="https://github.com/Relaticle/relaticle/edit/main/packages/Documentation/resources/content/{{ $page->path }}.md"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="{{ $endLink }}">
                    <x-ri-github-fill class="h-4 w-4" />
                    {{ __('Edit this page on GitHub') }}
                </a>
                <a href="{{ route('discord') }}"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="{{ $endLink }}">
                    <x-ri-discord-fill class="h-4 w-4" />
                    {{ __('Ask a question in Discord') }}
                </a>
                @if($page->updated)
                    <p class="text-xs text-gray-500 sm:ml-auto dark:text-gray-400">
                        {{ __('Updated :date', ['date' => $page->updated->isoFormat('LL')]) }}
                    </p>
                @endif
            </div>
        </div>
    </div>
    </div>

    {{-- Rendered even without headings so the content column sits at the same
         x-position on every page. --}}
    <aside class="hidden w-56 shrink-0 xl:block">
        @if($hasToc)
            {{-- The header row plus main's top padding, so the list does not move when it starts to stick. --}}
            <nav aria-label="{{ __('On this page') }}" class="docs-scroll sticky top-[calc(var(--spacing)*26+1px)] max-h-[calc(100vh-var(--spacing)*30-1px)] overflow-y-auto text-[13px]">
                <h2 class="text-micro font-semibold tracking-[0.08em] text-gray-500 uppercase dark:text-gray-400">{{ __('On this page') }}</h2>
                <ul id="docs-toc" @if($page->staleTranslation) lang="en" @endif class="mt-3 space-y-0.5 border-l border-gray-200 dark:border-white/10">
                    @foreach($headings as $heading)
                        <li>
                            <a href="#{{ $heading['anchor'] }}" class="docs-toc-link -ml-px block border-l border-transparent py-1 pl-3.5 transition-colors">
                                {{ $heading['text'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </aside>
</div>
