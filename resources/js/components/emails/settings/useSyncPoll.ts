import { usePoll } from '@inertiajs/react';
import { useEffect } from 'react';

const POLL_EVERY = 10_000;

// Reads the state of a mailbox again while something is on its way. A try that fails stays quiet, for the next one follows.
export function useSyncPoll(isSyncing: boolean, only: string[]) {
    const { start, stop } = usePoll(POLL_EVERY, { only, onNetworkError: () => false, onHttpException: () => false }, { autoStart: false });

    useEffect(() => {
        if (isSyncing) {
            start();
        }

        return stop;
    }, [isSyncing, start, stop]);
}
