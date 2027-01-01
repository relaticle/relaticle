import { router } from '@inertiajs/react';
import { cn } from 'cn';
import { ArrowDownLeft, Check, CircleCheck, Ellipsis, RefreshCw, Trash } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useFramePage, type Guide as GuideState } from '../../lib/frame';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { isEscape, useWindowKey } from '../../lib/window-event';
import { PathIcon } from '../PathIcon';
import { QuestionDialog } from '../Questions';

const OPEN = 'activation-checklist:open';
const SYNC_READ_EVERY = 30_000;

const wasOpen = () => {
    try {
        return (localStorage.getItem(OPEN) ?? String(!isPhone())) === 'true';
    } catch {
        return !isPhone();
    }
};

// The first steps in a new workspace. It stays open while the member works, until they close it. It opens over the
// sidebar, or below its row on the Home of a phone.
export function Guide({ guide, isInPage = false }: { guide: GuideState; isInPage?: boolean }) {
    const t = useStrings();
    const id = useId();
    const { frame } = useFramePage();
    const [isOpen, setIsOpen] = useState(wasOpen);
    const [isToggled, setIsToggled] = useState(false);
    const [isAsking, setIsAsking] = useState(false);
    const { steps, sync, hasSampleData, canRemoveSampleData } = guide;
    const isSyncing = sync !== null;
    const completed = steps.filter(({ isDone }) => isDone).length;

    const open = (next: boolean) => {
        setIsOpen(next);
        setIsToggled(true);

        try {
            localStorage.setItem(OPEN, String(next));
        } catch {}
    };

    useWindowKey((event) => {
        if (isOpen && isEscape(event, '[data-chat-composer] .ProseMirror')) {
            open(false);
        }
    });

    useEffect(() => {
        if (!isSyncing) {
            return;
        }

        const timer = setInterval(() => !document.hidden && router.reload({ only: ['guide'] }), SYNC_READ_EVERY);

        return () => clearInterval(timer);
    }, [isSyncing]);

    const removeSampleData = () =>
        new Promise<void>((resolve) => {
            router.delete(`${frame.url}/sample-data`, { onFinish: () => resolve() });
        });

    return (
        <div className={isInPage ? 'flex flex-col-reverse gap-2' : 'relative mb-2 border-b border-gray-200/60 px-4 pb-2 dark:border-white/10'}>
            {isOpen && (
                <section aria-labelledby={id} className={cn('rounded-xl p-3', isToggled && 'animate-in duration-150 fade-in-0', isInPage ? 'border border-(--surface-block-border) bg-(--surface-block-bg)' : 'absolute inset-x-2 bottom-full z-20 mx-auto mb-2 max-w-80 popover-surface slide-in-from-bottom-1')}>
                    <div className="flex items-center justify-between gap-2">
                        <h2 id={id} className="min-w-0 text-sm font-semibold text-gray-950 dark:text-white">
                            {t('guide.heading')}
                        </h2>
                        <div className="flex shrink-0 items-center gap-0.5">
                            <DropdownMenu modal={false}>
                                <DropdownMenuTrigger render={<Button variant="ghost" size="icon-sm" />} aria-label={t('guide.more_actions')} className={tool}>
                                    <Ellipsis />
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" isFloating className="w-max min-w-0">
                                    <DropdownMenuItem onClick={() => router.delete(`${frame.url}/guide`, { preserveState: true, preserveScroll: true })}>
                                        <CircleCheck />
                                        {t('guide.dismiss')}
                                    </DropdownMenuItem>
                                    {canRemoveSampleData && (
                                        <DropdownMenuItem onClick={() => setIsAsking(true)}>
                                            <Trash />
                                            {t('guide.remove_sample_data')}
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button variant="ghost" size="icon-sm" aria-label={t('guide.collapse')} className={tool} onClick={() => open(false)}>
                                <ArrowDownLeft />
                            </Button>
                        </div>
                    </div>
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                        {t('guide.progress', { completed, total: steps.length })}
                        <span className="px-1 text-gray-300 dark:text-gray-600">|</span>
                        {t('guide.encouragement')}
                    </p>
                    <div aria-hidden="true" className="mt-2.5 flex gap-1">
                        {steps.map(({ key, isDone }) => (
                            <span key={key} className={cn('h-1 flex-1 rounded-full', isDone ? 'bg-primary-600 dark:bg-primary-500' : 'bg-gray-200 dark:bg-white/10')} />
                        ))}
                    </div>
                    {hasSampleData && <p className="mt-2.5 text-xs text-gray-500 dark:text-gray-400">{t('guide.sample_data')}</p>}
                    <ul className="-mx-1.5 mt-1.5">
                        {steps.map((step) => (
                            <li key={step.key} data-step={step.key}>
                                {sync && step.key === 'sync_email' ? <Syncing percent={sync.percent} /> : <Step {...step} />}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <button
                type="button"
                aria-expanded={isOpen}
                className={cn(
                    'flex items-center border transition outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    isInPage
                        ? 'h-12 justify-between rounded-xl border-(--surface-block-border) bg-(--surface-block-bg) px-4 text-base text-gray-950 active:bg-muted dark:text-white'
                        : 'mx-auto gap-2 rounded-full border-gray-200 bg-white px-4 py-1.5 text-sm text-gray-700 shadow-sm hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/5',
                )}
                onClick={() => open(!isOpen)}
            >
                <span className="font-medium">{t('guide.heading')}</span>
                <span className="text-gray-500 dark:text-gray-400">
                    {completed}/{steps.length}
                </span>
            </button>
            {isAsking && (
                <QuestionDialog
                    question={{ title: t('guide.remove_sample_data'), body: t('guide.remove_sample_data_confirm'), submit: t('ui.confirm'), tone: 'danger', run: removeSampleData }}
                    onClose={() => setIsAsking(false)}
                />
            )}
        </div>
    );
}

const tool = 'text-gray-400 max-lg:pointer-coarse:size-11';
const row = 'flex w-full items-center gap-2.5 rounded-lg p-1.5 text-left text-sm/snug transition max-lg:pointer-coarse:min-h-11';
const tile = 'flex size-7 shrink-0 items-center justify-center rounded-lg border transition [&>svg]:size-3.5';
const openTile = 'border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400';
const openLabel = 'min-w-0 flex-1 font-medium text-gray-900 dark:text-white';

function Step({ label, icon, url, isDone }: GuideState['steps'][number]) {
    return (
        <a href={url} className={cn(row, 'group/step outline-none hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring dark:hover:bg-white/5')}>
            <span
                className={cn(
                    tile,
                    isDone ? 'border-primary-200 bg-primary-50 text-primary-600 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-400' : cn(openTile, 'group-hover/step:border-gray-300'),
                )}
            >
                {isDone ? <Check /> : <PathIcon d={icon} />}
            </span>
            <span className={isDone ? 'min-w-0 flex-1 text-gray-500 line-through dark:text-gray-400' : openLabel}>{label}</span>
        </a>
    );
}

function Syncing({ percent }: { percent: number | null }) {
    const t = useStrings();

    return (
        <div aria-busy="true" aria-live="polite" className={row}>
            <span aria-hidden="true" className={cn(tile, openTile)}>
                <RefreshCw className="motion-safe:animate-spin" />
            </span>
            <span className={openLabel}>{t('guide.steps.sync_email.syncing')}</span>
            {percent !== null && <span className="shrink-0 text-xs text-gray-500 tabular-nums dark:text-gray-400">{percent}%</span>}
        </div>
    );
}
