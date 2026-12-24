@use('Relaticle\Sequences\Data\Step')

@php
    $steps = [
        ['kind' => 'email', 'at' => 1],
        ['kind' => 'call', 'at' => 3],
    ];
@endphp

<div role="img" aria-label="{{ __('sequences::subscribe.scene') }}" data-sequence-scene
    class="sequence-scene mx-auto w-full max-w-md rounded-2xl bg-primary-50 p-5 ring-1 ring-primary-100 ring-inset @3xl:p-8 dark:bg-primary-500/10 dark:ring-primary-400/15">
    <div aria-hidden="true">
        <div class="flex items-center gap-3 ps-3">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-success-100 text-xs font-semibold text-success-800 dark:bg-success-400/20 dark:text-success-300">MB</span>
            <span class="min-w-0">
                <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">Maya Brooks</span>
                <span class="sequence-hint block truncate">Birch Hardware</span>
            </span>
        </div>

        @foreach ($steps as $step)
            <div class="sequence-scene-wait" style="--at: {{ $step['at'] }}">
                @unless ($loop->first)
                    <span>{{ __('sequences::subscribe.wait') }}</span>
                @endunless
            </div>
            <div class="sequence-card flex items-start gap-3 p-3 shadow-xs" style="--at: {{ $step['at'] }}">
                <span class="sequence-marker size-8"><x-filament::icon :icon="Step::ICONS[$step['kind']]" class="size-4" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-gray-950 dark:text-white">{{ __('sequences::subscribe.'.$step['kind']) }}</span>
                    <span class="sequence-hint block">{{ __('sequences::subscribe.'.$step['kind'].'_by') }}</span>
                    @if ($step['kind'] === 'email')
                        <span class="mt-2 block border-t border-gray-100 pt-2 text-xs leading-5 text-pretty text-gray-600 dark:border-white/10 dark:text-gray-400">{{ __('sequences::subscribe.email_text') }}</span>
                    @endif
                </span>
                <x-filament::icon icon="lucide-circle-check" class="size-5 shrink-0 text-success-600 dark:text-success-400" />
            </div>
        @endforeach

        <div class="sequence-scene-wait" style="--at: 5"></div>
        <div class="flex items-start gap-3 ps-3" style="--at: 5">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-success-100 text-xs font-semibold text-success-800 dark:bg-success-400/20 dark:text-success-300">MB</span>
            <span class="min-w-0 flex-1 rounded-xl rounded-ss-sm bg-primary-600 px-3 py-2.5 text-white shadow-md">
                <span class="block text-xs font-medium text-primary-100">{{ __('sequences::subscribe.reply_from') }}</span>
                <span class="block text-sm text-pretty">{{ __('sequences::subscribe.reply') }}</span>
            </span>
        </div>

        <div class="sequence-scene-stop" style="--at: 7"><span>{{ __('sequences::subscribe.stopped') }}</span></div>
        <div class="flex items-center gap-3 rounded-xl border border-dashed border-gray-300 p-3 dark:border-white/20" style="--at: 7">
            <span class="grid size-8 shrink-0 place-items-center rounded-md text-gray-400 ring-1 ring-gray-300 ring-inset dark:text-gray-500 dark:ring-white/20"><x-filament::icon :icon="Step::ICONS['email']" class="size-4" /></span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-medium text-gray-500 line-through dark:text-gray-400">{{ __('sequences::subscribe.last') }}</span>
                <span class="sequence-hint block">{{ __('sequences::subscribe.last_by') }}</span>
            </span>
        </div>
    </div>
</div>
