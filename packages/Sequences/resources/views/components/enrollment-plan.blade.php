@use('App\Enums\CrmEntity')
@use('App\Models\Company')
@use('App\Models\Opportunity')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\StepFiles')

@php($zone = $version->definition->timezone)
@php($links = StepFiles::ofSequence($version->sequence_id))
@php($optional = $active->target instanceof Opportunity || ! $version->definition->needsRecipient())
@php($followable = ! in_array(CrmEntity::from($sources[$selected]), CrmEntity::linkable(), true) && $active->targets)
@php($addressable = ($active->target instanceof Company || $active->target instanceof Opportunity) && ($active->people || filled($rows[$selected]['recipientId'] ?? null)))
<div data-plan wire:key="plan-{{ $versionId }}-{{ $selected }}" x-on:input="changed = true; edits++; edited ||= !$event.target.matches('[data-follow], [data-recipient]')"
    class="sequence-gutter min-h-0 flex-1 overflow-y-auto bg-gray-50/70 py-4 wrap-anywhere dark:bg-black/10">
    <div @class(['mb-4 grid gap-3 lg:grid-cols-2', 'max-md:hidden' => ! $followable && ! $addressable && ! $active->targets])>
        <div @class(['min-w-0 max-md:hidden', 'lg:col-span-2' => $followable || $addressable])>
            <h3 class="text-base font-semibold">{{ $active->name }}</h3>
            @if ($reach)
                <p data-reach class="sequence-hint truncate" title="{{ $reach }}">{{ $reach }}</p>
            @endif
        </div>
        @if ($followable)
            <label class="min-w-0">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::enroll.followed') }}</span>
                <x-filament::input.wrapper>
                <x-filament::input.select data-follow wire:change="follow('{{ $selected }}', $event.target.value)">
                    <option value="" disabled @selected(! $active->target)>{{ __('sequences::enroll.follow') }}</option>
                    @foreach ($active->targets as $key => $name)
                        <option value="{{ $key }}" @selected($rows[$selected]['target'] === $key)>{{ $name }}</option>
                    @endforeach
                </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        @endif
        @if ($addressable)
            <label class="min-w-0">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::enroll.recipient') }}</span>
                <x-filament::input.wrapper>
                <x-filament::input.select data-recipient wire:key="recipient-{{ $active->target->id }}"
                    wire:change="recipient('{{ $selected }}', $event.target.value)">
                    @if (! $optional || (! $active->recipient && filled($rows[$selected]['recipientId'] ?? null)))
                        <option value="missing" disabled @selected(! $active->recipient)>{{ __('sequences::enroll.person') }}</option>
                    @endif
                    @if ($optional)
                        <option value="" @selected(empty($rows[$selected]['recipientId']))>{{ __('sequences::enroll.optional') }}</option>
                    @endif
                    @foreach ($active->people as $key => $name)
                        <option value="{{ $key }}" @selected($active->recipient?->id === $key)>{{ $name }}{{ $active->target instanceof Opportunity ? ' · '.__('sequences::enroll.contact') : '' }}</option>
                    @endforeach
                </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        @endif
        @if ($active->targets)
        <div class="min-w-0" wire:key="owner-{{ $selected }}" x-on:input.stop>
            <div id="enrollment-owner" class="sequence-hint mb-1 font-medium">{{ __('sequences::editor.owner') }}</div>
            <x-filament::input.wrapper>
            <x-filament::dropdown placement="bottom-start" width="xs" shift size :offset="6" :data-sheet-title="__('sequences::editor.owner')">
                <x-slot name="trigger">
                    <button type="button" id="enrollment-owner-value" data-owner aria-labelledby="enrollment-owner enrollment-owner-value" class="flex min-h-9 w-full items-center gap-1.5 rounded-lg px-2 text-start focus-visible:outline-2 focus-visible:outline-primary-500 pointer-coarse:min-h-11 pointer-coarse:text-base">
                        @if ($active->owner)
                            <img class="size-4 rounded-full" src="{{ $active->owner->profile_photo_url }}" alt="" />
                            <span class="truncate">{{ $active->owner->name }}</span>
                            <span class="min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400">{{ $active->owner->email }}</span>
                        @else
                            <span class="me-auto truncate">{{ __('sequences::enroll.owner') }}</span>
                        @endif
                        <x-filament::icon icon="lucide-chevron-down" class="size-4 shrink-0 text-gray-500" />
                    </button>
                </x-slot>
                <div class="fi-ta-views-panel" x-data="{ query: '' }" x-init="$el.closest('.fi-dropdown-panel').addEventListener('dropdown-opened', () => { query = ''; window.avoidsSearchFocus() || $nextTick(() => $refs.ownerSearch.focus()) })">
                    <label class="fi-ta-views-search">
                        <x-filament::icon icon="lucide-search" />
                        <input type="search" x-ref="ownerSearch" x-model="query" x-on:keydown.arrow-down.prevent="focusMenuItem('first')" placeholder="{{ __('sequences::enroll.search_owner') }}" aria-label="{{ __('sequences::enroll.search_owner') }}" />
                    </label>
                    <div class="fi-ta-views-scroll" x-ref="owners">
                        @foreach ($owners as $member)
                            <x-filament::dropdown.list.item data-owner-id="{{ $member->id }}" data-name="{{ mb_strtolower($member->name.' '.$member->email) }}"
                                x-bind:hidden="!$el.dataset.name.includes(query.trim().toLowerCase())" :aria-current="$active->owner?->is($member) ? 'true' : null"
                                x-on:click="changed = true; $wire.$set('rows.{{ $selected }}.ownerId', $el.dataset.ownerId)">
                                <span class="flex items-center gap-2">
                                    <img class="size-menu-icon rounded-full" src="{{ $member->profile_photo_url }}" alt="" />
                                    <span class="truncate">{{ $member->name }}</span>
                                    <span class="min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400">{{ $member->email }}</span>
                                </span>
                                @if ($active->owner?->is($member))
                                    <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                @endif
                            </x-filament::dropdown.list.item>
                        @endforeach
                        <p class="fi-menu-empty" x-show="! [...$refs.owners.querySelectorAll('[data-name]')].some(row => row.dataset.name.includes(query.trim().toLowerCase()))">{{ __('sequences::enroll.no_members') }}</p>
                    </div>
                </div>
            </x-filament::dropdown>
            </x-filament::input.wrapper>
            @if ($active->mailboxId !== $mailbox?->id && $address = array_column([...$choices['own'], ...$choices['teammates']], 'address', 'id')[$active->mailboxId] ?? null)
                <p data-row-mailbox class="sequence-hint mt-1">{{ __('sequences::bulk.send_from') }} {{ $address }}</p>
            @endif
        </div>
        @endif
    </div>
    <div role="status" class="space-y-2 rounded-lg bg-warning-50 px-3 py-2.5 text-xs leading-5 text-warning-800 not-has-[*]:hidden dark:bg-warning-400/10 dark:text-warning-300">
        @if ($active->people && ! $active->recipient)
            <div data-missing="recipient" class="flex items-start gap-2">
                <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />
                <div class="min-w-0">
                    {{ __('sequences::enroll.missing_recipient') }}
                    <div class="sequence-answers">
                        @foreach (array_slice($active->people, 0, 3) as $key => $name)
                            <x-filament::button size="xs" color="gray" data-use-recipient="{{ $key }}" x-on:click="changed = true; $wire.recipient('{{ $selected }}', '{{ $key }}')">{{ __('sequences::enroll.use', ['name' => $name]) }}</x-filament::button>
                        @endforeach
                    </div>
                </div>
            </div>
        @elseif ($active->addresses && $active->address === null)
            <div data-missing="address" class="flex items-start gap-2">
                <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />
                <div class="min-w-0">
                    {{ __('sequences::enroll.missing_address') }}
                    <div class="sequence-answers">
                        @foreach ([...array_slice($active->addresses, 0, 3), ...$active->lacksAddress() ? [''] : []] as $address)
                            <x-filament::button size="xs" color="gray" data-use-address="{{ $address }}" x-on:click="changed = true; $wire.$set('rows.{{ $selected }}.address', $el.dataset.useAddress)">{{ $address === '' ? __('sequences::enroll.address') : __('sequences::enroll.use', ['name' => $address]) }}</x-filament::button>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
        {{-- What happens without an address matters once nothing else is left to choose. --}}
        @if ($sendsMail && $active->address === null && ! $active->reasons && ! $active->duplicate)
            <p class="flex items-start gap-2"><x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::enroll.held_without_address') }}</p>
        @endif
        @foreach (array_diff($active->reasons, $active->recipient || $active->people ? [__('sequences::enroll.'.($active->recipient ? 'choose_address' : 'person'))] : []) as $reason)
            <p class="flex items-start gap-2"><x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />{{ $reason }}</p>
        @endforeach
        @foreach ($active->notices as $notice)
            <p data-preview-notice class="flex items-start gap-2"><x-filament::icon icon="lucide-mail-x" class="mt-0.5 size-4 shrink-0" />{{ $notice }}</p>
        @endforeach
        @if ($active->restartId)
            <div class="sequence-answers mt-0! ps-6">
                <x-filament::button size="xs" color="gray" data-restart wire:click="restart('{{ $selected }}')">{{ __('sequences::progress.restart') }}</x-filament::button>
            </div>
        @elseif ($active->overlap || $active->duplicate)
            <p class="flex items-start gap-2">
                <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />
                {{ __('sequences::progress.'.($active->duplicate ? 'existing' : 'overlap')) }}
            </p>
        @endif
    </div>
    @if ($active->targets)
        <div class="mt-6 flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
            <h3 class="font-medium">{{ __('sequences::progress.steps') }}</h3>
            <span class="sequence-hint"><span class="sr-only">{{ __('sequences::editor.timezone') }}:</span> {{ str_replace('_', ' ', $zone) }}</span>
        </div>
        @if (! array_any($active->steps, static fn (Step $step): bool => $step->isUnattended()))
            <p class="sequence-hint mt-0.5">{{ __('sequences::editor.manual') }}</p>
        @endif
        @foreach ($active->steps as $step)
            @php($binding = 'rows.'.$selected.'.overrides.'.$step->id)
            <div wire:key="preview-{{ $selected }}-{{ $step->id }}">
                <div class="relative flex flex-col items-center py-3">
                    <div @class(['absolute bottom-0 w-px bg-gray-300 dark:bg-white/20', 'top-0' => ! $loop->first, 'top-1/2' => $loop->first])></div>
                    <div class="relative flex items-center gap-0.5 rounded-lg border border-gray-200 bg-white px-1.5 text-xs text-gray-600 pointer-coarse:text-base dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                        <x-sequences::wait data-wait :path="$binding" :id="'wait-'.$step->id" :first="$loop->first" :disabled="$step->isUnattended() ? 'true' : 'false'" live />
                    </div>
                </div>
                <article class="sequence-card focus-within:ring-primary-500 dark:focus-within:ring-primary-400">
                    <div class="flex items-start gap-3 px-4 pt-3 pb-1">
                        <span class="sequence-marker mt-0.5 size-8! rounded-lg!">
                            <x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="sequence-hint flex flex-wrap items-center gap-x-3">
                                <h4 class="me-auto flex items-center gap-1">
                                    <span class="font-medium text-gray-700 dark:text-gray-200">{{ __('sequences::editor.step', ['number' => $loop->iteration]) }}</span> · {{ $step->label() }}
                                    @if ($step->isUnattended())
                                        <span title="{{ __('sequences::authority.override') }}"><x-filament::icon icon="lucide-lock" class="size-3.5 shrink-0" /><span class="sr-only">{{ __('sequences::authority.override') }}</span></span>
                                    @endif
                                </h4>
                                @isset($active->dates[$step->id])
                                    <time class="font-medium text-gray-700 dark:text-gray-200" datetime="{{ $active->dates[$step->id]->toIso8601String() }}">
                                        @if ($loop->first)<span class="sr-only">{{ __('sequences::enroll.first') }}</span>@endif
                                        {{ $active->dates[$step->id]->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')) }}
                                    </time>
                                @endisset
                            </div>
                            <textarea data-words wire:model.live.blur="{{ $binding }}.title" rows="1" maxlength="255" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.title') }}"
                                x-on:keydown.enter.prevent x-on:input="if ($el.value.includes('\n')) $el.value = $el.value.replace(/\s*\n\s*/g, ' ')"
                                class="field-sizing-content -mx-1.5 block w-[calc(100%+0.75rem)] resize-none rounded-md border-0 bg-transparent px-1.5 py-1 text-base/6 font-semibold text-gray-950 enabled:hover:bg-gray-950/5 focus:bg-transparent focus:ring-0 focus:outline-2 focus:-outline-offset-2 focus:outline-primary-500 dark:text-white dark:enabled:hover:bg-white/5"></textarea>
                        </div>
                    </div>
                    <div class="px-4 sm:ps-15">
                        @if ($step->isRecordStep())
                            @if ($step->kind === 'update')
                                <ul data-step-changes="{{ $step->id }}" class="pb-3 text-sm text-gray-600 dark:text-gray-300">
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
                            <textarea data-notes wire:model="{{ $binding }}.notes" rows="2" maxlength="10000" @disabled($step->isUnattended()) aria-label="{{ __('sequences::editor.notes') }}" placeholder="{{ __('sequences::editor.notes') }}"
                                class="field-sizing-content -mx-1.5 mb-2 block min-h-7 w-[calc(100%+0.75rem)] resize-none rounded-md border-0 bg-transparent px-1.5 py-1 text-sm placeholder:text-gray-500 enabled:hover:bg-gray-950/5 focus:bg-transparent focus:ring-0 focus:outline-2 focus:-outline-offset-2 focus:outline-primary-500 dark:placeholder:text-gray-400 dark:enabled:hover:bg-white/5"></textarea>
                            @endunless
                        @endif
                        @isset($active->rendered[$step->id])
                            @php($shown = $active->rendered[$step->id])
                            <div data-personalized="{{ $step->id }}" class="border-t border-gray-100 py-3 dark:border-white/10">
                                <p class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-eye" class="size-3.5 shrink-0" />{{ __('sequences::variables.preview') }}</p>
                                @if ($step->subject !== '')
                                    <p class="sequence-text mt-1 font-medium"><span class="sr-only">{{ __('sequences::variables.subject') }}:</span> {!! $shown->subjectPreview !!}</p>
                                @endif
                                <div class="sequence-text mt-1">{!! $links->shown($shown->bodyPreview) !!}</div>
                                <x-sequences::files :files="$shown->attachments" :links="$links" class="mt-2" />
                                @if ($shown->pending)
                                    <p class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-circle-dashed" class="size-3.5 shrink-0" />{{ __('sequences::variables.future') }}</p>
                                @endif
                                @if ($shown->unwritten)
                                    <p data-unwritten class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-sparkles" class="size-3.5 shrink-0" />{{ __('sequences::writing.unwritten') }}</p>
                                @endif
                            </div>
                        @endisset
                    </div>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-b-xl border-t border-gray-100 px-4 py-2.5 text-xs text-gray-600 sm:ps-15 dark:border-white/10 dark:text-gray-300">
                        <span class="flex min-w-0 items-center gap-1"><x-filament::icon icon="lucide-user-round" class="size-3.5 shrink-0" /><span class="truncate">{{ $members[$step->assigneeId ?? $active->owner?->id]->name ?? __('sequences::sequences.former_member') }}</span></span>
                        <span class="flex items-center gap-1"><x-filament::icon icon="lucide-alarm-clock" class="size-3.5 shrink-0" />{{ __('sequences::editor.policy') }} · {{ Step::describePolicy($step->policy, $step->mode, $active->steps[$loop->index + 1]->mode ?? null) }}</span>
                    </div>
                </article>
            </div>
        @endforeach
    @endif
</div>
