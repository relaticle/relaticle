@use('Relaticle\Documentation\Support\DocUrl')

<x-filament-panels::page>
    <div class="@container" data-sequences-subscribe>
        <div class="mx-auto max-w-5xl py-2 @3xl:py-8 max-sm:py-0!">
            <div class="mx-auto flex max-w-xl flex-col items-center text-center">
                <h2 class="font-display text-2xl font-semibold tracking-tight text-balance text-gray-950 @3xl:text-3xl dark:text-white">{{ __('sequences::subscribe.heading') }}</h2>
                <p class="mt-3 text-[15px] leading-6 text-balance text-gray-600 dark:text-gray-400">{{ __('sequences::subscribe.body') }}</p>

                <p class="mt-5 text-sm font-medium text-balance text-gray-950 dark:text-white" data-subscribe-offer>{{ $offer }}</p>
                <div class="mt-5 flex w-full flex-wrap items-center justify-center gap-x-5 gap-y-1 max-sm:max-w-sm max-sm:flex-col">
                    @if ($billingUrl)
                        <x-filament::button tag="a" size="lg" :href="$billingUrl" :color="$awaitsPayment ? 'gray' : 'primary'" data-subscribe class="max-sm:min-h-12 max-sm:w-full max-sm:rounded-xl max-sm:text-base">
                            {{ __($awaitsPayment ? 'sequences::subscribe.billing' : 'sequences::subscribe.action') }}
                        </x-filament::button>
                    @endif
                    <x-filament::link :href="DocUrl::helpCategory('sequences')" target="_blank" color="gray" icon="lucide-arrow-up-right" icon-position="after" data-subscribe-help class="pointer-coarse:py-3">
                        {{ __('sequences::subscribe.help') }}
                    </x-filament::link>
                </div>
            </div>

            @include('sequences::components.example-scene')
        </div>
    </div>
</x-filament-panels::page>
