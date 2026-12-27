@use('Filament\Support\Facades\FilamentColor')
@use('Filament\Support\View\Components\ButtonComponent')
@use('Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\StepFiles')
@use('Relaticle\Sequences\Data\Variable')

@php
    $state = $authority['state'];
    $terms = $authority['terms'];
    $approval = $authority['approval'];
    $links = StepFiles::ofSequence($sequence->id);
    $zone = auth()->user()->effectiveTimezone();
    $when = static fn ($time): string => $time->setTimezone($zone)->translatedFormat(__('formats.php.date_time'));
    $box = 'sequence-card divide-y divide-gray-100 text-gray-600 dark:divide-white/10 dark:text-gray-300';
    $positions = $terms ? array_column($terms->steps, 'position', 'id') : [];
    $revocable = $approval && ! $approval['revoked_at'] && $authority['canActivate'];
    $settled = $state === 'active' && ! $authority['unreviewed'] && ! $authority['unavailable'];
    $activatable = $authority['canActivate'] && $authority['unavailable'] !== 'integration' && ($state !== 'active' || $authority['unreviewed']);
    $instructions = array_column(array_merge(...array_column($terms->steps ?? [], 'prompts')), 'instruction', 'id');
    $facts = $terms ? [
        ['lucide-calendar-clock', __('sequences::editor.schedule'), collect($terms->schedule['days'])->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ')
            .' · '.$terms->schedule['starts_at'].' – '.$terms->schedule['ends_at'].' · '.str_replace('_', ' ', $terms->schedule['timezone'])],
        ['lucide-log-out', __('sequences::editor.exits'), collect([
            $terms->exits['reply'] ? __('sequences::editor.exit_reply') : null,
            $terms->exits['meeting'] ? __('sequences::editor.exit_meeting') : null,
            $terms->exits['stages'] ? __('sequences::editor.exit_stage').': '.implode(', ', array_map(fn (string $id): string => $stages[$id] ?? $id, $terms->exits['stages'])) : null,
        ])->filter()->join(' · ') ?: __('sequences::editor.exit_none')],
        ['lucide-user-plus', __('sequences::authority.audience'), __('sequences::authority.'.($terms->acceptsStarts ? 'accepts_on' : 'accepts_off'))],
    ] : [];
    $named = static fn (string $path): string => Variable::describe($path, $instructions[substr($path, 3)] ?? ($variables[$path] ?? null)?->label, $positions[explode('.', $path)[1]] ?? null);
@endphp

