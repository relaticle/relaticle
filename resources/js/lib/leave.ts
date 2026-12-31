import { useState } from 'react';
import { request } from './http';
import { showToast, tellFailure, type Toast } from './toast';
import { useWindowEvent } from './window-event';

// Asks the server for the page to go to, such as one to pay on, and leaves for it. The server may tell the member something instead.
export function useLeave() {
    const [isLeaving, setIsLeaving] = useState(false);

    // The browser brings a page back as it was when the member left it.
    useWindowEvent('pageshow', () => setIsLeaving(false));

    const leave = async (url: string, body: object = {}) => {
        setIsLeaving(true);

        try {
            const { url: next, notice } = await request<{ url?: string; notice?: Toast }>(url, { method: 'POST', body });

            if (next) {
                window.location.assign(next);

                return;
            }

            if (notice) {
                showToast(notice);
            }
        } catch {
            tellFailure();
        }

        setIsLeaving(false);
    };

    return { isLeaving, leave };
}
