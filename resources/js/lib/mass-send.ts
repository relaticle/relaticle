import { openComposer, type Start } from './composer';
import { request } from './http';
import { showToast, tellFailure, type Toast } from './toast';

export const openMassSend = async (url: string, ids: string[]) => {
    try {
        const { draft, notice } = await request<{ draft: Start | null; notice: Toast | null }>(`${url}/mass-send`, { method: 'POST', body: { ids } });

        if (notice) {
            showToast(notice);
        }

        if (draft) {
            openComposer(draft);
        }
    } catch {
        tellFailure();
    }
};
