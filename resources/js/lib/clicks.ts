// The press that ends a drag still clicks what it lands on.
export const swallowNextClick = () => {
    const swallow = (event: MouseEvent) => {
        event.preventDefault();
        event.stopPropagation();
    };

    window.addEventListener('click', swallow, { capture: true, once: true });
    setTimeout(() => window.removeEventListener('click', swallow, true));
};

// The second press of a double-click lands on what the first one uncovered, such as the row link behind a closed menu.
export const swallowDoubleClickTail = () => {
    const swallow = (event: MouseEvent) => {
        if (event.detail >= 2) {
            event.preventDefault();
            event.stopPropagation();
        }
    };

    window.addEventListener('click', swallow, { capture: true });
    window.addEventListener('dblclick', swallow, { capture: true });
    setTimeout(() => {
        window.removeEventListener('click', swallow, true);
        window.removeEventListener('dblclick', swallow, true);
    }, 500);
};
