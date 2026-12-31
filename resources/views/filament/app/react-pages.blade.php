<script data-navigate-once>
    (() => {
        const pages = @js($pages).map((pattern) => new RegExp(pattern));

        // Livewire and Inertia each own the history of their document, so a visit between them loads a new one.
        document.addEventListener('livewire:navigate', (event) => {
            if (pages.some((page) => page.test(event.detail.url.pathname))) {
                event.preventDefault();
                window.location.assign(event.detail.url);
            }
        });
    })();
</script>
