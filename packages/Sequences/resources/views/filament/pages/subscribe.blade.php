@use('Relaticle\Documentation\Support\DocUrl')

<x-filament-panels::page>
    <div class="@container" data-sequences-subscribe>
        <div class="mx-auto grid max-w-5xl items-center gap-10 py-2 @3xl:grid-cols-2 @3xl:gap-16 @3xl:py-14">
            <div class="max-w-md">
                <h2 class="font-display text-2xl font-semibold tracking-tight text-balance text-gray-950 @3xl:text-3xl dark:text-white">{{ __('sequences::subscribe.heading') }}</h2>
                <p class="mt-3 text-[15px] leading-6 text-pretty text-gray-600 dark:text-gray-400">{{ __('sequences::subscribe.body') }}</p>
                <p class="mt-6 text-sm font-medium text-pretty text-gray-950 dark:text-white" data-subscribe-offer>{{ $offer }}</p>

                <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">
                    @if ($billingUrl)
                        <x-filament::button tag="a" size="lg" :href="$billingUrl" :color="$awaitsPayment ? 'gray' : 'primary'" data-subscribe>
                            {{ __($awaitsPayment ? 'sequences::subscribe.billing' : 'sequences::subscribe.action') }}
                        </x-filament::button>
                    @endif
                    <x-filament::link :href="DocUrl::helpCategory('sequences')" target="_blank" color="gray" icon="lucide-arrow-up-right" icon-position="after" data-subscribe-help>
                        {{ __('sequences::subscribe.help') }}
                    </x-filament::link>
                </div>
            </div>

            @include('sequences::components.example-scene')
        </div>
    </div>
</x-filament-panels::page>
