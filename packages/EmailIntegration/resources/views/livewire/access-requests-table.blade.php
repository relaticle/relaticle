<div class="ei-access-requests">
    @if($requestId !== null)
        <div class="mb-4">
            <x-filament::link icon="lucide-arrow-left" :href="\Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage::sentUrl(filament()->getTenant())">
                {{ __('filament/pages/email-access-requests.actions.all_sent') }}
            </x-filament::link>
        </div>
    @endif

    {{ $this->table }}

    <x-filament-actions::modals />
</div>
