<x-filament-widgets::widget>
    <x-filament::callout
        :color="$unsafe ? 'danger' : 'info'"
        :icon="$unsafe ? 'lucide-shield-alert' : 'lucide-circle-arrow-up'"
        :heading="__($unsafe ? 'instance.update.security_heading' : 'instance.update.heading', ['latest' => $latest])"
        :description="__($unsafe ? 'instance.update.security_description' : 'instance.update.description', ['current' => $current])"
    >
        <x-slot name="footer">
            <x-filament::link :href="$upgradeUrl" target="_blank" icon="lucide-external-link" icon-position="after">
                {{ __('instance.update.upgrade') }}
            </x-filament::link>
        </x-slot>
    </x-filament::callout>
</x-filament-widgets::widget>
