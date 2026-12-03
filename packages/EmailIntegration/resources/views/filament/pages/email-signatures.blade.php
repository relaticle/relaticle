<x-filament-panels::page>
    <x-email-integration::settings-layout>
        <x-filament::section
            :contained="false"
            :heading="__('filament/pages/email-signatures.title')"
            :description="__('filament/pages/email-signatures.subheading')"
        >
            <x-slot name="afterHeader">
                {{ $this->createSignatureAction }}
            </x-slot>

            <div class="space-y-3">

            @forelse($this->signatures as $signature)
                <div class="flex items-start justify-between gap-4 rounded-lg max-sm:flex-col border border-gray-200 p-4 dark:border-gray-700">
                    <div class="min-w-0 flex-1 space-y-1 max-sm:w-full">
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $signature->name }}</p>
                            @if ($signature->is_default)
                                <x-filament::badge color="success" size="sm">{{ __('filament/pages/email-signatures.default_badge') }}</x-filament::badge>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $signature->connectedAccount?->email_address }}
                        </p>
                        <div class="prose prose-xs dark:prose-invert mt-2 max-w-none rounded border border-gray-100 bg-gray-50 px-3 py-2 text-xs dark:border-gray-700 dark:bg-gray-800">
                            {!! app(\Relaticle\EmailIntegration\Services\HtmlSanitizerService::class)->sanitizeRichText($signature->content_html) !!}
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        {{ ($this->editSignatureAction)(['signature_id' => $signature->id]) }}
                        {{ ($this->deleteSignatureAction)(['signature_id' => $signature->id]) }}
                    </div>
                </div>
            @empty
                <x-filament::empty-state
                    icon="lucide-signature"
                    :heading="__('filament/pages/email-signatures.empty_heading')"
                    :description="__('filament/pages/email-signatures.empty', ['action' => __('filament/pages/email-signatures.actions.create')])"
                    class="rounded-xl border border-gray-200 dark:border-white/10"
                />
            @endforelse
            </div>
        </x-filament::section>
    </x-email-integration::settings-layout>

    <x-filament-actions::modals />
</x-filament-panels::page>
