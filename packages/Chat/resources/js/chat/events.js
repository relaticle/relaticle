// Chat events cross between the chat scripts and the React components on the window.

export const announce = (name, detail = {}) => {
    window.dispatchEvent(new CustomEvent(name, { detail }));
};

export const hear = (name, heard) => {
    const listen = (event) => heard(event.detail);

    window.addEventListener(name, listen);

    return () => window.removeEventListener(name, listen);
};
