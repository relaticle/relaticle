import { Check, Clipboard, Clock, Sparkles, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import type { Summary } from './types';

const COPIED_FOR = 2000;

export function SummaryDialog({ url, onClose }: { url: string; onClose: () => void }) {
    const t = useStrings();
    const [summary, setSummary] = useState<Summary | null>(null);
    const [isCopied, setIsCopied] = useState(false);
    const words = 'record_emails.actions.summarize_thread';

    useEffect(() => {
        const load = new AbortController();

        request<Summary>(`${url}/summary`, { method: 'POST', signal: load.signal })
            .then(setSummary)
            .catch(() => {
                if (!load.signal.aborted) {
                    tellFailure();
                    onClose();
                }
            });

        return () => load.abort();
    }, [url]);

    useEffect(() => {
        const timer = isCopied ? setTimeout(() => setIsCopied(false), COPIED_FOR) : 0;

        return () => clearTimeout(timer);
    }, [isCopied]);

    const copy = () => void navigator.clipboard.writeText(summary?.text ?? '').then(() => setIsCopied(true));

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent showCloseButton={false} aria-busy={summary === null} className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-lg">
                <DialogHeader className="pr-8">
                    <DialogTitle className="flex items-center gap-2">
                        <Sparkles className="size-4 text-muted-foreground" />
                        {t(`${words}.modal_heading`)}
                    </DialogTitle>
                    <DialogClose render={<Button variant="ghost" size="icon-sm" tabIndex={-1} aria-label={t('ui.close')} className="absolute top-2 right-2 text-muted-foreground max-sm:size-11" />}>
                        <X />
                    </DialogClose>
                </DialogHeader>
                <div className="flex flex-col gap-3 overflow-y-auto" aria-live="polite">
                    {summary === null && (
                        <div className="flex flex-col gap-2.5 rounded-lg bg-muted p-4">
                            <Skeleton className="h-3 w-full bg-foreground/10" />
                            <Skeleton className="h-3 w-11/12 bg-foreground/10" />
                            <Skeleton className="h-3 w-2/3 bg-foreground/10" />
                        </div>
                    )}
                    {summary && (
                        <p className={`rounded-lg p-4 text-sm leading-relaxed max-sm:text-base ${summary.isFailed ? 'bg-destructive/10 text-destructive' : 'bg-muted'} ${summary.text || summary.isFailed ? '' : 'text-muted-foreground'}`}>{summary.text ?? summary.note}</p>
                    )}
                    {summary?.text && (
                        <div className="flex items-center justify-between text-xs text-muted-foreground max-sm:text-sm">
                            <span className="flex items-center gap-2">
                                <Clock className="size-4" />
                                {summary.note}
                            </span>
                            <Button variant="ghost" size="sm" tabIndex={0} className={`max-sm:h-11 ${isCopied ? 'text-emerald-600 dark:text-emerald-400' : ''}`} onClick={copy}>
                                {isCopied ? <Check /> : <Clipboard />}
                                {t(isCopied ? `${words}.copied` : `${words}.copy`)}
                            </Button>
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <DialogClose render={<Button variant="outline" className="max-sm:h-11 max-sm:text-base" />}>{t('ui.close')}</DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
