import { useState } from 'react';
import { QUESTION_ASKED, type Question } from '../lib/ask';
import { useStrings } from '../lib/strings';
import { tellFailure } from '../lib/toast';
import { useWindowEvent } from '../lib/window-event';
import { Dialog } from './Dialog';

// Shows what `ask()` asks from anywhere on the page.
export function Questions() {
    const t = useStrings();
    const [question, setQuestion] = useState<Question | null>(null);
    const [busy, setBusy] = useState(false);

    useWindowEvent<Question>(QUESTION_ASKED, setQuestion);

    if (!question) {
        return null;
    }

    const answer = async () => {
        setBusy(true);

        try {
            await question.run();
        } catch {
            tellFailure();
        }

        setBusy(false);
        setQuestion(null);
    };

    return <Dialog heading={question.title} description={question.body ?? t('ui.are_you_sure')} submit={question.submit} tone={question.tone} busy={busy} onSubmit={() => void answer()} onClose={() => setQuestion(null)} />;
}
