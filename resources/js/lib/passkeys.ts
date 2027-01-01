export type PasskeyRoutes = { options: string; submit: string };

// Loaded by the few who press the button.
const load = async () => (await import('@laravel/passkeys')).Passkeys;

// Safari's engine on Linux names passkeys but has nothing to ask for one.
export const canUsePasskeys = () => typeof window.PublicKeyCredential === 'function' && Boolean(navigator.credentials);

export const isCancelled = (failure: unknown) => failure instanceof Error && failure.name === 'UserCancelledError';

// Answers with the page that comes next.
export const provePasskey = async (routes: PasskeyRoutes) => (await (await load()).verify({ routes })) as { confirmed: boolean; redirect: string };

export async function confirmWithPasskey(routes: PasskeyRoutes) {
    const { confirmed, redirect } = await provePasskey(routes);

    // Two-factor authentication asks for its code on a page of its own.
    if (!confirmed) {
        window.location.assign(redirect);
        await new Promise(() => {});
    }
}

export const registerPasskey = async (fallback: string) => (await load()).register({ name: deviceLabel() ?? fallback });

const BROWSERS: [RegExp, string][] = [
    [/Edg\//, 'Edge'],
    [/OPR\//, 'Opera'],
    [/Firefox\//, 'Firefox'],
    [/Chrome\//, 'Chrome'],
    [/Safari\//, 'Safari'],
];
const PLATFORMS: [RegExp, string][] = [
    [/iPhone|iPad|iPod/, 'iOS'],
    [/Android/, 'Android'],
    [/Mac OS X/, 'macOS'],
    [/Windows/, 'Windows'],
    [/Linux/, 'Linux'],
];

const nameIn = (names: [RegExp, string][]) => names.find(([pattern]) => pattern.test(navigator.userAgent))?.[1];

// Such as "Chrome on macOS". The list shows the real authenticator beside it.
function deviceLabel() {
    const known = [nameIn(BROWSERS), nameIn(PLATFORMS)].filter((name) => name !== undefined);

    return known.length > 0 ? known.join(' on ') : null;
}
