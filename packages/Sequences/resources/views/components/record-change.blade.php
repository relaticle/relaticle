<x-filament::callout color="warning" icon="lucide-shield-alert" role="alert" data-record-change="{{ $change['stepId'] }}" class="mb-3"
    :heading="__('sequences::record.held')" :description="__('sequences::record.held_hint')">
    <x-slot name="footer">
        <div class="grid w-full gap-2 text-gray-700 dark:text-gray-300">
            <dl class="divide-y divide-warning-600/20 dark:divide-warning-400/30">
                @foreach ($change['fields'] as $field)
                    <div data-change-field="{{ $field['key'] }}" data-change-state="{{ $field['state'] }}" class="py-2">
                        <dt class="font-medium text-gray-950 dark:text-white">{{ $field['label'] }}</dt>
                        <dd class="mt-1 grid gap-x-3 gap-y-1 sm:grid-cols-3">
                            @foreach (['enrolled', 'current', 'proposed'] as $side)
                                <span class="min-w-0">
                                    <span class="block text-xs">{{ __('sequences::record.'.$side) }}</span>
                                    <span data-{{ $side }} @class(['block wrap-anywhere text-gray-950 dark:text-white', 'font-semibold' => $side !== 'enrolled'])>{{ $field[$side]['text'] ?? __('sequences::record.'.($side === 'proposed' ? 'cleared' : 'empty')) }}</span>
                                </span>
                            @endforeach
                        </dd>
                    </div>
                @endforeach
            </dl>
            @foreach (['change', 'hold'] as $key)
                @error($key)<p role="alert" data-change-refused class="font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
            @endforeach
            <div class="flex flex-wrap items-center gap-2">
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
    </x-slot>
</x-filament::callout>
