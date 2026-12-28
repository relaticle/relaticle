<script data-navigate-once>
    (() => {
        const companies = @js($companiesPath);
        const isReactPage = ({ pathname }) => pathname === companies
            || (pathname.startsWith(`${companies}/`) && pathname !== `${companies}/import`);

        // Livewire and Inertia each own the history of their document, so a visit between them loads a new one.
        document.addEventListener('livewire:navigate', (event) => {
            if (isReactPage(event.detail.url) || isReactPage(window.location)) {
                event.preventDefault();
                window.location.assign(event.detail.url);
            }
        });
    })();
</script>
