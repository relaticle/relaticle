const REST = 1_500;

// Runs what the page a member asked for should not wait for.
export function whenAtRest(run: () => void) {
    const start = () => setTimeout(run, REST);

    if (document.readyState === 'complete') {
        start();
    } else {
        window.addEventListener('load', start, { once: true });
    }
}
