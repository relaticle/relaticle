<script data-navigate-once>
    (() => {
        const lists = @js($urls).map((url) => new URL(url, window.location.href).pathname);
        const isReactPage = ({ pathname }) => lists.some((list) => pathname === list || (pathname.startsWith(`${list}/`) && pathname !== `${list}/import`));

        // Livewire and Inertia each own the history of their document, so a visit between them loads a new one.
        document.addEventListener('livewire:navigate', (event) => {
            if (isReactPage(event.detail.url)) {
                event.preventDefault();
                window.location.assign(event.detail.url);
            }
        });
    })();
</script>
