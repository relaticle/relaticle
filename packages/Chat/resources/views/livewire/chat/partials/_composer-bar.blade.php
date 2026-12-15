{{-- Shared input bar for every composer surface (full-page chat, side panel,
     dashboard). Renders the rounded container, the TipTap mount, and the
     controls row (attachment on the lead side, char counter, model picker,
     mic and send/stop on the trailing side). The caller owns the surrounding
     `x-data="chatEditor(...)"` wrapper (and its `x-on:*` listeners +
     `data-chat-context`): this partial only needs `text`, `isStreaming`,
     `rateLimit`/`submitting` etc. to already be reachable up the Alpine scope
     chain, exactly as the editor mount below relies on `x-ref="editor"`
     resolving to that same wrapper's scope.

     $showStopButton (bool, default true): dashboard has no streaming
     concept: it navigates to the conversation page instead, so it passes
     false and the send button never hides behind a stop control.
     $sendDisabled (string, required): the Alpine boolean expression fed
     to the send button's :disabled through an escaped echo. Blade escaping
     round-trips safely here: the browser decodes `&gt;` back to `>` when it
     reads the attribute, so Alpine still gets the original expression.
     $voiceAvailable (bool, resolved below): whether to render the mic at all.
     Resolved here rather than passed in, so every surface including the
     dashboard gets the same gate without having to remember it. --}}
@php
    $showStopButton ??= true;
    $voiceAvailable = app(\Relaticle\Chat\Services\ModelRegistry::class)->voiceInputAvailable();
    $streaming = $showStopButton ? 'isStreaming' : 'false';
    $composerEmpty = $voiceAvailable ? '(text.trim().length === 0 && !pendingAttachment)' : 'false';
    $micShown = "!{$streaming} || recording || transcribing";
@endphp

<div
    data-chat-composer
    class="relative rounded-chat-bubble border border-[var(--surface-input-border)] bg-white shadow-xs transition-colors duration-150 focus-within:border-gray-300 dark:bg-gray-900 dark:focus-within:border-white/20"
