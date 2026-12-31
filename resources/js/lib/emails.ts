export type ReplyMode = 'reply' | 'reply_all' | 'forward';

export const REQUESTS_CHANGED = 'inbox-requests:changed';
export const NOTIFICATIONS_CHANGED = 'databaseNotificationsSent';

// The bell counts the open requests as well.
export const tellRequestsChanged = () => {
    window.dispatchEvent(new CustomEvent(REQUESTS_CHANGED));
    window.dispatchEvent(new CustomEvent(NOTIFICATIONS_CHANGED));
};
