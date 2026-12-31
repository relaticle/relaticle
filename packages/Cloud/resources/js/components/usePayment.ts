import { router, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const ASK_EVERY = 3_000;
const LONG_WAIT = 60_000;

// Stripe sends the member back before it tells us about the payment, so the page asks until it has arrived.
// Answers whether that takes unusually long.
export function usePayment(prop: string, hasArrived: (answer: unknown) => boolean) {
    const [isLate, setIsLate] = useState(false);

    usePoll(ASK_EVERY, {
        only: [prop],
        onSuccess: ({ props }) => hasArrived(props[prop]) && router.reload(),
        onNetworkError: () => false,
        onHttpException: () => false,
    });

    useEffect(() => {
        const timer = setTimeout(() => setIsLate(true), LONG_WAIT);

        return () => clearTimeout(timer);
    }, []);

    return isLate;
}
