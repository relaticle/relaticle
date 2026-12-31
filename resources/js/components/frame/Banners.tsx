import { Trash, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import type { MemberSession } from '../../lib/frame';
import { csrfToken, request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, type Toast } from '../../lib/toast';
import { QuestionDialog } from '../Questions';

// What a member has to know on every page: that support is signed in as them, and that the workspace is about to go.
export function Banners({ url, deletion, impersonated, onKept }: Pick<MemberSession, 'deletion' | 'impersonated'> & { url: string | null; onKept: () => void }) {
    const t = useStrings();
    const [isAsking, setIsAsking] = useState(false);

    const keepWorkspace = async () => {
        const answer = await request<Toast>(`${url}/deletion`, { method: 'DELETE' });

        showToast(answer);

        if (answer.status === 'success') {
            onKept();
        }
    };

    return (
        <>
            {impersonated && (
                <div className="flex shrink-0 items-center justify-between gap-3 border-b border-amber-300 bg-amber-100 px-3 py-1.5 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/15 dark:text-amber-200">
                    <p className="flex min-w-0 items-center gap-1.5">
                        <TriangleAlert className="size-4 shrink-0" />
                        <span className="truncate">{impersonated.text}</span>
                    </p>
                    <form method="POST" action={impersonated.stopUrl} className="shrink-0">
                        <input type="hidden" name="_token" value={csrfToken()} />
                        <input type="hidden" name="_method" value="DELETE" />
                        <button type="submit" className="font-medium underline underline-offset-2">
                            {t('impersonation.stop')}
                        </button>
                    </form>
                </div>
            )}
            {deletion && (
                <div className="flex shrink-0 items-center justify-between gap-3 border-b border-danger-200 bg-danger-50 px-4 py-2 text-xs font-medium text-danger-800 dark:border-danger-400/20 dark:bg-danger-400/6 dark:text-danger-300">
                    <p className="flex min-w-0 items-center gap-2">
                        <Trash className="size-4 shrink-0 text-danger-500 dark:text-danger-400" />
                        {deletion.text}
                    </p>
                    {deletion.canCancel && (
                        <Button variant="link" size="xs" className="h-4 px-0 text-danger-700 max-sm:-my-2 max-sm:h-11 dark:text-danger-400" onClick={() => setIsAsking(true)}>
                            {t('deletion.cancel')}
                        </Button>
                    )}
                </div>
            )}
            {isAsking && <QuestionDialog question={{ title: t('deletion.heading'), body: t('deletion.notice'), submit: t('ui.confirm'), run: keepWorkspace }} onClose={() => setIsAsking(false)} />}
        </>
    );
}
