import { StandaloneLayout } from './components/standalone/StandaloneLayout';
import { byName, startApp, type Page } from './lib/app';

// The browser keeps the page a visitor left for another one, with a button that still waits for its answer.
// A reload would send a form again, so it asks for the address.
window.addEventListener('pageshow', ({ persisted }) => persisted && window.location.replace(window.location.pathname + window.location.search));

startApp(byName(import.meta.glob<Page>(['./pages/{Auth,Onboarding,Steps}/*.tsx', '@hosted/pages/Standalone/*.tsx'])), (page) => <StandaloneLayout>{page}</StandaloneLayout>);
