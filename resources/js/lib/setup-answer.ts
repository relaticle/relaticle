import { router } from '@inertiajs/react';
import { useState } from 'react';
import { request } from './http';
import { fieldErrors } from './toast';

const STEP = ['step', 'question'];

// Reads the step again without a word when that fails, because the next time is near.
export const pollStep = () => router.reload({ only: STEP, onNetworkError: () => false, onHttpException: () => false });

// Sends the answer of one step. The server says where the setup goes on: at another address, or on this page.
export function useSetupAnswer(fields: string[] = []) {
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
            setErrors(fieldErrors(failure, fields));

            setIsBusy(false);

            return false;
        }
    };

    return { send, errors, setErrors, isBusy };
}
