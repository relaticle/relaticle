import { toast } from '@/components/ui/toast';

declare global {
    interface Window {
        sessionOver: { title: string; body: string; label: string; url: string };
    }
}

const NOTICE = 'session-over';

let isOver = false;

export const isSessionOver = () => isOver;

// The page stays as it is, so nothing a member typed is lost: a sign-in in another tab lets the next save through.
export function tellSessionOver() {
    const { title, body, label, url } = window.sessionOver;

    isOver = true;
    toast.add({ id: NOTICE, title, description: body, type: 'warning', priority: 'high', timeout: 0, data: { links: [{ label, url }] } });
}

export function continueSession() {
    if (isOver) {
        isOver = false;
        toast.close(NOTICE);
    }
}
