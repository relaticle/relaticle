import { Told } from './http';
import { meta, pageRequest } from './page-request';
import { isOutdated } from './version';

const MOST = 5;
const BROWSER_EXTENSION = /-extension:\/\//;

let page = '';

// Inertia tells which page is open only after it is drawn, so a page that breaks while it opens would go by the last one.
export const nameOpeningPage = (name: string) => void (page = name);

// Tells the server what broke in the script of this document: each error once, and only the first few.
export function watchPageErrors() {
    const told = new Set<string>();

    const tell = (error: unknown) => {
        // After a release a script of the old version is missing, and the member has been asked to reload.
        if (!(error instanceof Error) || error instanceof Told || error.name === 'AbortError' || isOutdated()) {
            return;
        }

        const message = `${error.name}: ${error.message}`.slice(0, 500);
        const stack = error.stack ?? message;

        if (told.has(message) || told.size === MOST || BROWSER_EXTENSION.test(stack)) {
            return;
        }

        told.add(message);
        pageRequest(meta('page-errors')?.content ?? '', { method: 'POST', body: { message, page, stack: stack.slice(0, 5000) } }).catch(() => {});
    };

    window.addEventListener('error', ({ error }) => tell(error));
    window.addEventListener('unhandledrejection', ({ reason }) => tell(reason));
}
