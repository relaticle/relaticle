// Chat events cross between scripts, React and Livewire components. Livewire's own dispatch also reaches
// plain window listeners, so one listener hears a sender from any of them.

export const announce = (name, detail = {}) => {
    if (window.Livewire?.dispatch) {
        window.Livewire.dispatch(name, detail);

        return;
    }

    window.dispatchEvent(new CustomEvent(name, { detail }));
};

export const hear = (name, heard) => {
    const listen = (event) => heard(event.detail);

    window.addEventListener(name, listen);

    return () => window.removeEventListener(name, listen);
};
