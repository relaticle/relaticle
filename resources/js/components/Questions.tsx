import { useState } from 'react';
import { QUESTION_ASKED, type Question } from '../lib/ask';
import { useStrings } from '../lib/strings';
import { tellProblem } from '../lib/toast';
import { useWindowEvent } from '../lib/window-event';
import { Dialog } from './Dialog';

// Shows what `ask()` asks from anywhere on the page.
export function Questions() {
    const [question, setQuestion] = useState<Question | null>(null);

    useWindowEvent<Question>(QUESTION_ASKED, setQuestion);

    return question && <QuestionDialog question={question} onClose={() => setQuestion(null)} />;
}

// A window that asks something itself draws this inside, so an answer does not close the window as well.
export function QuestionDialog({ question, onClose }: { question: Question; onClose: () => void }) {
    const t = useStrings();
    const [busy, setBusy] = useState(false);

    const answer = async () => {
        setBusy(true);

        try {
            await question.run();
        } catch (failure) {
            tellProblem(failure);
        }

        setBusy(false);
        onClose();
    };

    return <Dialog heading={question.title} description={question.body ?? t('ui.are_you_sure')} submit={question.submit} cancel={question.keep} tone={question.tone} busy={busy} onSubmit={() => void answer()} onClose={onClose} />;
}
