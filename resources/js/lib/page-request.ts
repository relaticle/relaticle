export type Options = { method?: 'GET' | 'POST' | 'PUT' | 'DELETE'; body?: object; signal?: AbortSignal; redirect?: RequestRedirect };

const SESSION_CHANGED = 419;

export const meta = (name: string) => document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`);

export const csrfToken = () => meta('csrf-token')?.content ?? '';

// A sign-in in another tab brings a new token, and the server sends it along when it refuses the old one. Says whether the
// request is worth another try. Another request may have brought the new token since this one left with the old one.
export function renewToken(refusal: string, sent: string | undefined) {
    const tag = meta('csrf-token');
    const token = refusal.startsWith('{') ? (JSON.parse(refusal) as { token?: string }).token : undefined;

    if (!tag || !token || token === sent) {
        return false;
    }

    tag.content = token;

    return true;
}

// The address of a chat names no workspace, and another tab may have opened another one since. A page of the old panel has no
// such tag.
const headers = () => ({ Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), 'X-Workspace': meta('workspace')?.content ?? '' });

export async function pageRequest(url: string, { method = 'GET', body, signal, redirect }: Options = {}): Promise<Response> {
    const isUpload = body instanceof FormData;
    const token = csrfToken();
    const send = () =>
        fetch(url, {
            method,
            signal,
            redirect,
            headers: { ...headers(), ...(body && !isUpload ? { 'Content-Type': 'application/json' } : {}) },
            body: isUpload ? body : body && JSON.stringify(body),
        });

    const response = await send();

    return response.status === SESSION_CHANGED && renewToken(await response.clone().text(), token) ? send() : response;
}
