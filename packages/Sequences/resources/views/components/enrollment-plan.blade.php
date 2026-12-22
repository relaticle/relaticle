@use('App\Enums\CrmEntity')
@use('App\Models\Company')
@use('App\Models\Opportunity')
@use('Relaticle\Sequences\Data\Step')

@php($zone = $version->definition->timezone)
<div data-plan wire:key="plan-{{ $versionId }}-{{ $selected }}" x-on:input="changed = true; edits++; edited ||= !$event.target.matches('[data-follow], [data-recipient]')"
    class="min-h-0 flex-1 overflow-y-auto bg-gray-50/40 px-4 py-3 md:px-7 dark:bg-black/10">
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="me-auto truncate font-medium" title="{{ $active->name }}">{{ $active->name }}</h3>
        @if (! in_array(CrmEntity::from($sources[$selected]), CrmEntity::linkable(), true) && $active->targets)
            <x-filament::input.wrapper class="max-w-full">
            <x-filament::input.select data-follow :aria-label="__('sequences::enroll.follow')" wire:change="follow('{{ $selected }}', $event.target.value)">
                <option value="" disabled @selected(! $active->target)>{{ __('sequences::enroll.follow') }}</option>
                @foreach ($active->targets as $key => $name)
                    <option value="{{ $key }}" @selected($rows[$selected]['target'] === $key)>{{ $name }}</option>
                @endforeach
            </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
        @if (($active->target instanceof Company || $active->target instanceof Opportunity) && ($active->people || filled($rows[$selected]['recipientId'] ?? null)))
            <x-filament::input.wrapper class="max-w-full">
            <x-filament::input.select data-recipient :aria-label="__('sequences::enroll.person')" wire:key="recipient-{{ $active->target->id }}"
                wire:change="recipient('{{ $selected }}', $event.target.value)">
                @if ($active->target instanceof Company || (! $active->recipient && filled($rows[$selected]['recipientId'] ?? null)))
                    <option value="missing" disabled @selected(! $active->recipient)>{{ __('sequences::enroll.person') }}</option>
                @endif
                @if ($active->target instanceof Opportunity)
                    <option value="" @selected(empty($rows[$selected]['recipientId']))>{{ __('sequences::enroll.optional') }}</option>
                @endif
                @foreach ($active->people as $key => $name)
                    <option value="{{ $key }}" @selected($active->recipient?->id === $key)>{{ $name }}{{ $active->target instanceof Opportunity ? ' · '.__('sequences::enroll.contact') : '' }}</option>
                @endforeach
            </x-filament::input.select>
            </x-filament::input.wrapper>
        @endif
    </div>
    @if ($active->people && ! $active->recipient)
        <div data-missing="recipient" class="mt-2 flex flex-wrap items-center gap-2 text-gray-600 dark:text-gray-300">
            {{ __('sequences::enroll.missing_recipient') }}
            @foreach (array_slice($active->people, 0, 3) as $key => $name)
                <x-filament::button size="xs" color="gray" data-use-recipient="{{ $key }}" x-on:click="changed = true; $wire.recipient('{{ $selected }}', '{{ $key }}')">{{ __('sequences::enroll.use', ['name' => $name]) }}</x-filament::button>
            @endforeach
        </div>
    @elseif ($active->recipient && $active->address === null)
        <div data-missing="address" class="mt-2 flex flex-wrap items-center gap-2 text-gray-600 dark:text-gray-300">
            {{ __('sequences::enroll.'.($active->addresses ? 'missing_address' : 'no_email')) }}
            @foreach (array_slice($active->addresses, 0, 3) as $address)
                <x-filament::button size="xs" color="gray" data-use-address="{{ $address }}" x-on:click="changed = true; $wire.$set('rows.{{ $selected }}.address', $el.dataset.useAddress)">{{ __('sequences::enroll.use', ['name' => $address]) }}</x-filament::button>
            @endforeach
        </div>
    @endif
    @if ($sendsMail && $active->address === null)
        <p class="mt-2 flex items-center gap-2 text-xs text-warning-700 dark:text-warning-400"><x-filament::icon icon="lucide-mail-x" class="size-4 shrink-0" />{{ __('sequences::enroll.held_without_address') }}</p>
    @endif
    @foreach (array_diff($active->reasons, $active->recipient || $active->people ? [__('sequences::enroll.'.($active->recipient ? 'choose_address' : 'person'))] : []) as $reason)
        <p class="mt-2 flex items-center gap-2 text-xs text-warning-700 dark:text-warning-400"><x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0" />{{ $reason }}</p>
    @endforeach
    @foreach ($active->notices as $notice)
        <p data-preview-notice class="mt-2 flex items-center gap-2 text-xs text-warning-700 dark:text-warning-400"><x-filament::icon icon="lucide-mail-x" class="size-4 shrink-0" />{{ $notice }}</p>
    @endforeach
    @if ($active->restartId)
        <x-filament::button size="sm" color="gray" class="mt-2" wire:click="restart('{{ $selected }}')">{{ __('sequences::progress.restart') }}</x-filament::button>
    @elseif ($active->overlap || $active->duplicate)
        <p class="mt-2 flex items-center gap-2 text-xs text-warning-700 dark:text-warning-400">
            <x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0" />
            {{ __('sequences::progress.'.($active->duplicate ? 'existing' : 'overlap')) }}
        </p>
    @endif
    @if ($active->targets)
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            @if (! array_any($active->steps, static fn (Step $step): bool => $step->isUnattended()))
                {{ __('sequences::editor.manual') }}
            @endif
            {{ __('sequences::editor.timezone') }}: {{ str_replace('_', ' ', $zone) }}
        </p>
        @foreach ($active->steps as $step)
            @php($binding = 'rows.'.$selected.'.overrides.'.$step->id)
            <div wire:key="preview-{{ $selected }}-{{ $step->id }}">
                <div class="relative flex flex-col items-center gap-1 py-2.5" x-data="{ timing: false }">
                    <div @class(['absolute bottom-0 w-px bg-gray-300 dark:bg-white/20', 'top-0' => ! $loop->first, 'top-1/2' => $loop->first])></div>
                    <div class="relative flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-1.5 text-xs text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                        @if ($loop->first)
                            <button type="button" data-start-timing class="sequence-tool" x-show="!timing && !Number($wire.rows['{{ $selected }}']?.overrides?.['{{ $step->id }}']?.gap ?? 0)" @disabled($step->isUnattended())
                                title="{{ __('sequences::editor.change_start') }}" x-on:click="timing = true; $nextTick(() => document.getElementById('wait-{{ $step->id }}').select())">
                                <x-filament::icon icon="lucide-play" /> {{ __('sequences::editor.starts_now') }}
                            </button>
                        @endif
                        <div class="flex items-center gap-1" @if ($loop->first) x-cloak x-on:focusin="timing = true" x-show="timing || Number($wire.rows['{{ $selected }}']?.overrides?.['{{ $step->id }}']?.gap ?? 0)" @endif>
                        <x-filament::icon icon="lucide-clock-3" class="size-3.5" />
                        <label for="wait-{{ $step->id }}">{{ $loop->first ? __('sequences::editor.start_after') : __('sequences::editor.wait') }}</label>
                        <input data-wait id="wait-{{ $step->id }}" type="number" min="0" max="365" wire:model.live.change="{{ $binding }}.gap" @disabled($step->isUnattended())
                            class="h-7 w-10 [appearance:textfield] rounded-md border-0 bg-transparent px-1 text-center text-xs font-medium text-gray-950 tabular-nums hover:bg-gray-950/5 focus:ring-0 focus:outline-2 focus:outline-offset-0 focus:outline-primary-500 dark:text-white dark:hover:bg-white/10 pointer-coarse:h-9 [&::-webkit-inner-spin-button]:appearance-none" />
                        <select wire:model.live="{{ $binding }}.unit" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.unit') }}" class="sequence-select">
                            @foreach (Step::UNITS as $unit)
                                <option value="{{ $unit }}">{{ trans_choice('sequences::editor.'.$unit, $step->gap) }}</option>
                            @endforeach
                        </select>
                        </div>
                    </div>
                </div>
                <article class="rounded-xl bg-white shadow-xs ring-1 ring-gray-200 focus-within:ring-primary-500 dark:bg-gray-900 dark:ring-white/10 dark:focus-within:ring-primary-400">
                    <div class="flex min-h-10 flex-wrap items-center gap-x-2 gap-y-1 border-b border-gray-100 px-3 py-2 dark:border-white/10">
                        <span class="grid size-5 place-items-center rounded-md bg-primary-50 text-primary-700 ring-1 ring-primary-200 ring-inset dark:bg-primary-500/15 dark:text-primary-300 dark:ring-primary-400/20">
                            <x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-3.5" />
                        </span>
                        <h4 class="font-medium">{{ __('sequences::editor.step', ['number' => $loop->iteration]) }}</h4>
                        <span class="me-auto text-gray-500 dark:text-gray-400">{{ $step->label() }}</span>
                        @isset($active->dates[$step->id])
                            <time class="text-xs text-gray-600 dark:text-gray-300" datetime="{{ $active->dates[$step->id]->toIso8601String() }}">
                                @if ($loop->first)<span class="sr-only">{{ __('sequences::enroll.first') }}</span>@endif
                                {{ $active->dates[$step->id]->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')) }}
                            </time>
                        @endisset
                    </div>
                    <div class="px-4">
                        <label class="flex items-center gap-3 border-b border-gray-100 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                            {{ __('sequences::editor.title') }}
                            <input data-words wire:model.live.blur="{{ $binding }}.title" maxlength="255" @disabled($step->isUnattended())
                                class="h-11 min-w-0 grow border-0 bg-transparent p-0 text-sm font-medium text-gray-950 focus:ring-0 focus:outline-none dark:text-white" />
                        </label>
                        @if ($step->isRecordStep())
                            @if ($step->kind === 'update')
                                <ul data-step-changes="{{ $step->id }}" class="py-3 text-sm text-gray-600 dark:text-gray-300">
                                    @foreach ($writes[$step->id] ?? [] as $write)
                                        <li class="flex flex-wrap items-baseline gap-x-2">
                                            <span>{{ $write['label'] }}</span>
                                            <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0 self-center text-gray-400" />
                                            <span class="font-medium text-gray-950 dark:text-white">{{ $write['text'] ?? __('sequences::record.cleared') }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        @else
                            @unless ($step->isUnattended() && blank($step->notes))
                            <textarea wire:model="{{ $binding }}.notes" rows="2" maxlength="10000" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.notes') }}" placeholder="{{ __('sequences::editor.notes') }}"
                                class="block w-full resize-y border-0 bg-transparent px-0 py-3 text-sm placeholder:text-gray-500 focus:ring-0 dark:placeholder:text-gray-400 focus:outline-none"></textarea>
                            @endunless
                        @endif
                        @isset($active->rendered[$step->id])
                            @php($shown = $active->rendered[$step->id])
                            <div data-personalized="{{ $step->id }}" class="border-t border-dashed border-gray-200 py-3 dark:border-white/10">
                                <p class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-eye" class="size-3.5 shrink-0" />{{ __('sequences::variables.preview') }}</p>
                                @if ($step->subject !== '')
                                    <p class="sequence-text mt-1 font-medium"><span class="sr-only">{{ __('sequences::variables.subject') }}:</span> {!! $shown->subjectPreview !!}</p>
                                @endif
                                <div class="sequence-text mt-1">{!! $shown->bodyPreview !!}</div>
                                @if ($shown->pending)
                                    <p class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-circle-dashed" class="size-3.5 shrink-0" />{{ __('sequences::variables.future') }}</p>
                                @endif
                            </div>
                        @endisset
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-b-xl border-t border-gray-100 bg-gray-50/80 px-3 py-2 text-xs text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                        <span class="flex min-w-0 items-center gap-1"><x-filament::icon icon="lucide-user-round" class="size-4 shrink-0" /><span class="truncate">{{ $members[$step->assigneeId ?? $active->owner?->id]->name ?? __('sequences::sequences.former_member') }}</span></span>
                        <span class="flex items-center gap-1"><x-filament::icon icon="lucide-alarm-clock" class="size-3.5 shrink-0" />{{ __('sequences::editor.policy') }} · {{ __('sequences::editor.'.$step->policy) }}</span>
                    </div>
                </article>
            </div>
        @endforeach
    @endif
</div>
