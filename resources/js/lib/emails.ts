export type ReplyMode = 'reply' | 'reply_all' | 'forward';

type Composer = {
    isOpen: boolean;
    openReply(email: string, mode: ReplyMode): Promise<void>;
    resumeDraftFor(email: string): Promise<void>;
    dismissInline(): Promise<void>;
};

export const composeEmail = () => window.Livewire?.dispatch('composer:open');

// The page holds one composer for replies. It moves under the email that is open and goes back when that email closes,
// because Livewire drops a component whose element leaves the page.
export function borrowComposer(place: HTMLElement) {
    const home = document.querySelector('[data-page-composer]');
    const element = home?.firstElementChild;
    const composer = window.Livewire?.find<Composer>(element?.getAttribute('wire:id') ?? '');

    if (!home || !element || !composer) {
        return null;
    }

    place.append(element);

    return {
        composer,
        giveBack: () => {
            home.append(element);
            void composer.dismissInline();
        },
    };
}

export const REQUESTS_CHANGED = 'inbox-requests:changed';

// The bell counts the open requests as well.
export const tellRequestsChanged = () => {
    window.Livewire?.dispatch(REQUESTS_CHANGED);
    window.Livewire?.dispatch('databaseNotificationsSent');
};
