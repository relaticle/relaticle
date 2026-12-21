@use('App\Enums\CrmEntity')
@use('App\Models\Company')
@use('App\Models\Opportunity')
@use('Relaticle\Sequences\Data\Step')

@php($zone = $version->definition->timezone)
<div data-plan wire:key="plan-{{ $versionId }}-{{ $selected }}" x-on:input="changed = true; edits++"
    class="min-h-0 flex-1 overflow-y-auto bg-gray-50/40 px-4 py-3 md:px-7 dark:bg-black/10">
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="me-auto truncate font-medium" title="{{ $active->name }}">{{ $active->name }}</h3>
        @if (! in_array(CrmEntity::from($sources[$selected]), CrmEntity::linkable(), true) && $active->targets)
            <select data-follow aria-label="{{ __('sequences::enroll.follow') }}" wire:change="follow('{{ $selected }}', $event.target.value)"
                class="h-8 max-w-full truncate rounded-lg border border-gray-200 bg-transparent px-2 py-0 text-sm dark:border-white/10">
                <option value="" disabled @selected(! $active->target)>{{ __('sequences::enroll.follow') }}</option>
                @foreach ($active->targets as $key => $name)
                    <option value="{{ $key }}" @selected($rows[$selected]['target'] === $key)>{{ $name }}</option>
                @endforeach
            </select>
        @endif
        @if (($active->target instanceof Company || $active->target instanceof Opportunity) && ($active->people || filled($rows[$selected]['recipientId'] ?? null)))
            <select data-recipient aria-label="{{ __('sequences::enroll.person') }}" wire:key="recipient-{{ $active->target->id }}"
                wire:change="recipient('{{ $selected }}', $event.target.value)" class="h-8 max-w-full truncate rounded-lg border border-gray-200 bg-transparent px-2 py-0 text-sm dark:border-white/10">
                @if ($active->target instanceof Company || (! $active->recipient && filled($rows[$selected]['recipientId'] ?? null)))
                    <option value="missing" disabled @selected(! $active->recipient)>{{ __('sequences::enroll.person') }}</option>
                @endif
                @if ($active->target instanceof Opportunity)
                    <option value="" @selected(empty($rows[$selected]['recipientId']))>{{ __('sequences::enroll.optional') }}</option>
                @endif
                @foreach ($active->people as $key => $name)
                    <option value="{{ $key }}" @selected($active->recipient?->id === $key)>{{ $name }}{{ $active->target instanceof Opportunity ? ' · '.__('sequences::enroll.contact') : '' }}</option>
                @endforeach
            </select>
        @endif
    </div>
    @foreach ($active->reasons as $reason)
        <p class="mt-2 flex items-center gap-2 text-xs text-warning-600 dark:text-warning-400"><x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0" />{{ $reason }}</p>
    @endforeach
    @foreach ($active->notices as $notice)
        <p data-preview-notice class="mt-2 flex items-center gap-2 text-xs text-warning-600 dark:text-warning-400"><x-filament::icon icon="lucide-mail-x" class="size-4 shrink-0" />{{ $notice }}</p>
    @endforeach
    @if ($active->restartId)
        <x-filament::button size="sm" color="gray" class="mt-2" wire:click="restart('{{ $selected }}')">{{ __('sequences::progress.restart') }}</x-filament::button>
    @elseif ($active->overlap || $active->duplicate)
        <p class="mt-2 flex items-center gap-2 text-xs text-warning-600 dark:text-warning-400">
            <x-filament::icon icon="lucide-circle-alert" class="size-4 shrink-0" />
            {{ __('sequences::progress.'.($active->duplicate ? 'existing' : 'overlap')) }}
        </p>
    @endif
    @if ($active->targets)
        @if (! array_any($active->steps, static fn (Step $step): bool => $step->isUnattended()))
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.manual') }}</p>
        @endif
        @foreach ($active->steps as $step)
            @php($binding = 'rows.'.$selected.'.overrides.'.$step->id)
            <div wire:key="preview-{{ $selected }}-{{ $step->id }}">
                <div class="relative flex flex-col items-center gap-1 py-3">
                    <div @class(['absolute bottom-0 w-px bg-gray-300 dark:bg-white/20', 'top-0' => ! $loop->first, 'top-1/2' => $loop->first])></div>
                    <div class="relative flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2 text-xs text-gray-600 dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                        <x-filament::icon icon="lucide-clock-3" class="size-3.5" />
                        <label for="wait-{{ $step->id }}">{{ __('sequences::editor.wait') }}</label>
                        <input data-wait id="wait-{{ $step->id }}" type="number" min="0" max="365" wire:model.live.change="{{ $binding }}.gap" @disabled($step->isUnattended())
                            class="h-7 w-12 rounded border-0 bg-transparent px-1 text-center text-xs font-medium tabular-nums hover:bg-gray-50 dark:hover:bg-white/5" />
                        <select wire:model.live="{{ $binding }}.unit" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.unit') }}"
                            class="h-7 rounded border-0 bg-transparent py-0 ps-1 pe-6 text-xs hover:bg-gray-50 dark:hover:bg-white/5">
                            @foreach (Step::UNITS as $unit)
                                <option value="{{ $unit }}">{{ __('sequences::editor.'.$unit) }}</option>
                            @endforeach
                        </select>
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
                                {{ $active->dates[$step->id]->setTimezone($zone)->translatedFormat('D j M Y, H:i') }} · {{ $zone }}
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
                            <textarea wire:model="{{ $binding }}.notes" rows="3" maxlength="10000" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.notes') }}" placeholder="{{ __('sequences::editor.notes') }}"
                                class="block w-full resize-y border-0 bg-transparent px-0 py-3 text-sm placeholder:text-gray-400 focus:ring-0 focus:outline-none"></textarea>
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
                        <span class="flex items-center gap-1"><x-filament::icon icon="lucide-circle-check" class="size-4" />{{ __('sequences::editor.'.$step->policy) }}</span>
                    </div>
                </article>
            </div>
        @endforeach
    @endif
</div>
