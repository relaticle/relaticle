<div role="alert" data-record-change="{{ $change['stepId'] }}" class="mb-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
    <p class="flex items-center gap-2 font-medium"><x-filament::icon icon="lucide-shield-alert" class="size-4 shrink-0" />{{ __('sequences::record.held') }}</p>
    <p class="mt-1">{{ __('sequences::record.held_hint') }}</p>
    <dl class="mt-2 divide-y divide-amber-200 dark:divide-amber-500/20">
        @foreach ($change['fields'] as $field)
            <div data-change-field="{{ $field['key'] }}" data-change-state="{{ $field['state'] }}" class="py-2">
                <dt class="font-medium text-amber-950 dark:text-amber-50">{{ $field['label'] }}</dt>
                <dd class="mt-1 grid gap-x-3 gap-y-1 sm:grid-cols-3">
                    @foreach (['enrolled', 'current', 'proposed'] as $side)
                        <span class="min-w-0">
                            <span class="block text-xs">{{ __('sequences::record.'.$side) }}</span>
                            <span data-{{ $side }} @class(['block wrap-anywhere text-amber-950 dark:text-amber-50', 'font-semibold' => $side !== 'enrolled'])>{{ $field[$side]['text'] ?? __('sequences::record.'.($side === 'proposed' ? 'cleared' : 'empty')) }}</span>
                        </span>
                    @endforeach
                </dd>
            </div>
        @endforeach
    </dl>
    @foreach (['change', 'hold'] as $key)
        @error($key)<p role="alert" data-change-refused class="mt-1 font-medium">{{ $message }}</p>@enderror
    @endforeach
    <div class="mt-2 flex flex-wrap items-center gap-2">
        @if ($change['canConfirm'])
            <x-filament::button size="sm" data-confirm-change wire:loading.attr="disabled"
                wire:click="confirmChange('{{ $enrollment->id }}', '{{ $change['stepId'] }}', '{{ $change['seen'] }}')">
                {{ __('sequences::record.confirm') }}
            </x-filament::button>
            <p class="text-xs">{{ __('sequences::record.skip_hint') }}</p>
        @else
            <p>{{ __('sequences::record.confirm_owner') }}</p>
        @endif
    </div>
</div>
