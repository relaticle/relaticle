import { toast, type ToastLink } from '@/components/ui/toast';
import { errorOf, Refused, Told } from './http';
import { isSessionOver } from './session';
import { isOutdated, tellOutdated } from './version';

export type Toast = { status: 'success' | 'warning' | 'danger' | 'info'; title: string; body?: string | null; action?: { label: string; run: () => void }; links?: ToastLink[]; time?: number };

declare global {
    interface Window {
        // What to say when a request fails, by its status. Filament leaves it empty while the app shows its errors.
        filamentErrorNotifications?: Record<string, { title: string; body: string }>;
    }
}

export function showToast({ status, title, body, action, links, time }: Toast) {
    const id = toast.add({
        // The same problem again renews its message, so ten clicks do not pile up ten of them.
        id: status === 'danger' ? title : undefined,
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
    if (isSessionOver()) {
        return false;
    }

    if (isOutdated()) {
        tellOutdated();

        return false;
    }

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
    } else if (!(failure instanceof Told)) {
        tellFailure();
    }
};

// Gives a form what its fields show, and says the rest.
export function fieldErrors(failure: unknown, fields: string[]) {
    const errors = failure instanceof Refused ? failure.errors : {};

    if (!fields.some((field) => errorOf(errors, field))) {
        tellProblem(failure);
    }

    return errors;
}
