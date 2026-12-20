@use('Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\Variable')

@php
    $state = $authority['state'];
    $terms = $authority['terms'];
    $approval = $authority['approval'];
    $zone = auth()->user()->effectiveTimezone();
    $when = static fn ($time): string => $time->setTimezone($zone)->translatedFormat('j M Y, H:i');
    $box = 'divide-y divide-gray-100 rounded-2xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300';
    $row = 'flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-2';
    $positions = $terms ? array_column($terms->steps, 'position', 'id') : [];
    $revocable = $approval && ! $approval['revoked_at'] && $authority['canActivate'];
    $activatable = $authority['canActivate'] && $authority['unavailable'] !== 'integration' && ($state !== 'active' || $authority['unreviewed']);
    $named = static fn (string $path): string => Variable::describe($path, ($variables[$path] ?? null)?->label, $positions[explode('.', $path)[1]] ?? null);
@endphp

<h2 id="authority-heading" class="mt-6 mb-1 text-base font-semibold">{{ __('sequences::authority.heading') }}</h2>
<section data-authority="{{ $state }}" aria-labelledby="authority-heading" wire:key="authority-{{ $state }}-{{ $approval['id'] ?? 'none' }}-{{ count($authority['earlier']) }}"
    x-data="{ confirming: null }"
    x-on:focusin="if ($event.target.matches('button, a')) { $event.target.style.scrollMarginTop = $refs.header.getBoundingClientRect().bottom + 8 + 'px'; $event.target.style.scrollMarginBottom = '6rem'; $event.target.scrollIntoView({ block: 'nearest' }) }">
    @if ($terms === null)
        <p class="flex items-start gap-2 rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-white/10 dark:bg-white/5">
            <x-filament::icon :icon="$state === 'tasks' && ! $authority['earlier'] ? 'lucide-square-check' : 'lucide-shield-alert'" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            {{ __('sequences::authority.'.match (true) { $state !== 'tasks' => 'publish_first', (bool) $authority['earlier'] => 'tasks_now', default => 'tasks_only' }) }}
        </p>
    @else
        <p class="mb-4 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.difference') }}</p>
        <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-white/10 dark:bg-white/5">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                <p role="status" class="flex min-w-0 flex-1 basis-56 items-start gap-2 font-medium text-gray-950 dark:text-white">
                    <x-filament::icon :icon="$state === 'active' ? 'lucide-shield-check' : 'lucide-shield-alert'"
                        @class(['mt-0.5 size-4 shrink-0', 'text-emerald-600 dark:text-emerald-400' => $state === 'active', 'text-amber-800 dark:text-amber-300' => $state !== 'active']) />
                    <span>{{ match ($state) {
                        'inactive' => __('sequences::authority.state_inactive'),
                        'off' => __('sequences::authority.state_off'),
                        'revoked' => __('sequences::authority.'.(filled($approval['revoked_by']) ? 'state_revoked' : 'state_revoked_unnamed'), ['name' => $approval['revoked_by'], 'time' => $when($approval['revoked_at'])]),
                        'lapsed' => __('sequences::authority.state_lapsed', ['name' => $approval['by']]),
                        default => __('sequences::authority.state_'.$state, ['name' => $approval['by'], 'time' => $when($approval['at'])]),
                    } }}</span>
                </p>
                @if ($revocable || $activatable)
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($revocable)
                            <x-filament::button size="sm" color="gray" data-revoke-plan x-bind:aria-expanded="confirming === 'plan'"
                                x-on:click="confirming = 'plan'; $nextTick(() => $refs.confirmPlan.querySelector('button').focus())">
                                {{ __('sequences::authority.revoke') }}
                            </x-filament::button>
                        @endif
                        @if ($activatable)
                            <x-filament::button size="sm" icon="lucide-shield-check" data-activate wire:click="activate('{{ $authority['digest'] }}')" wire:loading.attr="disabled">
                                {{ __('sequences::authority.activate', ['number' => $terms->version['number']]) }}
                            </x-filament::button>
                        @endif
                    </div>
                @endif
            </div>
            @error('authority')<p role="alert" class="mt-2 font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
            @if ($state === 'active' && $authority['unreviewed'])
                <p data-unreviewed-note class="mt-1 text-xs text-amber-800 dark:text-amber-300">{{ __('sequences::authority.review_again') }}</p>
            @endif
            @if (! $authority['canActivate'] && $authority['unavailable'] !== 'integration' && ($state !== 'active' || $authority['unreviewed']))
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.who_activates', ['names' => implode(', ', $authority['activators'])]) }}</p>
            @endif
            @if ($revocable)
                <div hidden x-bind:hidden="confirming !== 'plan'" x-ref="confirmPlan" class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 dark:border-white/10"
                    x-on:keydown.escape.stop.prevent="confirming = null; $nextTick(() => $root.querySelector('[data-revoke-plan]').focus())">
                    <p class="min-w-0 flex-1 basis-56 text-xs">{{ __('sequences::authority.revoke_plan_hint') }}</p>
                    <x-filament::button size="sm" color="danger" data-confirm-revoke-plan wire:click="revokePlan('{{ $approval['id'] }}')" wire:loading.attr="disabled">
                        {{ __('sequences::authority.revoke_plan') }}
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" x-on:click="confirming = null; $nextTick(() => $root.querySelector('[data-revoke-plan]').focus())">
                        {{ __('sequences::authority.cancel') }}
                    </x-filament::button>
                </div>
            @endif
        </div>
        @if ($authority['unavailable'])
            <div role="status" class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                <p class="min-w-0 flex-1 basis-56">{{ __('sequences::authority.'.($authority['unavailable'] === 'mailbox' ? 'no_mailbox' : 'no_integration')) }}</p>
                @if ($authority['unavailable'] === 'mailbox')
                    <x-filament::button tag="a" size="sm" color="gray" icon="lucide-mail-plus" data-connect-mailbox :href="EmailAccountsPage::getUrl()">
                        {{ __('sequences::authority.connect') }}
                    </x-filament::button>
                @else
                    <x-filament::button size="sm" color="gray" data-open-editor x-on:click="tab = 'steps'">{{ __('sequences::authority.to_editor') }}</x-filament::button>
                @endif
            </div>
        @endif
        <h3 class="mt-4 font-medium">{{ __('sequences::authority.terms', ['number' => $terms->version['number']]) }}</h3>
        <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.terms_hint') }}</p>
        <div data-terms class="{{ $box }}">
            @foreach ($terms->steps as $step)
                <div data-term-step="{{ $step['position'] }}" class="px-4 py-3">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <x-filament::icon :icon="Step::ICONS[$step['kind']]" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                        <span class="font-medium text-gray-950 dark:text-white">{{ __('sequences::editor.step', ['number' => $step['position']]) }} · {{ Step::describe($step['kind'], $step['mode']) }}</span>
                        <span @class(['rounded-md px-2 py-0.5 text-xs font-medium', 'bg-gray-100 dark:bg-white/10' => $step['mode'] === 'reminder', 'bg-amber-100 text-amber-900 dark:bg-amber-500/15 dark:text-amber-200' => $step['mode'] !== 'reminder'])>{{ __('sequences::authority.mode_'.(Step::writesRecord($step['kind']) ? 'record' : $step['mode'])) }}</span>
                        <span class="ms-auto text-xs">{{ $step['wait'] ? __('sequences::editor.wait').' '.$step['wait'].' '.__('sequences::editor.'.$step['unit']) : __('sequences::authority.timing_start') }}</span>
                    </p>
                    @isset($step['subject'])
                        <dl class="mt-2 space-y-2 rounded-lg border border-gray-200 p-3 text-gray-950 dark:border-white/10 dark:text-white">
                            <div>
                                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.subject') }}</dt>
                                <dd class="font-medium wrap-anywhere">{{ $step['subject'] }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.message') }}</dt>
                                <dd class="sequence-text wrap-anywhere">{!! $step['body'] !!}</dd>
                            </div>
                            @if ($used = array_unique(array_column(Variable::tokens($step['subject'].' '.$step['body']), 'path')))
                                <div data-term-variables>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.variables') }}</dt>
                                    <dd class="wrap-anywhere">{{ implode(', ', array_map($named, $used)) }}</dd>
                                </div>
                            @endif
                        </dl>
                    @endisset
                    @if ($step['kind'] === 'note')
                        <dl data-term-note class="mt-2 space-y-2 rounded-lg border border-gray-200 p-3 text-gray-950 dark:border-white/10 dark:text-white">
                            <div>
                                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.terms_note') }}</dt>
                                <dd class="font-medium wrap-anywhere">{{ $step['title'] }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.note_body') }}</dt>
                                <dd class="sequence-text wrap-anywhere">{!! $step['body'] !!}</dd>
                            </div>
                            @if ($used = array_unique(array_column(Variable::tokens($step['body']), 'path')))
                                <div data-term-variables>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.variables') }}</dt>
                                    <dd class="wrap-anywhere">{{ implode(', ', array_map($named, $used)) }}</dd>
                                </div>
                            @endif
                        </dl>
                    @elseif ($step['kind'] === 'update')
                        <dl data-term-changes class="mt-2 rounded-lg border border-gray-200 p-3 text-gray-950 dark:border-white/10 dark:text-white">
                            <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.terms_change_'.$step['entity']) }}</dt>
                            @foreach ($authority['writes'][$step['id']] ?? [] as $write)
                                <dd data-term-change="{{ $write['key'] }}" class="mt-1 flex flex-wrap items-baseline gap-x-2 wrap-anywhere">
                                    <span class="text-gray-600 dark:text-gray-300">{{ $write['label'] }}</span>
                                    <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0 self-center text-gray-400" />
                                    <span class="font-medium">{{ $write['text'] ?? __('sequences::record.cleared') }}</span>
                                </dd>
                            @endforeach
                        </dl>
                    @endif
                </div>
            @endforeach
            <div class="{{ $row }}">
                <span>{{ __('sequences::editor.schedule') }}</span>
                <span class="text-end text-gray-950 dark:text-white">{{ collect($terms->schedule['days'])->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $terms->schedule['starts_at'] }} – {{ $terms->schedule['ends_at'] }} · {{ str_replace('_', ' ', $terms->schedule['timezone']) }}</span>
            </div>
            <div class="{{ $row }}">
                <span>{{ __('sequences::editor.exits') }}</span>
                <span class="text-end text-gray-950 dark:text-white">{{ collect([
                    $terms->exits['reply'] ? __('sequences::editor.exit_reply') : null,
                    $terms->exits['meeting'] ? __('sequences::editor.exit_meeting') : null,
                    ...array_map(fn (string $id): string => __('sequences::editor.exit_stage').': '.($stages[$id] ?? $id), $terms->exits['stages']),
                ])->filter()->join(' · ') ?: __('sequences::editor.exit_none') }}</span>
            </div>
            <div class="{{ $row }}">
                <span>{{ __('sequences::authority.audience') }}</span>
                <span class="text-end text-gray-950 dark:text-white">{{ __('sequences::authority.'.($terms->acceptsStarts ? 'accepts_on' : 'accepts_off')) }}</span>
            </div>
            <div data-senders class="px-4 py-3" @if (! $authority['sendsMail']) hidden @endif>
                <p class="font-medium text-gray-950 dark:text-white">{{ __('sequences::authority.senders') }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.senders_hint') }}</p>
                <ul class="mt-2 divide-y divide-gray-100 dark:divide-white/10">
                    @foreach ($authority['senders'] as $sender)
                        <li data-sender="{{ $sender['mailbox_id'] }}" wire:key="sender-{{ $sender['mailbox_id'] }}-{{ $sender['user_id'] }}-{{ $sender['consent'] }}" class="py-2">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <span class="min-w-0 flex-1 basis-56">
                                    <span class="block truncate font-medium text-gray-950 dark:text-white">{{ $sender['name'] }}</span>
                                    @if ($sender['address'])
                                        <span class="block truncate text-xs">{{ $sender['address'] }}</span>
                                    @endif
                                    @if (! $sender['current'])
                                        <span data-not-current class="block text-xs">{{ __('sequences::authority.not_current') }}</span>
                                    @elseif (! $sender['reviewed'])
                                        <span data-unreviewed class="block text-xs text-amber-800 dark:text-amber-300">{{ __('sequences::authority.unreviewed') }}</span>
                                    @endif
                                </span>
                                <span @class(['flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium', 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300' => $sender['consent'] === 'given', 'bg-gray-100 dark:bg-white/10' => $sender['consent'] !== 'given'])>
                                    <x-filament::icon :icon="$sender['consent'] === 'given' ? 'lucide-check' : 'lucide-circle-slash'" class="size-3 shrink-0" />
                                    {{ __('sequences::authority.'.($sender['consent'] === 'given' ? 'allowed' : 'not_allowed')) }}
                                </span>
                                @if ($sender['consent'] !== 'given' && $sender['own'])
                                    <x-filament::button size="sm" color="gray" data-consent="{{ $sender['mailbox_id'] }}" wire:click="consent('{{ $sender['mailbox_id'] }}')" wire:loading.attr="disabled">
                                        {{ __('sequences::authority.allow') }}
                                    </x-filament::button>
                                @elseif ($sender['consent'] !== 'given')
                                    <span class="text-xs">{{ __('sequences::authority.only_owner', ['name' => $sender['name']]) }}</span>
                                @elseif ($sender['canRevoke'])
                                    <x-filament::button size="sm" color="gray" data-revoke-consent x-bind:aria-expanded="confirming === '{{ $sender['consent_id'] }}'"
                                        x-on:click="confirming = '{{ $sender['consent_id'] }}'; $nextTick(() => $el.closest('[data-sender]').querySelector('[data-confirm-revoke-consent]').focus())">
                                        {{ __('sequences::authority.revoke_consent') }}
                                    </x-filament::button>
                                @endif
                            </div>
                            @php($detection = $sender['detection'])
                            <div data-detection="{{ $detection['state'] }}" class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                                <p @class(['flex min-w-0 flex-1 basis-56 items-start gap-1', 'text-amber-800 dark:text-amber-300' => $detection['state'] === 'gap'])>
                                    <x-filament::icon :icon="match ($detection['state']) { 'working' => 'lucide-check', 'waiting' => 'lucide-refresh-cw', default => 'lucide-circle-alert' }" class="mt-0.5 size-3 shrink-0" />
                                    <span>
                                        <span class="font-medium">{{ __('sequences::authority.detection_'.$detection['state']) }}</span>
                                        @if ($detection['state'] === 'gap')
                                            @if ($detection['since'])
                                                · {{ __('sequences::authority.detection_gap_since', ['time' => $when($detection['since'])]) }}
                                            @endif
                                            <span class="block">{{ __('sequences::authority.'.$detection['reason']) }}</span>
                                        @else
                                            · {{ $detection['since'] ? __('sequences::authority.detection_covered', ['time' => $when($detection['since'])]) : __('sequences::authority.detection_never') }}
                                        @endif
                                    </span>
                                </p>
                                @if (in_array($detection['action'], ['reconnect', 'sync_on'], true) && $sender['own'])
                                    <x-filament::button tag="a" size="sm" color="gray" data-recover-mailbox="{{ $detection['action'] }}" :href="EmailAccountsPage::getUrl()">
                                        {{ __('sequences::authority.recover_'.$detection['action']) }}
                                    </x-filament::button>
                                @elseif ($detection['action'] === 'wait')
                                    <span data-recover-mailbox="wait">{{ __('sequences::authority.recover_wait') }}</span>
                                @elseif ($detection['canConfirm'])
                                    <x-filament::button size="sm" color="gray" data-confirm-mailbox="{{ $sender['mailbox_id'] }}"
                                        wire:click="confirmMailbox('{{ $sender['mailbox_id'] }}', '{{ $detection['seen'] }}')" wire:loading.attr="disabled">
                                        {{ __('sequences::authority.recover_confirm') }}
                                    </x-filament::button>
                                @elseif ($detection['action'] === 'confirm')
                                    <span>{{ __('sequences::authority.recover_owner', ['name' => $sender['name']]) }}</span>
                                @endif
                            </div>
                            @error('mailbox.'.$sender['mailbox_id'])<p role="alert" data-gap-changed class="mt-1 text-xs font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            @if ($detection['canConfirm'])
                                <p class="mt-1 text-xs">{{ __('sequences::authority.recover_confirm_hint') }}</p>
                            @endif
                            @if ($sender['canRevoke'])
                                <div hidden x-bind:hidden="confirming !== '{{ $sender['consent_id'] }}'" class="mt-2 flex flex-wrap items-center gap-2"
                                    x-on:keydown.escape.stop.prevent="confirming = null; $nextTick(() => $el.closest('[data-sender]').querySelector('[data-revoke-consent]').focus())">
                                    <p class="min-w-0 flex-1 basis-56 text-xs">{{ __('sequences::authority.revoke_consent_hint') }}</p>
                                    <x-filament::button size="sm" color="danger" data-confirm-revoke-consent wire:click="revokeConsent('{{ $sender['consent_id'] }}')" wire:loading.attr="disabled">
                                        {{ __('sequences::authority.revoke_consent') }}
                                    </x-filament::button>
                                    <x-filament::button size="sm" color="gray" x-on:click="confirming = null; $nextTick(() => $el.closest('[data-sender]').querySelector('[data-revoke-consent]').focus())">
                                        {{ __('sequences::authority.cancel') }}
                                    </x-filament::button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($authority['senders'] === [])
                    <p class="mt-2 text-xs">{{ __('sequences::authority.'.($authority['unavailable'] === 'integration' ? 'no_integration' : 'no_mailbox')) }}</p>
                @endif
            </div>
        </div>
    @endif
    @if ($authority['earlier'])
        <h3 class="mt-4 font-medium">{{ __('sequences::authority.earlier') }}</h3>
        <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.earlier_hint') }}</p>
        <ul data-earlier class="{{ $box }}">
            @foreach ($authority['earlier'] as $earlier)
                <li data-earlier-version="{{ $earlier['version'] }}" wire:key="earlier-{{ $earlier['approval_id'] }}" class="px-4 py-2">
                    <div class="flex min-h-8 flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="block font-medium text-gray-950 dark:text-white">{{ __('sequences::authority.earlier_version', ['number' => $earlier['version']]) }} · {{ trans_choice('sequences::authority.earlier_runs', $earlier['runs']) }}</span>
                            <span class="block text-xs">{{ __('sequences::authority.state_active', ['name' => $earlier['by'], 'time' => $when($earlier['at'])]) }}</span>
                        </span>
                        @if ($authority['canActivate'])
                            <x-filament::button size="sm" color="gray" data-revoke-earlier x-bind:aria-expanded="confirming === '{{ $earlier['approval_id'] }}'"
                                x-on:click="confirming = '{{ $earlier['approval_id'] }}'; $nextTick(() => $el.closest('li').querySelector('[data-confirm-revoke-earlier]').focus())">
                                {{ __('sequences::authority.revoke') }}
                            </x-filament::button>
                        @endif
                    </div>
                    @if ($authority['canActivate'])
                        <div hidden x-bind:hidden="confirming !== '{{ $earlier['approval_id'] }}'" class="mt-2 flex flex-wrap items-center gap-2"
                            x-on:keydown.escape.stop.prevent="confirming = null; $nextTick(() => $el.closest('li').querySelector('[data-revoke-earlier]').focus())">
                            <p class="min-w-0 flex-1 basis-56 text-xs">{{ __('sequences::authority.revoke_earlier_hint') }}</p>
                            <x-filament::button size="sm" color="danger" data-confirm-revoke-earlier wire:click="revokePlan('{{ $earlier['approval_id'] }}')" wire:loading.attr="disabled">
                                {{ __('sequences::authority.revoke_plan') }}
                            </x-filament::button>
                            <x-filament::button size="sm" color="gray" x-on:click="confirming = null; $nextTick(() => $el.closest('li').querySelector('[data-revoke-earlier]').focus())">
                                {{ __('sequences::authority.cancel') }}
                            </x-filament::button>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
