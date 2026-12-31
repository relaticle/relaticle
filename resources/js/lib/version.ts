import { toast } from '@/components/ui/toast';

declare global {
    interface Window {
        outdated: { title: string; body: string; label: string };
    }
}

const NOTICE = 'outdated';
const LEAVES_WITHIN = 1000;

let isOld = false;

export const isOutdated = () => isOld;

// A script or an address of this page is gone after a release. The page stays, so a member first keeps what they typed.
export function tellOutdated() {
    const { title, body, label } = window.outdated;

    isOld = true;
    toast.add({ id: NOTICE, title, description: body, type: 'warning', priority: 'high', timeout: 0, actionProps: { children: label, onClick: () => window.location.reload() } });
}

// Inertia loads the new version itself when a member opens a page. After a read in the background it says nothing.
export const tellOutdatedUnlessLeaving = () => window.setTimeout(tellOutdated, LEAVES_WITHIN);
