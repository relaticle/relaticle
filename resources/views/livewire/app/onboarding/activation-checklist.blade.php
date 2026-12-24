{{-- Lives in the panel's sidebar footer, not on a page, so it follows the user
     into People or Opportunities instead of only existing on Home. --}}
<div>
    @if($this->visible)
        @php
            $steps = $this->steps;
            $total = count($steps);
            $completed = $this->completedCount;
        @endphp

        <div
            x-data="activationChecklist()"
            @if ($this->emailSyncProgress !== null) wire:poll.30s.visible="refreshEmailSyncProgress" @endif
            class="mb-2 border-b border-gray-200/60 px-2 pb-2 max-sm:mb-0 max-sm:flex max-sm:flex-col-reverse max-sm:border-0 max-sm:p-0 dark:border-white/10"
        >
            {{-- Leave room for the sidebar header, search, a navigation row and the footer on short screens.
                 On a phone the card opens in Home's flow, under its own row. --}}
            <div
                x-show="open"
                x-cloak
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-on:keydown.escape.window="close()"
                class="mx-auto mb-2 max-h-[min(33dvh,100dvh-16rem)] max-w-80 overflow-y-auto rounded-xl popover-surface p-3 max-sm:mt-2 max-sm:mb-0 max-sm:max-h-none max-sm:w-full max-sm:max-w-none max-sm:shadow-none"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 self-center">
                        <h2 class="text-sm font-semibold text-gray-950 dark:text-white">
                            {{ __('filament/pages/dashboard.activation.heading') }}
                        </h2>
                    </div>

                    {{-- max-sm:size-11 is 44px, the smallest target a fingertip hits reliably. The icons stay 16px. --}}
                    <div class="relative flex flex-shrink-0 items-center gap-0.5">
                        <button
                            type="button"
                            x-on:click="menu = ! menu"
                            x-on:click.outside="menu = false"
                            :aria-expanded="menu ? 'true' : 'false'"
                            aria-label="{{ __('filament/pages/dashboard.activation.more_actions') }}"
                            class="rounded-lg p-1.5 text-gray-400 transition max-sm:flex max-sm:size-11 max-sm:items-center max-sm:justify-center hover:bg-gray-100 hover:text-gray-700 [@media(hover:hover)]:aria-expanded:bg-gray-100 [@media(hover:hover)]:aria-expanded:text-gray-700 dark:hover:bg-white/5 dark:hover:text-gray-200 dark:[@media(hover:hover)]:aria-expanded:bg-white/5 dark:[@media(hover:hover)]:aria-expanded:text-gray-200"
                        >
                            <x-lucide-ellipsis class="h-4 w-4" />
                        </button>

                        <button
                            type="button"
                            x-on:click="close()"
                            aria-label="{{ __('filament/pages/dashboard.activation.collapse') }}"
                            class="rounded-lg p-1.5 text-gray-400 transition max-sm:flex max-sm:size-11 max-sm:items-center max-sm:justify-center hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/5 dark:hover:text-gray-200"
                        >
                            <x-lucide-arrow-down-left class="h-4 w-4" />
                        </button>

                        <div
                            x-show="menu"
                            x-cloak
                            x-transition.opacity.duration.100ms
                            class="absolute right-0 top-full z-30 mt-1 w-max rounded-menu popover-surface py-1"
                        >
                            <button
                                type="button"
                                wire:click="dismiss"
                                class="flex w-full items-center gap-2 px-3 py-2 max-sm:min-h-11 max-sm:text-base text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5"
                            >
                                <x-lucide-circle-check class="h-4 w-4 flex-shrink-0 text-gray-400" />
                                <span>{{ __('filament/pages/dashboard.activation.dismiss') }}</span>
                            </button>

                            @if($this->canRemoveSampleData)
                                <button
                                    type="button"
                                    wire:click="removeSampleData"
                                    wire:confirm="{{ __('filament/pages/dashboard.activation.remove_sample_data_confirm') }}"
                                    class="flex w-full items-center gap-2 px-3 py-2 max-sm:min-h-11 max-sm:text-base text-sm text-gray-700 transition hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5"
                                >
                                    <x-lucide-trash class="h-4 w-4 flex-shrink-0 text-gray-400" />
                                    <span>{{ __('filament/pages/dashboard.activation.remove_sample_data') }}</span>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>

                <p class="text-xs text-gray-500 dark:text-gray-400">
                    <span>{{ __('filament/pages/dashboard.activation.progress', ['completed' => $completed, 'total' => $total]) }}</span>
                    <span class="px-1 text-gray-300 dark:text-gray-600">|</span>
                    <span>{{ __('filament/pages/dashboard.activation.encouragement') }}</span>
                </p>

                {{-- One segment per step: the progress reads at a glance without
                     the user parsing "1 of 4". --}}
                <div class="mt-2.5 flex gap-1" role="presentation">
                    @foreach($steps as $step)
                        <span @class([
                            'h-1 flex-1 rounded-full',
                            'bg-primary-600 dark:bg-primary-500' => $step->complete,
                            'bg-gray-200 dark:bg-white/10' => ! $step->complete,
                        ])></span>
                    @endforeach
                </div>

                @if($this->hasSampleData)
                    <p class="mt-2.5 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('filament/pages/dashboard.activation.sample_data') }}
                    </p>
                @endif

                <ul class="mt-1.5 -mx-1.5">
                    @foreach($steps as $step)
                        @php
                            $rowClasses = 'group flex w-full items-center gap-2.5 rounded-lg px-1.5 py-1.5 max-sm:min-h-12 text-left transition hover:bg-gray-50 dark:hover:bg-white/5';
                            $emailSyncing = $step->key === \App\Enums\ActivationStep::SyncEmail->value
                                && $this->emailSyncProgress !== null;
                            $syncPercent = $emailSyncing && $this->emailSyncProgress['showsPercent']
                                ? $this->emailSyncProgress['percent']
                                : null;
                        @endphp

                        <li data-testid="activation-step" data-step="{{ $step->key }}" data-complete="{{ $step->complete ? 'true' : 'false' }}">
                            @if ($emailSyncing)
                                <div
                                    data-testid="activation-email-sync-progress"
                                    class="{{ $rowClasses }}"
                                    aria-busy="true"
                                    aria-live="polite"
                                    aria-label="{{ __('filament/pages/dashboard.activation.steps.sync_email.syncing') }}"
                                >
                                    @include('livewire.app.onboarding.partials.step-body-syncing', ['syncPercent' => $syncPercent])
                                </div>
                            @elseif($step->url !== null)
                                <a href="{{ $step->url }}" class="{{ $rowClasses }}">
                                    @include('livewire.app.onboarding.partials.step-body', ['step' => $step])
                                </a>
                            @else
                                {{-- No transcript to open yet. The chat page reads `?prompt=`
                                     and seeds its composer, which works from any page in the
                                     panel; the dashboard-only compose event did not. --}}
                                <a
                                    href="{{ \App\Filament\Pages\ChatConversation::getUrl(['prompt' => $step->prompt]) }}"
                                    class="{{ $rowClasses }}"
                                >
                                    @include('livewire.app.onboarding.partials.step-body', ['step' => $step])
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            <button
                type="button"
                x-on:click="toggle()"
                :aria-expanded="open ? 'true' : 'false'"
                class="mx-auto flex items-center gap-2 rounded-full border border-gray-200 bg-white px-4 py-1.5 text-sm max-sm:min-h-12 max-sm:w-full max-sm:justify-between max-sm:rounded-xl max-sm:text-base max-sm:shadow-none text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/5"
            >
                <span class="font-medium">{{ __('filament/pages/dashboard.activation.heading') }}</span>
                <span class="text-gray-500 dark:text-gray-400">{{ $completed }}/{{ $total }}</span>
            </button>
        </div>
    @endif

    @script
    <script>
        Alpine.data('activationChecklist', () => ({
            // Open until the user closes it themselves, then it stays closed.
            // It is a panel, not a popover: clicking elsewhere in the app does
            // not dismiss it, because a checklist that vanishes on the first
            // stray click is one the user cannot read while they work.
            // localStorage, not $persist: Filament does not bundle that plugin.
            open: true,
            menu: false,

            init() {
                const stored = this.read();

                // 40rem is the max-sm: breakpoint. Below it the card sits above the meetings and tasks on Home, so a
                // phone starts with it closed.
                this.open = stored ?? ! window.phoneScreen.matches;
            },

            read() {
                try {
                    const raw = localStorage.getItem('activation-checklist:open');

                    return raw === null ? null : raw === 'true';
                } catch (_) {
                    return null;
                }
            },

            write(value) {
                try {
                    localStorage.setItem('activation-checklist:open', value ? 'true' : 'false');
                } catch (_) { /* private mode, fall back to per-page state */ }
            },

            toggle() {
                this.open = ! this.open;
                this.menu = false;
                this.write(this.open);
            },

            close() {
                if (! this.open) return;

                this.open = false;
                this.menu = false;
                this.write(false);
            },
        }));
    </script>
    @endscript
</div>