<h2 id="authority-heading" class="scroll-mt-40 text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::authority.heading') }}</h2>
<section data-authority="{{ $state }}" aria-labelledby="authority-heading" wire:key="authority-{{ $state }}-{{ $approval['id'] ?? 'none' }}-{{ count($authority['earlier']) }}-{{ $authority['unreviewed'] ? 'unreviewed' : 'reviewed' }}"
    class="mt-3 wrap-anywhere" x-data="{ confirming: null }"
    x-on:focusin="if ($event.target.matches(':is(button, a, summary):focus-visible')) { $event.target.style.scrollMarginTop = $refs.header.getBoundingClientRect().bottom + 8 + 'px'; $event.target.scrollIntoView({ block: 'nearest' }) }">
    @if ($terms === null)
        <div class="sequence-card flex items-start gap-3 px-3 py-3 text-gray-600 sm:px-4 dark:text-gray-300">
            <x-filament::icon :icon="$state === 'tasks' && ! $authority['earlier'] ? 'lucide-square-check' : 'lucide-shield-alert'" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
            <p>{{ __('sequences::authority.'.match (true) { $state !== 'tasks' => 'publish_first', (bool) $authority['earlier'] => 'tasks_now', default => 'tasks_only' }) }}</p>
        </div>
    @else
        <div data-terms class="space-y-6">
            <div class="sequence-card sequence-now text-gray-600 dark:text-gray-300">
                <x-filament::callout icon-size="sm" :icon="$settled ? 'lucide-shield-check' : 'lucide-shield-alert'" :color="$settled ? null : 'warning'" :icon-color="$settled ? 'success' : 'warning'"
                    :description="match (true) {
                        $state === 'off', $authority['unavailable'] === 'integration' => __('sequences::authority.no_integration'),
                        $state === 'active' && $authority['unreviewed'] => __('sequences::authority.review_again'),
                        $state === 'active' => __('sequences::authority.difference'),
                        default => __('sequences::editor.live_waiting', ['number' => $terms->version['number']]),
                    }">
                    <x-slot name="heading">
                        <span role="status">{{ match ($state) {
                            'inactive' => __('sequences::authority.state_inactive'),
                            'off' => __('sequences::authority.state_off'),
                            'revoked' => __('sequences::authority.'.(filled($approval['revoked_by']) ? 'state_revoked' : 'state_revoked_unnamed'), ['name' => $approval['revoked_by'], 'time' => $when($approval['revoked_at'])]),
                            'lapsed' => __('sequences::authority.state_lapsed', ['name' => $approval['by']]),
                            default => __('sequences::authority.state_'.$state, ['name' => $approval['by'], 'time' => $when($approval['at'])]),
                        } }}</span>
                    </x-slot>
                    <x-slot name="footer">
                        @if ($authority['unavailable'] === 'mailbox')
                            <p class="flex w-full items-start gap-1.5 text-xs font-medium text-warning-700 dark:text-warning-400">
                                <x-filament::icon icon="lucide-mail-x" class="size-4 shrink-0" />{{ __('sequences::authority.no_mailbox') }}
                            </p>
                            <x-filament::button tag="a" size="sm" color="gray" icon="lucide-mail-plus" data-connect-mailbox :href="EmailAccountsPage::getUrl()">
                                {{ __('sequences::authority.connect') }}
                            </x-filament::button>
                        @elseif ($authority['unavailable'])
                            <x-filament::button size="sm" color="gray" data-open-editor x-on:click="tab = 'steps'">{{ __('sequences::authority.to_editor') }}</x-filament::button>
                        @endif
                        @if (! $authority['canActivate'] && $authority['unavailable'] !== 'integration' && ($state !== 'active' || $authority['unreviewed']))
                            <p class="w-full text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.who_activates', ['names' => implode(', ', $authority['activators'])]) }}</p>
                        @endif
                        @if ($activatable)
                            <x-filament::button size="sm" color="gray" icon="lucide-shield-check" data-activate
                                x-bind:class="{ '{{ implode(' ', FilamentColor::getComponentClasses(ButtonComponent::class, 'primary')) }}': !publishing }" x-on:click="land($wire.activate('{{ $authority['digest'] }}'), '#authority-heading')" wire:target="activate" wire:loading.attr="disabled">
                                {{ __('sequences::authority.'.($approval ? 'activate_again' : 'activate'), ['number' => $terms->version['number']]) }}
                            </x-filament::button>
                        @endif
                        @if ($revocable)
                            <x-filament::button size="sm" color="gray" data-revoke-plan aria-controls="confirm-plan" x-bind:aria-expanded="confirming === 'plan'" x-on:click="confirming = 'plan'">
                                {{ __('sequences::authority.revoke') }}
                            </x-filament::button>
                            <x-sequences::confirm-row id="plan" action="revokePlan('{{ $approval['id'] }}')" focus="#authority-heading" data-confirm-revoke-plan class="w-full"
                                :hint="__('sequences::authority.revoke_plan_hint')" :label="__('sequences::authority.revoke_plan')" />
                        @endif
                    </x-slot>
                </x-filament::callout>
                <div class="px-3 py-3 sm:px-4">
                    <h3 class="font-semibold text-gray-950 dark:text-white">{{ __('sequences::authority.terms', ['number' => $terms->version['number']]) }}</h3>
                    <p class="sequence-hint mt-0.5">{{ __('sequences::authority.terms_hint') }}</p>
                </div>
                @foreach ($terms->steps as $step)
                    @php($shown = isset($step['subject']) || in_array($step['kind'], ['note', 'update'], true))
                    <{{ $shown ? 'details' : 'div' }} data-term-step="{{ $step['position'] }}" class="group" @if ($shown) wire:ignore.self @endif @if ($shown && ($state !== 'active' || $authority['unreviewed'])) open @endif>
                        <{{ $shown ? 'summary' : 'div' }} @class(['flex items-start gap-3 px-3 py-2.5 sm:px-4', 'cursor-pointer list-none -outline-offset-2 hover:bg-gray-50 pointer-coarse:py-3 dark:hover:bg-white/5 [&::-webkit-details-marker]:hidden' => $shown])>
                            <x-filament::icon :icon="Step::ICONS[$step['kind']]" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                            <span class="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                                <span class="font-medium text-gray-950 dark:text-white">{{ __('sequences::editor.step', ['number' => $step['position']]) }} · {{ Step::describe($step['kind'], $step['mode']) }}</span>
                                <x-filament::badge size="sm" :color="$step['mode'] === 'reminder' ? 'gray' : 'warning'">{{ __('sequences::authority.mode_'.(Step::writesRecord($step['kind']) ? 'record' : $step['mode'])) }}</x-filament::badge>
                                <span class="text-xs sm:ms-auto">{{ $step['wait'] || $step['position'] > 1 ? Step::describeWait($step['wait'], $step['unit']) : __('sequences::authority.timing_start') }}</span>
                            </span>
                            <span class="mt-0.5 size-4 shrink-0">
                                @if ($shown)
                                    <x-filament::icon icon="lucide-chevron-down" class="size-4 text-gray-500 transition-transform group-open:rotate-180 dark:text-gray-400" />
                                @endif
                            </span>
                        </{{ $shown ? 'summary' : 'div' }}>
                        @isset($step['subject'])
                            <dl class="space-y-3 ps-10 pe-3 pt-0.5 pb-3 text-gray-950 sm:ps-11 sm:pe-4 dark:text-white">
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.subject') }}</dt>
                                    <dd class="font-medium wrap-anywhere">{!! Variable::chips(e($step['subject']), $named) !!}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.message') }}</dt>
                                    <dd class="sequence-text wrap-anywhere">{!! Variable::chips($links->shown($step['body']), $named) !!}</dd>
                                </div>
                                @if ($step['attachments'] ?? [])
                                    <div>
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::mail.files') }}</dt>
                                        <dd class="mt-1"><x-sequences::files :files="$step['attachments']" :links="$links" /></dd>
                                    </div>
                                @endif
                                @if ($used = array_unique(array_column(Variable::tokens($step['subject'].' '.$step['body']), 'path')))
                                    <div data-term-variables>
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.variables') }}</dt>
                                        <dd class="wrap-anywhere">{{ implode(', ', array_map($named, $used)) }}</dd>
                                    </div>
                                @endif
                            </dl>
                        @endisset
                        @if ($step['kind'] === 'note')
                            <dl data-term-note class="space-y-3 ps-10 pe-3 pt-0.5 pb-3 text-gray-950 sm:ps-11 sm:pe-4 dark:text-white">
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.terms_note') }}</dt>
                                    <dd class="font-medium wrap-anywhere">{{ $step['title'] }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.note_body') }}</dt>
                                    <dd class="sequence-text wrap-anywhere">{!! Variable::chips($step['body'], $named) !!}</dd>
                                </div>
                                @if ($used = array_unique(array_column(Variable::tokens($step['body']), 'path')))
                                    <div data-term-variables>
                                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::authority.variables') }}</dt>
                                        <dd class="wrap-anywhere">{{ implode(', ', array_map($named, $used)) }}</dd>
                                    </div>
                                @endif
                            </dl>
                        @elseif ($step['kind'] === 'update')
                            <dl data-term-changes class="ps-10 pe-3 pt-0.5 pb-3 text-gray-950 sm:ps-11 sm:pe-4 dark:text-white">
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
                    </{{ $shown ? 'details' : 'div' }}>
                @endforeach
                @foreach ($facts as [$icon, $name, $value])
                    <div class="flex items-start gap-3 px-3 py-2.5 sm:px-4">
                        <x-filament::icon :icon="$icon" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                        <div class="flex min-w-0 flex-1 gap-x-6 gap-y-0.5 max-sm:flex-col sm:justify-between">
                            <span class="shrink-0 max-sm:text-xs">{{ $name }}</span>
                            <span class="min-w-0 text-pretty text-gray-950 sm:text-end dark:text-white">{{ $value }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div data-senders @if (! $authority['sendsMail'] || $authority['senders'] === []) hidden @endif>
                <h3 class="text-sm font-semibold">{{ __('sequences::authority.senders') }}</h3>
                <p class="sequence-hint mt-1 mb-3">{{ __('sequences::authority.senders_hint') }}</p>
                <ul class="{{ $box }}">
                    @foreach ($authority['senders'] as $sender)
                        <li data-sender="{{ $sender['mailbox_id'] }}" wire:key="sender-{{ $sender['mailbox_id'] }}-{{ $sender['user_id'] }}-{{ $sender['consent'] }}" class="px-3 py-3 outline-none sm:px-4" tabindex="-1">
                            @php($detection = $sender['detection'])
                            <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2.5">
                                <div class="min-w-0 flex-1 basis-64 text-xs">
                                    <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $sender['name'] }}</p>
                                    @if ($sender['address'])
                                        <p>{{ $sender['address'] }}</p>
                                    @endif
                                    @if (! $sender['current'])
                                        <p data-not-current>{{ __('sequences::authority.not_current') }}</p>
                                    @elseif (! $sender['reviewed'])
                                        <p data-unreviewed class="text-warning-700 dark:text-warning-400">{{ __('sequences::authority.unreviewed') }}</p>
                                    @endif
                                </div>
                                <div class="flex min-h-8 flex-wrap items-center gap-x-3 gap-y-2 max-sm:order-2">
                                    <x-filament::badge size="sm" :color="$sender['consent'] === 'given' ? 'success' : 'gray'" :icon="$sender['consent'] === 'given' ? 'lucide-check' : 'lucide-circle-slash'">
                                        {{ __('sequences::authority.'.($sender['consent'] === 'given' ? 'allowed' : 'not_allowed')) }}
                                    </x-filament::badge>
                                    @if ($sender['consent'] !== 'given' && $sender['own'])
                                        <x-filament::button size="sm" color="gray" data-consent="{{ $sender['mailbox_id'] }}" x-on:click="land($wire.consent('{{ $sender['mailbox_id'] }}'), `[data-sender='{{ $sender['mailbox_id'] }}']`)" wire:target="consent('{{ $sender['mailbox_id'] }}')" wire:loading.attr="disabled">
                                            {{ __('sequences::authority.allow') }}
                                        </x-filament::button>
                                    @elseif ($sender['consent'] !== 'given' && $sender['asked'])
                                        <span data-asked class="text-xs">{{ __('sequences::mail.mailbox.asked', ['name' => $sender['name']]) }}</span>
                                    @elseif ($sender['consent'] !== 'given' && $sender['canAsk'])
                                        <x-filament::button size="sm" color="gray" data-ask-mailbox="{{ $sender['mailbox_id'] }}" x-on:click="land($wire.askForMailbox('{{ $sender['mailbox_id'] }}'), `[data-sender='{{ $sender['mailbox_id'] }}']`)" wire:target="askForMailbox('{{ $sender['mailbox_id'] }}')" wire:loading.attr="disabled">
                                            {{ __('sequences::mail.mailbox.ask', ['name' => $sender['name']]) }}
                                        </x-filament::button>
                                    @elseif ($sender['consent'] !== 'given')
                                        <span class="text-xs">{{ __('sequences::authority.only_owner', ['name' => $sender['name']]) }}</span>
                                    @elseif ($sender['canRevoke'])
                                        <x-filament::button size="sm" color="gray" data-revoke-consent aria-controls="confirm-{{ $sender['consent_id'] }}"
                                            x-bind:aria-expanded="confirming === '{{ $sender['consent_id'] }}'" x-on:click="confirming = '{{ $sender['consent_id'] }}'">
                                            {{ __('sequences::authority.revoke_consent') }}
                                        </x-filament::button>
                                    @endif
                                </div>
                                @if ($detection['state'] !== 'gap')
                                    <p data-detection="{{ $detection['state'] }}" class="-mt-1.5 flex w-full items-start gap-1.5 text-xs max-sm:order-1">
                                        <x-filament::icon :icon="$detection['state'] === 'working' ? 'lucide-check' : 'lucide-refresh-cw'" class="mt-0.5 size-3 shrink-0" />
                                        <span class="text-pretty"><span class="font-medium">{{ __('sequences::authority.detection_'.$detection['state']) }}</span>
                                            · {{ $detection['since'] ? __('sequences::authority.detection_covered', ['time' => $when($detection['since'])]) : __('sequences::authority.detection_never') }}</span>
                                    </p>
                                @endif
                            </div>
                            @if ($detection['state'] === 'gap')
                                <div data-detection="gap" class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-2.5 rounded-lg bg-warning-50 px-3 py-2.5 text-xs dark:bg-warning-400/10">
                                    <div class="flex min-w-0 flex-1 basis-64 items-start gap-2">
                                        <x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0 text-warning-700 dark:text-warning-400" />
                                        <div class="min-w-0 space-y-0.5 text-pretty">
                                            <p><span class="font-medium text-warning-700 dark:text-warning-400">{{ __('sequences::authority.detection_gap') }}</span>
                                                @if ($detection['since'])
                                                    · {{ __('sequences::authority.detection_gap_since', ['time' => $when($detection['since'])]) }}
                                                @endif
                                            </p>
                                            <p>{{ __('sequences::authority.gap.'.$detection['reason']) }}</p>
                                            @if ($detection['action'] === 'wait')
                                                <p data-recover-mailbox="wait">{{ __('sequences::authority.recover_wait') }}</p>
                                            @elseif ($detection['canConfirm'])
                                                <p>{{ __('sequences::authority.recover_confirm_hint') }}</p>
                                            @elseif (! $sender['own'])
                                                <p>{{ __('sequences::authority.'.($detection['action'] === 'confirm' ? 'recover_owner' : 'recover_change'), ['name' => $sender['name']]) }}</p>
                                            @endif
                                        </div>
                                    </div>
                                    @if (in_array($detection['action'], ['reconnect', 'sync_on'], true) && $sender['own'])
                                        <x-filament::button tag="a" size="sm" color="gray" data-recover-mailbox="{{ $detection['action'] }}" :href="EmailAccountsPage::getUrl()">
                                            {{ __('sequences::authority.recover_'.$detection['action']) }}
                                        </x-filament::button>
                                    @elseif ($detection['canConfirm'])
                                        <x-filament::button size="sm" color="gray" data-confirm-mailbox="{{ $sender['mailbox_id'] }}"
                                            x-on:click="land($wire.confirmMailbox('{{ $sender['mailbox_id'] }}', '{{ $detection['seen'] }}'), `[data-sender='{{ $sender['mailbox_id'] }}']`)" wire:target="confirmMailbox" wire:loading.attr="disabled">
                                            {{ __('sequences::authority.recover_confirm') }}
                                        </x-filament::button>
                                    @endif
                                </div>
                            @endif
                            @if ($sender['canRevoke'])
                                <x-sequences::confirm-row :id="$sender['consent_id']" action="revokeConsent('{{ $sender['consent_id'] }}')" focus="#authority-heading" data-confirm-revoke-consent class="mt-2"
                                    :hint="__('sequences::authority.revoke_consent_hint')" :label="__('sequences::authority.revoke_consent')" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
    @if ($authority['earlier'])
        <h3 class="mt-6 text-sm font-semibold">{{ __('sequences::authority.earlier') }}</h3>
        <p class="sequence-hint mt-1 mb-3">{{ __('sequences::authority.earlier_hint') }}</p>
        <ul data-earlier class="{{ $box }}">
            @foreach ($authority['earlier'] as $earlier)
                <li data-earlier-version="{{ $earlier['version'] }}" wire:key="earlier-{{ $earlier['approval_id'] }}" class="px-3 py-2.5 sm:px-4">
                    <div class="flex min-h-8 items-center gap-3">
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 font-medium text-gray-950 dark:text-white">
                                {{ __('sequences::authority.earlier_version', ['number' => $earlier['version']]) }}
                                <span class="text-xs text-gray-600 dark:text-gray-300">{{ trans_choice('sequences::authority.earlier_runs', $earlier['runs']) }}</span>
                            </span>
                            <span class="mt-1 block text-xs">{{ __('sequences::authority.state_active', ['name' => $earlier['by'], 'time' => $when($earlier['at'])]) }}</span>
                        </span>
                        @if ($authority['canActivate'])
                            <x-filament::button size="sm" color="gray" data-revoke-earlier aria-controls="confirm-{{ $earlier['approval_id'] }}"
                                x-bind:aria-expanded="confirming === '{{ $earlier['approval_id'] }}'" x-on:click="confirming = '{{ $earlier['approval_id'] }}'">
                                {{ __('sequences::authority.revoke') }}
                            </x-filament::button>
                        @endif
                    </div>
                    @if ($authority['canActivate'])
                        <x-sequences::confirm-row :id="$earlier['approval_id']" action="revokePlan('{{ $earlier['approval_id'] }}')" focus="#authority-heading" data-confirm-revoke-earlier class="mt-2"
                            :hint="__('sequences::authority.revoke_earlier_hint')" :label="__('sequences::authority.revoke_plan')" />
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
