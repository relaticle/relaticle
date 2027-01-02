@use('Relaticle\Sequences\Data\Step')

{{-- The steps sit on the points of both drawings: x and y in the wide one, nx and ny in the narrow one. --}}
<div role="img" aria-label="{{ __('sequences::subscribe.scene') }}" data-sequence-scene class="sequence-scene">
    <div aria-hidden="true">
        @foreach (['wide' => ['0 0 1024 360', 'M150 210C225 110 310 80 410 130S580 290 670 190', 'M670 190C750 240 820 240 895 190'],
            'narrow' => ['0 0 360 530', 'M64 60C64 130 296 95 296 165S64 230 64 300', 'M64 300C64 385 80 417 150 417S296 417 296 460']] as $size => [$box, $path, $rest])
            <svg viewBox="{{ $box }}" fill="none" stroke-linecap="round" class="sequence-scene-{{ $size }} absolute inset-0 size-full">
                <path d="{{ $path }}" pathLength="1" stroke-width="11" class="sequence-scene-line stroke-white/70 dark:stroke-white/5" />
                <path d="{{ $path }}" pathLength="1" stroke-width="3" class="sequence-scene-line stroke-primary-600 dark:stroke-primary-400" />
                <path d="{{ $rest }}" stroke-width="3" stroke-dasharray="0.1 11" class="stroke-primary-400 dark:stroke-primary-300/60" style="--at: 1.9s" />
            </svg>
        @endforeach

        @foreach ([
            ['kind' => 'email', 'icon' => Step::ICONS['email'], 'day' => 1, 'at' => '0s', 'place' => '--x: 14.65%; --y: 58.33%; --nx: 17.78%; --ny: 11.32%'],
            ['kind' => 'call', 'icon' => 'lucide-phone', 'day' => 3, 'at' => '0.5s', 'place' => '--x: 40.04%; --y: 36.11%; --nx: 82.22%; --ny: 31.13%'],
        ] as $step)
            <div class="sequence-scene-node" style="{{ $step['place'] }}; --at: {{ $step['at'] }}">
                <span class="relative grid size-16 place-items-center rounded-2xl bg-white text-primary-600 shadow-(--shadow-dialog) dark:bg-gray-900 dark:text-primary-300 dark:ring-1 dark:ring-white/15">
                    <x-filament::icon :icon="$step['icon']" class="size-7" />
                    <span class="absolute -end-1.5 -top-1.5 grid size-5 place-items-center rounded-full bg-success-600 text-white ring-2 ring-white dark:ring-gray-900">
                        <x-filament::icon icon="lucide-check" class="size-3" />
                    </span>
                </span>
                <span @class(['sequence-scene-label', 'sequence-scene-label-start' => $loop->last])>{{ __('sequences::subscribe.'.$step['kind']) }}
                    <span>{{ __('sequences::subscribe.day', ['number' => $step['day']]) }}</span>
                </span>
            </div>
        @endforeach

        <div class="sequence-scene-node" style="--x: 65.43%; --y: 52.78%; --nx: 17.78%; --ny: 56.6%; --at: 1.1s">
            <span class="grid size-16 place-items-center rounded-full bg-warning-300 text-xl font-semibold text-warning-950 shadow-(--shadow-dialog) ring-4 ring-white dark:ring-gray-900">MB</span>
            <span class="sequence-scene-reply" style="--at: 1.5s">{{ __('sequences::subscribe.reply') }}</span>
            <span class="sequence-scene-label sequence-scene-label-reply">{{ __('sequences::subscribe.reply_from') }}
                <span>{{ __('sequences::subscribe.stopped') }}</span>
            </span>
        </div>

        <div class="sequence-scene-node" style="--x: 87.4%; --y: 52.78%; --nx: 82.22%; --ny: 86.8%; --at: 1.9s">
            <span class="grid size-16 place-items-center rounded-2xl border-2 border-dashed border-primary-400 bg-primary-50 text-primary-500 dark:border-primary-300/50 dark:bg-gray-900 dark:text-primary-300/70">
                <x-filament::icon :icon="Step::ICONS['email']" class="size-7" />
            </span>
            <span class="sequence-scene-label sequence-scene-label-start">{{ __('sequences::subscribe.last') }}
                <span>{{ __('sequences::subscribe.day', ['number' => 5]) }}</span>
            </span>
        </div>
    </div>
</div>
