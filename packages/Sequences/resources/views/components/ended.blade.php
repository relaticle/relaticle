<x-filament::callout data-plan-ended color="warning" icon="lucide-lock" :heading="__('sequences::library.ended_heading')" :description="__('sequences::library.ended_body')">
    <x-slot name="footer">
        @if ($ended['billingUrl'])
            <x-filament::button tag="a" size="sm" :href="$ended['billingUrl']" data-subscribe>{{ __($ended['awaitsPayment'] ? 'sequences::subscribe.billing' : 'sequences::subscribe.action') }}</x-filament::button>
        @else
            <p>{{ $ended['offer'] }}</p>
        @endif
    </x-slot>
</x-filament::callout>
