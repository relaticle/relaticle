<x-filament-panels::page>
    <x-email-integration::settings-layout>
        <x-filament::section
            :contained="false"
            :heading="__('filament/pages/email-inbox.tabs.templates')"
            :description="__('filament/pages/email-templates.subheading')"
        >
            <x-slot name="afterHeader">
                {{ $this->createTemplateAction }}
            </x-slot>

            @livewire('email-integration.templates-table')
        </x-filament::section>
    </x-email-integration::settings-layout>

    <x-filament-actions::modals />
</x-filament-panels::page>
