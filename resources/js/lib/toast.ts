export type Toast = { status: 'success' | 'warning' | 'danger'; title: string; body?: string };

type FilamentNotification = { title(title: string): FilamentNotification; body(body?: string): FilamentNotification; status(status: string): FilamentNotification; send(): void };

declare global {
    interface Window {
        FilamentNotification?: new () => FilamentNotification;
        // What to say when a request fails, by its status. Filament leaves it empty while the app shows its errors.
        filamentErrorNotifications?: Record<string, { title: string; body: string }>;
        Livewire?: { find<Component>(id: string): Component | undefined; dispatch(event: string, detail?: object): void };
    }
}

export function showToast(toast: Toast) {
    const send = () => window.FilamentNotification && new window.FilamentNotification().title(toast.title).body(toast.body).status(toast.status).send();

    if (window.Livewire && window.FilamentNotification) {
        send();
    } else {
        document.addEventListener('livewire:initialized', () => setTimeout(send), { once: true });
    }
}

// Answers false once the reader has been told, so Inertia leaves the failure to us.
export function tellFailure() {
    const failure = window.filamentErrorNotifications?.[''];

    if (failure) {
        showToast({ status: 'danger', title: failure.title, body: failure.body });

        return false;
    }
}
