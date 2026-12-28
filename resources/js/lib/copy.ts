import { showToast } from './toast';

export const copyText = (text: string, copied: string) => void navigator.clipboard.writeText(text).then(() => showToast({ status: 'success', title: copied }));
