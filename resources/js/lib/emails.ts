export type ReplyMode = 'reply' | 'reply_all' | 'forward';

export const REQUESTS_CHANGED = 'inbox-requests:changed';

// The bell counts the open requests as well.
export const tellRequestsChanged = () => {
    window.Livewire?.dispatch(REQUESTS_CHANGED);
    window.Livewire?.dispatch('databaseNotificationsSent');
};
