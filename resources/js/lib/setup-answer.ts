import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Refused, request } from './http';
import { tellFailure } from './toast';

const STEP = ['step', 'question'];

// Reads the step again without a word when that fails, because the next time is near.
export const pollStep = () => router.reload({ only: STEP, onNetworkError: () => false, onHttpException: () => false });

// Sends the answer of one step. The server says where the setup goes on: at another address, or on this page.
export function useSetupAnswer() {
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);

    const send = async (url: string, method: 'POST' | 'PUT' | 'DELETE', body?: object) => {
        if (isBusy) {
            return false;
        }

        setIsBusy(true);

        try {
            const { url: next } = await request<{ url?: string | null }>(url, { method, body });

            if (next) {
                window.location.assign(next);
            } else {
                router.reload({ only: STEP, onFinish: () => setIsBusy(false) });
            }

            return true;
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }

            setIsBusy(false);

            return false;
        }
    };

    return { send, errors, setErrors, isBusy };
}
