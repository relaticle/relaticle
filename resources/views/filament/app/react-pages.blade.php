<script data-navigate-once>
    (() => {
        const urls = @js($urls);
        const paths = (kind) => urls[kind].map((url) => new URL(url, window.location.href).pathname);
        const isReactPage = ({ pathname }) =>
            paths('pages').includes(pathname) || paths('sections').some((section) => pathname === section || (pathname.startsWith(`${section}/`) && pathname !== `${section}/import`));

        // Livewire and Inertia each own the history of their document, so a visit between them loads a new one.
        document.addEventListener('livewire:navigate', (event) => {
            if (isReactPage(event.detail.url)) {
                event.preventDefault();
                window.location.assign(event.detail.url);
            }
        });
    })();
</script>
