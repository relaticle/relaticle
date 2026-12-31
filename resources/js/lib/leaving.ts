import { useState, type FormEvent } from 'react';
import { tellFailure } from './toast';

// For the forms that leave the page. `leave` lets the first submit out and says whether it did. Without a connection
// nothing goes out, so the page stays instead of an error page of the browser.
export function useLeaving() {
    const [isLeaving, setIsLeaving] = useState(false);

    const leave = (event: FormEvent) => {
        const isHeld = isLeaving || (!navigator.onLine && tellFailure() === false);

        if (isHeld) {
            event.preventDefault();
        } else {
            setIsLeaving(true);
        }

        return !isHeld;
    };

    return { isLeaving, leave };
}
