import { request } from './http';
import { showToast, type Toast } from './toast';

// Keeps a workspace that was about to go. `onKept` takes the banner off the page.
export async function keepWorkspace(url: string | null, onKept: () => void) {
    const answer = await request<Toast>(`${url}/deletion`, { method: 'DELETE' });

    showToast(answer);

    if (answer.status === 'success') {
        onKept();
    }
}
