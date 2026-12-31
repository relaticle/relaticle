import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { usePage } from '@inertiajs/react';
import { ChevronUp, Loader, Mail, Maximize2, Minimize2, Minus, X, type LucideIcon } from 'lucide-react';
import { Suspense, useEffect, useRef, useState } from 'react';
import { cn } from 'cn';
import { Dialog, DialogOverlay, DialogPortal } from '@/components/ui/dialog';
import { COMPOSER_OPENED, useEmail, type Start } from '../../lib/composer';
import { part } from '../../lib/part';
import { useStrings } from '../../lib/strings';
import { useWindowEvent, useWindowKey } from '../../lib/window-event';
import { EmailStrings } from './EmailStrings';

const EmailForm = part(() => import('./EmailForm'));

const PLACES = {
    full: 'top-1/2 left-1/2 z-50 h-[85vh] w-[calc(100%-2rem)] max-w-5xl -translate-1/2 max-sm:translate-0',
    corner: 'right-4 bottom-4 z-40 h-[36rem] max-h-[calc(100dvh-2rem)] w-[38rem]',
    minimized: 'right-4 bottom-4 z-40 w-80 max-sm:inset-x-2 max-sm:bottom-[calc(var(--bottom-nav-height)+env(safe-area-inset-bottom)+0.5rem)] max-sm:w-auto',
};
const onPhone = 'max-sm:inset-x-0 max-sm:top-(--visible-top,0px) max-sm:bottom-(--keyboard-height,0px) max-sm:h-auto max-sm:max-h-none max-sm:w-full max-sm:max-w-none';

const isWriting = (target: EventTarget | null) => target instanceof HTMLElement && (target.isContentEditable || target.closest('input, textarea, select') !== null);

// A new email over the page. It stays while one page gives way to the next.
export function ComposerWindow() {
    const t = useStrings();
    const { url, props } = usePage<{ emailStart?: Start | null }>();
    const state = useEmail();
    const [isFull, setIsFull] = useState(true);
    const [isMinimized, setIsMinimized] = useState(false);
    const popup = useRef<HTMLDivElement>(null);
    const { email, isOpening } = state;
    const page = url.split('?')[0];
    const place = isMinimized ? 'minimized' : isFull ? 'full' : 'corner';
    const minimize = () => setIsMinimized(true);

    useEffect(minimize, [page]);

    // A second click must not wipe what is being written. A mass email and another draft are not that email, so it is kept
    // as a draft.
    const open = async (start: Start | null) => {
        const isOther = start?.massSend || (start?.draftId !== undefined && start.draftId !== email?.draft.draftId);

        setIsMinimized(false);

        if (isOpening || (email && !isOther) || !(await state.save())) {
            return;
        }

        setIsFull(true);
        void EmailForm.read().catch(() => {});
        await state.compose(start?.massSend ? start : { ...props.emailStart, ...start });
    };

    useWindowEvent<Start | null>(COMPOSER_OPENED, (start) => void open(start));

    useWindowKey((event) => {
        if (event.key === 'c' && !event.metaKey && !event.ctrlKey && !event.altKey && !event.defaultPrevented && !isWriting(event.target)) {
            event.preventDefault();
            void open(null);
        }
    });

    const change = (_open: boolean, details: DialogPrimitive.Root.ChangeEventDetails) => {
        const { event } = details;
        const isMine = place === 'full' || (event.target instanceof Node && popup.current?.contains(event.target));

        details.cancel();

        if (details.reason === 'escape-key' && isMine && !event.defaultPrevented) {
            event.preventDefault();
            void state.save();
        } else {
            details.allowPropagation();
        }
    };

    if (!email && !isOpening) {
        return null;
    }

    const title = email?.draft.subject || t(email?.draft.isMassSend ? 'composer.title_mass_send' : 'composer.title');

    return (
        <Dialog open modal={place === 'full'} disablePointerDismissal onOpenChange={change}>
            <DialogPortal>
                {place === 'full' && <DialogOverlay className="z-40 dark:bg-gray-950/50" onClick={minimize} />}
                <DialogPrimitive.Popup
                    ref={popup}
                    initialFocus={popup}
                    aria-label={title}
                    aria-busy={isOpening}
                    className={cn(
                        'fixed text-sm text-foreground outline-none data-open:animate-in data-open:duration-200 data-open:fade-in-0 data-open:slide-in-from-bottom-4',
                        PLACES[place],
                        place === 'full' && email?.draft.isMassSend && 'max-w-6xl',
                        place !== 'minimized' && onPhone,
                    )}
                >
                    <div
                        data-composer-window={email ? (isMinimized ? 'minimized' : 'open') : 'opening'}
                        className={cn(
                            'relative flex h-full flex-col overflow-hidden rounded-xl bg-white shadow-2xl ring-1 shadow-gray-950/20 ring-gray-950/10 dark:bg-gray-900 dark:shadow-black/50 dark:ring-white/10',
                            place !== 'minimized' && 'max-sm:rounded-none max-sm:pt-[env(safe-area-inset-top)] max-sm:ring-0',
                        )}
                    >
                        {email ? (
                            <>
                                <div className="ei-composer-bar flex h-12 shrink-0 items-center justify-between gap-2 border-b border-gray-200 bg-gray-50 pr-2 pl-4 in-data-[composer-window=minimized]:border-b-0 dark:border-white/10 dark:bg-white/5">
                                    <button type="button" className="ei-composer-title flex min-w-0 flex-1 tablet:min-h-11 items-center gap-2 text-left text-sm font-medium" onClick={() => setIsMinimized(!isMinimized)}>
                                        <Mail className="size-4 shrink-0 text-primary-500" />
                                        <span className="truncate">{title}</span>
                                    </button>
                                    <div className="flex shrink-0 items-center gap-0.5">
                                        <BarButton icon={isMinimized ? ChevronUp : Minus} name={isMinimized ? 'restore' : 'minimize'} className="ei-composer-minimize" onClick={() => setIsMinimized(!isMinimized)} />
                                        {!isMinimized && <BarButton icon={isFull ? Minimize2 : Maximize2} name={isFull ? 'shrink' : 'expand'} className="max-sm:hidden" onClick={() => setIsFull(!isFull)} />}
                                        <BarButton icon={X} name="close" className="ei-composer-close" onClick={() => void state.save()} />
                                    </div>
                                </div>
                                <EmailStrings client={email.client}>
                                    <Suspense>
                                        <EmailForm state={state} email={email} canMassSend={isFull} onDiscard={state.discard} />
                                    </Suspense>
                                </EmailStrings>
                            </>
                        ) : (
                            <Opening />
                        )}
                    </div>
                </DialogPrimitive.Popup>
            </DialogPortal>
        </Dialog>
    );
}

