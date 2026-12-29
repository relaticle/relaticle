import { toast, type ToastLink } from '@/components/ui/toast';
import { Refused } from './http';

export type Toast = { status: 'success' | 'warning' | 'danger'; title: string; body?: string | null; action?: { label: string; run: () => void }; links?: ToastLink[]; time?: number };

declare global {
    interface Window {
        // What to say when a request fails, by its status. Filament leaves it empty while the app shows its errors.
        filamentErrorNotifications?: Record<string, { title: string; body: string }>;
        Livewire?: { find<Component>(id: string): Component | undefined; dispatch(event: string, detail?: object): void; dispatchTo(component: string, event: string, detail?: object): void };
    }
}

export function showToast({ status, title, body, action, links, time }: Toast) {
    const id = toast.add({
        title,
        description: body,
        type: status === 'danger' ? 'error' : status,
        priority: status === 'danger' ? 'high' : 'low',
        timeout: links ? 0 : time,
        data: { links },
        actionProps: action && {
            children: action.label,
            onClick: () => {
                toast.close(id);
                action.run();
            },
        },
    });
}

// Answers false once the reader has been told, so Inertia leaves the failure to us.
export function tellFailure() {
    const failure = window.filamentErrorNotifications?.[''];

    if (failure) {
        showToast({ status: 'danger', title: failure.title, body: failure.body });

        return false;
    }
}

// Says why the server refused something, when it said why.
export const tellProblem = (failure: unknown) => {
    if (failure instanceof Refused) {
        showToast({ status: 'danger', title: Object.values(failure.errors)[0] ?? '' });
    } else {
        tellFailure();
    }
};
