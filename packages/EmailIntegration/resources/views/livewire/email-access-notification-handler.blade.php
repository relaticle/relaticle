<div>
    <x-email-integration::reader-overlay
        :email="$this->selectedEmail"
        :pending-access-requests="$this->pendingAccessRequests"
        role="dialog"
        aria-modal="true"
        :aria-label="__('filament/pages/email-inbox.reader.heading')"
        x-init="
            if (document.activeElement === document.body) {
                const target = document.querySelector('h1') ?? document.querySelector('main')
                target?.setAttribute('tabindex', '-1')
                target?.focus({ preventScroll: true })
            }
        "
        x-trap="!closing"
        layer="z-50"
    />

    <x-filament-actions::modals />
</div>