function BarButton({ icon: Icon, name, className, onClick }: { icon: LucideIcon; name: string; className?: string; onClick: () => void }) {
    const label = useStrings()(`composer.actions.${name}`);

    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            className={cn(
                'rounded-lg p-1.5 tablet:p-3.5 text-gray-400 transition outline-none hover:bg-gray-200/70 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring dark:hover:bg-white/10 dark:hover:text-gray-200',
                className,
            )}
            onClick={onClick}
        >
            <Icon className="size-4" />
        </button>
    );
}

function Opening() {
    const t = useStrings();
    const bar = 'h-3 rounded-full bg-gray-100 motion-safe:animate-pulse dark:bg-white/5';

    return (
        <div role="status" aria-label={t('composer.opening')} className="flex h-full flex-col">
            <div className="flex h-12 shrink-0 items-center justify-between gap-2 border-b border-gray-200 bg-gray-50 px-4 dark:border-white/10 dark:bg-white/5">
                <span className="flex items-center gap-2">
                    <Mail className="size-4 shrink-0 text-primary-500" />
                    <span className={cn(bar, 'w-24 bg-gray-200 dark:bg-white/10')} />
                </span>
                <Loader className="size-4 text-gray-400 motion-safe:animate-spin" />
            </div>
            <div className="shrink-0 divide-y divide-gray-100 border-b border-gray-100 px-4 dark:divide-white/5 dark:border-white/5">
                {Object.entries({ from: 'w-56', to: 'w-40', subject: 'w-72' }).map(([field, width]) => (
                    <div key={field} className="flex h-10 items-center gap-3">
                        <span className="w-14 shrink-0 text-xs font-medium tracking-wide text-gray-500 dark:text-gray-400 uppercase">{t(`composer.fields.${field}`)}</span>
                        <span className={cn(bar, width)} />
                    </div>
                ))}
            </div>
            <div className="mt-auto flex h-14 shrink-0 items-center justify-end border-t border-gray-200 px-3 sm:px-5 dark:border-white/10">
                <span className="h-9 w-32 rounded-lg bg-gray-100 motion-safe:animate-pulse dark:bg-white/5" />
            </div>
        </div>
    );
}
