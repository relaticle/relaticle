import { showToast } from './toast';

declare global {
    interface Window {
        clipboardBlocked: string;
    }
}

export const tellClipboardBlocked = () => showToast({ status: 'danger', title: window.clipboardBlocked });

// Answers whether the text got there. A page without TLS has no clipboard at all.
export async function toClipboard(text: string) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        tellClipboardBlocked();

        return false;
    }
}

export async function copyText(text: string, copied: string) {
    if (await toClipboard(text)) {
        showToast({ status: 'success', title: copied });
    }
}
