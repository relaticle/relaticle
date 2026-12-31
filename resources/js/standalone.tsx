import { StandaloneLayout } from './components/standalone/StandaloneLayout';
import { byName, startApp, type Page } from './lib/app';

// The browser keeps the page a visitor left for another one, with a button that still waits for its answer.
// A reload would send a form again, so it asks for the address.
window.addEventListener('pageshow', ({ persisted }) => persisted && window.location.replace(window.location.pathname + window.location.search));

// Inertia draws the page somebody goes Back to as it was. The server just answered with a newer one, and only its token counts.
window.history.replaceState({ ...window.history.state, page: undefined }, '');

startApp(byName(import.meta.glob<Page>(['./pages/{Auth,Onboarding,Steps}/*.tsx', '@hosted/pages/Standalone/*.tsx'])), (page) => <StandaloneLayout>{page}</StandaloneLayout>);
