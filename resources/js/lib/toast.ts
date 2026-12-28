export type Toast = { status: 'success' | 'warning' | 'danger'; title: string };

type FilamentNotification = { title(title: string): FilamentNotification; status(status: string): FilamentNotification; send(): void };

declare global {
    interface Window {
        FilamentNotification?: new () => FilamentNotification;
        Livewire?: { find<Component>(id: string): Component | undefined; dispatch(event: string, detail?: object): void };
    }
}

export function showToast(toast: Toast) {
    const send = () => window.FilamentNotification && new window.FilamentNotification().title(toast.title).status(toast.status).send();

    if (window.Livewire && window.FilamentNotification) {
        send();
    } else {
        document.addEventListener('livewire:initialized', () => setTimeout(send), { once: true });
    }
}
