type Options = {
    sitekey: string;
    action: string;
    appearance: 'interaction-only';
    theme: 'light' | 'dark';
    callback: (token: string) => void;
    'before-interactive-callback': () => void;
    'after-interactive-callback': () => void;
    'expired-callback': () => void;
    'timeout-callback': () => void;
    'error-callback': () => void;
    'unsupported-callback': () => void;
};

export type Turnstile = { render: (place: HTMLElement, options: Options) => string; reset: (widget: string) => void; remove: (widget: string) => void };

declare global {
    interface Window {
        turnstile?: Turnstile;
    }
}

const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

let loading: Promise<Turnstile> | null = null;

// A blocked script may load on a second try, so a failure is not kept.
export const loadTurnstile = () =>
    (loading ??= new Promise<Turnstile>((resolve, reject) => {
        const script = Object.assign(document.createElement('script'), { src: SCRIPT, async: true });

        script.addEventListener('load', () => (window.turnstile ? resolve(window.turnstile) : reject(new Error('Turnstile loaded nothing.'))));
        script.addEventListener('error', () => reject(new Error('Turnstile did not load.')));
        document.head.append(script);
    }).catch((failure: unknown) => {
        loading = null;

        throw failure;
    }));