>
    {{-- wire:ignore: TipTap mounts into this node imperatively; without it
         Livewire's morphdom wipes the editor on every chat-interface re-render
         (e.g. after the first message), leaving an empty, unusable composer. --}}
    <div x-ref="editor" class="relative" wire:ignore></div>

    <div class="flex items-center gap-2 px-3 pb-2">
        <div class="flex items-center gap-1.5">
            @php $attachTexts = [
                'wrongType' => __('Attach a CSV, TXT or MD file.'),
                'tooLarge' => __('Files up to 10 MB.'),
                'failed' => __('Could not upload that file. Try again.'),
            ]; @endphp
            <div
                x-data="chatAttachment({
                    uploadUrl: @js(route('chat.attachments.store')),
                    deleteUrlTemplate: @js(route('chat.attachments.destroy', ['attachment' => '__ID__'])),
                    context: @js($context ?? 'conversation'),
                    maxBytes: @js(\Relaticle\Chat\Actions\StoreChatAttachment::MAX_KILOBYTES * 1024),
                    texts: @js($attachTexts),
                })"
                data-chat-attachment
                class="contents"
            >
                <input type="file" x-ref="fileInput" accept=".csv,.txt,.md,text/csv,text/plain,text/markdown" class="sr-only" tabindex="-1" aria-hidden="true" x-on:change="onFileChosen($event)" data-chat-attachment-input>

                <button
                    type="button"
                    x-on:click="pick()"
                    :disabled="uploading"
                    :aria-busy="uploading"
                    aria-label="{{ __('Attach a CSV, TXT or MD file') }}"
                    title="{{ __('Attach a CSV, TXT or MD file') }}"
                    class="chat-composer-button text-gray-500 hover:bg-[var(--surface-control-hover-bg)] hover:text-gray-900 disabled:cursor-progress dark:text-gray-400 dark:hover:text-white"
                >
                    <x-lucide-paperclip x-show="!uploading" class="h-4 w-4" aria-hidden="true" />
                    <x-lucide-refresh-cw x-show="uploading" x-cloak class="h-4 w-4 motion-safe:animate-spin" aria-hidden="true" />
                </button>

                <div
                    x-show="attachment"
                    x-cloak
                    data-chat-attachment-chip
                    class="chat-chip absolute bottom-full start-0 mb-2"
                >
                    <x-lucide-paperclip aria-hidden="true" />
                    <span class="chat-chip-label" x-text="attachment?.name"></span>
                    <span x-show="attachment?.kind !== 'text'" class="shrink-0 text-gray-500 dark:text-gray-400" x-text="attachment ? (attachment.row_count === 1 ? @js(__(':count row', ['count' => 1])) : @js(__(':count rows')).replace(':count', attachment.row_count)) : ''"></span>
                    <button type="button" x-on:click="remove()" class="chat-icon-button -my-2 -me-1.5 size-8 rounded-full [&>svg]:size-3" aria-label="{{ __('Remove attachment') }}" data-chat-attachment-remove>
                        <x-lucide-x class="h-3 w-3" aria-hidden="true" />
                    </button>
                </div>

                <x-chat::notice tone="error" :icon="false" x-show="attachError" x-cloak role="alert" class="absolute bottom-full end-0 mb-2 items-center py-1 pe-1">
                    <span x-text="attachError"></span>
                    <button type="button" x-on:click="attachError = null" class="chat-icon-button text-current hover:text-current" aria-label="{{ __('Dismiss') }}">
                        <x-lucide-x aria-hidden="true" />
                    </button>
                </x-chat::notice>
            </div>
        </div>

        <div class="ms-auto flex items-center gap-1.5">
            <span
                x-show="text.length > 4000"
                x-cloak
                x-text="`${text.length.toLocaleString()} / 5,000`"
                :class="{
                    'text-gray-500 dark:text-gray-400': text.length <= 4900,
                    'text-amber-600 dark:text-amber-400': text.length > 4900 && text.length <= 5000,
                    'text-red-600 dark:text-red-400': text.length > 5000,
                }"
                class="text-[length:var(--text-micro)]"
                aria-live="polite"
            ></span>

            @include('chat::livewire.chat.partials._model-picker')

            {{-- Push-to-talk dictation. Hidden entirely, not disabled, when the
                 feature is off or the transcription provider has no key: a
                 self-hosted install without one must not see a button that
                 500s. type="button" is load-bearing: this sits inside the
                 composer's <form>, and a typeless button would submit it.
                 The mic holds the primary slot while the composer is empty and
                 steps aside for send, as a secondary button, once there is
                 something to send. --}}
            <div
                @if ($voiceAvailable)
                    x-data="voiceRecorder({
                        transcribeUrl: @js(route('chat.transcribe')),
                        unsupportedText: @js(__('Voice input is not supported in this browser.')),
                        deniedText: @js(__('Microphone access was blocked. Allow it in your browser settings.')),
                        failedText: @js(__('Could not transcribe that recording. Try again.')),
                        silentText: @js(__('No speech was detected.')),
                    })"
                @else
                    x-data="{ recording: false, transcribing: false }"
                @endif
                class="contents"
            >
                @if ($voiceAvailable)
                    {{-- Elapsed readout: the 2-minute auto-stop must not arrive
                         unannounced. tabular-nums keeps the tick from jittering. --}}
                    <span
                        x-show="recording"
                        x-cloak
                        x-text="recordingElapsed()"
                        class="text-[length:var(--text-micro)] font-medium tabular-nums text-red-600 dark:text-red-400"
                        aria-hidden="true"
                    ></span>
                    <button
                        type="button"
                        x-show="{{ $micShown }}"
                        x-on:click="toggleRecording()"
                        :disabled="transcribing"
                        :aria-pressed="recording"
                        :aria-label="recording ? @js(__('Stop recording')) : @js(__('Start voice input'))"
                        :title="recording ? @js(__('Stop recording')) : @js(__('Start voice input'))"
                        class="chat-composer-button disabled:cursor-progress"
                        :aria-busy="transcribing"
                        :class="recording
                            ? 'bg-red-100 text-red-600 hover:bg-red-200 dark:bg-red-500/20 dark:text-red-400 dark:hover:bg-red-500/30'
                            : ({{ $composerEmpty }}
                                ? 'bg-primary-600 text-white hover:bg-primary-700'
                                : 'text-gray-500 hover:bg-[var(--surface-control-hover-bg)] hover:text-gray-900 dark:text-gray-400 dark:hover:text-white')"
                    >
                        <span x-show="!transcribing" :class="recording ? 'motion-safe:animate-pulse' : ''">
                            <x-lucide-mic class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <x-lucide-refresh-cw x-show="transcribing" x-cloak class="h-4 w-4 motion-safe:animate-spin" aria-hidden="true" />
                    </button>

                    {{-- Floated above the bar so a failure never reflows the
                         composer. Absolute against the rounded container's
                         `relative`, opposite the attachment error's own edge. --}}
                    <x-chat::notice tone="error" :icon="false" x-show="voiceError" x-cloak role="alert" class="absolute bottom-full start-0 mb-2 items-center py-1 pe-1">
                        <span x-text="voiceError"></span>
                        <x-chat::icon-button x-on:click="voiceError = null" class="text-current hover:text-current" :label="__('Dismiss')">
                            <x-lucide-x aria-hidden="true" />
                        </x-chat::icon-button>
                    </x-chat::notice>
                @endif

                {{-- The slot's width and the button's scale share one duration and
                     easing, so the growing circle exactly fills the opening slot. --}}
                <div
                    x-show="!{{ $streaming }}"
                    @if ($voiceAvailable || $showStopButton) x-cloak @endif
                    class="flex shrink-0 justify-end transition-[width,margin] duration-200 ease-out motion-reduce:transition-none"
                    :class="{{ $composerEmpty }} ? 'invisible -ms-1.5 w-0' : 'w-7 max-sm:w-10'"
                >
                    <button
                        type="submit"
                        class="chat-composer-button origin-right bg-primary-600 text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:bg-gray-200 disabled:text-gray-400 dark:disabled:bg-gray-700 dark:disabled:text-gray-500"
                        :class="{{ $composerEmpty }} ? 'scale-0 opacity-0' : 'scale-100 opacity-100 transition duration-200 ease-out motion-reduce:transition-none'"
                        :disabled="({{ $sendDisabled }}) || recording || transcribing"
                        aria-label="{{ __('Send message') }}"
                    >
                        <x-lucide-arrow-up class="h-4 w-4" />
                    </button>
                </div>
            </div>

            @if ($showStopButton)
                <button
                    x-show="isStreaming"
                    x-cloak
                    type="button"
                    x-on:click="cancelStream()"
                    class="chat-composer-button bg-gray-900 text-white hover:bg-gray-700 dark:bg-gray-200 dark:text-gray-900 dark:hover:bg-gray-300"
                    aria-label="{{ __('Stop generation') }}"
                >
                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <rect x="6" y="6" width="12" height="12" rx="2"/>
                    </svg>
                </button>
            @endif
        </div>
    </div>
</div>
