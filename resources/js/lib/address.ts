// Changes the address without a visit. An empty value takes the name out of it.
export const writeAddress = (changed: Record<string, string | null>) => {
    const url = new URL(window.location.href);

    Object.entries(changed).forEach(([name, value]) => (value === null ? url.searchParams.delete(name) : url.searchParams.set(name, value)));

    if (url.href !== window.location.href) {
        window.history.replaceState(window.history.state, '', url);
    }
};
