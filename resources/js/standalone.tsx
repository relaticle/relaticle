import { StandaloneLayout } from './components/standalone/StandaloneLayout';
import { byName, startApp, type Page } from './lib/app';

// The browser keeps the page a visitor left for another one, with a button that still waits for its answer.
window.addEventListener('pageshow', ({ persisted }) => persisted && window.location.reload());

startApp(byName(import.meta.glob<Page>(['./pages/{Auth,Onboarding}/*.tsx', '@hosted/pages/Standalone/*.tsx'])), (page) => <StandaloneLayout>{page}</StandaloneLayout>);
