import { Check } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { completeTask, reopenTask } from '../lib/related';
import { useStrings } from '../lib/strings';
import { tellFailure } from '../lib/toast';

// The tick changes at once and goes back when the server refuses it.
export function useTaskTick(url: string, isDone: boolean) {
    const t = useStrings();
    const [isTicked, setIsTicked] = useState(isDone);
    const isSaving = useRef(false);

    useEffect(() => setIsTicked(isDone), [isDone]);

    const toggle = () => {
        if (isSaving.current) {
            return;
        }

        isSaving.current = true;
        setIsTicked(!isTicked);
        (isTicked ? reopenTask(url) : completeTask(url, t))
            .catch(() => {
                setIsTicked(isTicked);
                tellFailure();
            })
            .finally(() => (isSaving.current = false));
    };

    return { isTicked, toggle };
}

export function TaskTick({ title, isTicked, onToggle }: { title: string; isTicked: boolean; onToggle: () => void }) {
    const t = useStrings();

    return (
        <button
            type="button"
            role="checkbox"
            aria-checked={isTicked}
            aria-label={`${t('ui.complete_task')}: ${title}`}
            className="z-1 mr-2 -ml-2.5 flex size-11 shrink-0 items-center justify-center self-center rounded-full outline-none focus-visible:ring-2 focus-visible:ring-ring"
            onClick={onToggle}
        >
            <span className={`flex size-6 items-center justify-center rounded-full border ${isTicked ? 'border-primary bg-primary text-primary-foreground' : 'border-gray-400 text-transparent dark:border-gray-500'}`}>
                <Check className="size-4" />
            </span>
        </button>
    );
}

export const tickedTitleLook = 'text-muted-foreground line-through';
