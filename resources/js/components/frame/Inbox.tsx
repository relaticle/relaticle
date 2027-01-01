import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { Bell, ChevronRight, Inbox as InboxIcon, Send, Settings, X, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { Inbox as InboxState } from '../../lib/inbox';
import { formatNumber } from '../../lib/number';
import { isDrawn } from '../../lib/screen';
import { useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { useWindowEvent } from '../../lib/window-event';
import { ButtonLink } from '../ButtonLink';
import { NotificationRow, RequestRow, type Act } from './InboxRows';

const reachable = (selector: string) => [...document.querySelectorAll<HTMLElement>(selector)].find((element) => !element.closest('[inert]') && isDrawn(element)) ?? null;

export function InboxButton({ inbox, onOpen }: { inbox: InboxState; onOpen: () => void }) {
    const t = useStrings();
    const label = inbox.panel?.label ?? t('inbox.open');

    return (
        <button
            type="button"
            data-inbox-trigger=""
            aria-label={label}
            title={label}
            aria-haspopup="dialog"
            aria-expanded={inbox.isOpen}
            className="relative flex size-8 shrink-0 tablet:size-11 items-center justify-center rounded-lg bg-white text-gray-500 shadow-xs ring-1 ring-gray-950/10 transition outline-none hover:bg-gray-50 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-gray-50 aria-expanded:text-gray-700 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:aria-expanded:bg-white/10 dark:aria-expanded:text-gray-200"
            onClick={onOpen}
        >
            <InboxIcon className="size-4" />
            {inbox.count > 0 && (
                <span className="absolute -top-1 -right-1 flex min-w-4 items-center justify-center rounded-full bg-primary-600 px-1 text-[0.625rem]/4 font-semibold text-white">{formatNumber(inbox.count)}</span>
            )}
        </button>
    );
}

export function InboxPanel({ inbox }: { inbox: InboxState }) {
    const t = useStrings();
    const isRail = !useSidebar().isOpen;
    const popup = useRef<HTMLDivElement>(null);
    const [tab, setTab] = useState('notifications');
    const [expanded, setExpanded] = useState<string | null>(null);
    const keepsFocus = useRef(false);
    const { panel, requests } = inbox;
    const openTab = () => popup.current?.querySelector<HTMLElement>('[role=tab][aria-selected=true]') ?? null;

    // What opens next takes the focus itself, so it does not go back to the button.
    const leave = () => {
        keepsFocus.current = true;
        inbox.close();
    };

    useWindowEvent('inbox:close', leave);

    useEffect(() => {
        if (inbox.isOpen) {
            keepsFocus.current = false;
            setExpanded(null);
        }
    }, [inbox.isOpen]);

    // Also a link to the page that is open already. One for a new tab leaves the panel standing.
    const followLink = ({ target, metaKey, ctrlKey, shiftKey, altKey }: MouseEvent) => {
        const link = target instanceof Element && target.closest<HTMLAnchorElement>('a[href]');

        if (link && !link.target && !metaKey && !ctrlKey && !shiftKey && !altKey) {
            leave();
        }
    };

    // The row may be gone after the change, so the focus goes on to the next one.
    const act: Act = async (run, element, selector) => {
        const row = element.closest('li');
        const rows = [...(element.closest('[role=tabpanel]')?.querySelectorAll<HTMLElement>('li[data-inbox-key]') ?? [])];
        const at = rows.indexOf(row!);
        const nearest = [...rows.slice(at + 1), ...rows.slice(0, at).reverse()];
        const key = (nearest.find((other) => other.querySelector(selector)) ?? nearest[0])?.dataset.inboxKey;

        try {
            await run();
        } catch {
            return;
        }

        requestAnimationFrame(() => {
            const next = key ? popup.current?.querySelector(`li[data-inbox-key="${key}"]`) : null;

            (next?.querySelector<HTMLElement>(selector) ?? next?.querySelector<HTMLElement>('a[href], button:not([disabled])') ?? openTab())?.focus();
        });
    };

    const markAllRead = async () => {
        await inbox.markAllRead().catch(() => {});
        openTab()?.focus();
    };

    const counts = { notifications: panel?.unread ?? 0, requests: panel?.pending ?? 0 };

    return (
        <>
            <div className="sr-only" role="status" aria-atomic="true">
                {panel?.announcement}
            </div>
            <DialogPrimitive.Root
                open={inbox.isOpen}
                onOpenChange={(_, { reason }) => {
                    keepsFocus.current = reason === 'outside-press';
                    inbox.close();
                }}
            >
                <DialogPrimitive.Portal>
                    <DialogPrimitive.Popup
                        ref={popup}
                        data-slot="inbox"
                        initialFocus={openTab}
                        finalFocus={() => !keepsFocus.current && reachable('[data-inbox-trigger], [data-drawer-toggle]')}
                        className={cn(
                            'fixed inset-0 z-50 flex flex-col overflow-hidden bg-(--surface-page-bg) text-sm text-foreground outline-none data-open:animate-in data-open:duration-150 data-open:fade-in-0 data-open:zoom-in-95 data-closed:animate-out data-closed:duration-100 data-closed:fade-out-0 lg:inset-auto lg:top-2 lg:max-h-[calc(100dvh-1rem)] lg:w-96 lg:rounded-xl lg:popover-surface',
                            isRail ? 'lg:left-[calc(var(--sidebar-collapsed-width)+0.5rem)]' : 'lg:left-[calc(var(--sidebar-width)+0.5rem)]',
                        )}
                        onClick={followLink}
                    >
                        <Tabs value={tab} onValueChange={(next) => setTab(String(next))} className="min-h-0 gap-0">
                            <header className="shrink-0 border-b border-gray-200/60 bg-inherit dark:border-white/10">
                                <div className="flex items-center gap-1 px-4 pt-3">
                                    <DialogPrimitive.Title className="flex-1 text-sm font-semibold">{t('inbox.heading')}</DialogPrimitive.Title>
                                    {panel && (
                                        <ButtonLink variant="ghost" size="icon-xs" href={panel.settingsUrl} aria-label={t('inbox.settings')} title={t('inbox.settings')} className={iconButton}>
                                            <Settings className="size-4" />
                                        </ButtonLink>
                                    )}
                                    <DialogPrimitive.Close render={<Button variant="ghost" size="icon-xs" />} aria-label={t('inbox.close')} title={t('inbox.close')} className={iconButton}>
                                        <X className="size-4" />
                                    </DialogPrimitive.Close>
                                </div>
                                <div className="mt-2 flex items-end justify-between gap-3 px-4">
                                    <TabsList variant="line" activateOnFocus aria-label={t('inbox.tabs.label')} className="-mb-px h-auto! gap-4 p-0">
                                        {(['notifications', 'requests'] as const).map((name) => (
                                            <TabsTrigger
                                                key={name}
                                                value={name}
                                                className="h-auto flex-none gap-1.5 rounded-none border-0 border-b-2 border-transparent px-0 pt-0 pb-2 text-gray-500 after:hidden hover:text-gray-700 data-active:border-primary-600! data-active:text-gray-950 pointer-coarse:min-h-11 dark:text-gray-400 dark:hover:text-gray-200 dark:data-active:border-primary-400! dark:data-active:text-white"
                                            >
                                                {t(`inbox.tabs.${name}`)}
                                                {counts[name] > 0 && (
                                                    <span className="rounded-full bg-primary-50 px-1.5 text-xs/5 font-semibold text-primary-700 dark:bg-primary-400/10 dark:text-primary-400">{counts[name]}</span>
                                                )}
                                            </TabsTrigger>
                                        ))}
                                    </TabsList>
                                    {counts.notifications > 0 && tab === 'notifications' && (
                                        <button type="button" className="mb-2 rounded-sm text-xs font-medium text-primary-600 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring dark:text-primary-400" onClick={() => void markAllRead()}>
                                            {t('inbox.mark_all_read')}
                                        </button>
                                    )}
                                </div>
                            </header>
                            {panel && (
                                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
                                    <TabsContent value="notifications" tabIndex={-1}>
                                        {panel.days.map(({ name, label, rows }) => (
                                            <section key={name} aria-label={label}>
                                                <h3 className="px-4 pt-3 pb-1 text-xs font-medium text-gray-500 dark:text-gray-400">{label}</h3>
                                                <ul>
                                                    {rows.map((row) => (
                                                        <NotificationRow key={row.id} row={row} inbox={inbox} act={act} onLeave={leave} />
                                                    ))}
                                                </ul>
                                            </section>
                                        ))}
                                        {panel.older && <p className="px-4 py-3 text-center text-xs text-gray-500 dark:text-gray-400">{panel.older}</p>}
                                        {panel.days.length === 0 && <Empty icon={Bell} name="notifications" settingsUrl={panel.settingsUrl} />}
                                    </TabsContent>
                                    <TabsContent value="requests" tabIndex={-1}>
                                        {panel.history.map(({ url, label }) => (
                                            <a
                                                key={url}
                                                href={url}
                                                className="flex items-center gap-2 border-b border-gray-200/60 px-4 py-3 text-sm font-medium text-primary-600 outline-none hover:bg-gray-50 focus-visible:bg-gray-50 dark:border-white/10 dark:text-primary-400 dark:hover:bg-white/5 dark:focus-visible:bg-white/5"
                                            >
                                                <Send className="size-4" />
                                                {label}
                                                <ChevronRight className="ml-auto size-4" />
                                            </a>
                                        ))}
                                        <ul>
                                            {requests.map((row) => (
                                                <RequestRow key={row.id} row={row} inbox={inbox} act={act} isExpanded={row.id === expanded} onToggle={() => setExpanded(row.id === expanded ? null : row.id)} onLeave={leave} />
                                            ))}
                                        </ul>
                                        {requests.length === 0 && <Empty icon={InboxIcon} name="requests" settingsUrl={panel.settingsUrl} />}
                                    </TabsContent>
                                </div>
                            )}
                        </Tabs>
                    </DialogPrimitive.Popup>
                </DialogPrimitive.Portal>
            </DialogPrimitive.Root>
        </>
    );
}

const iconButton = 'text-gray-500 max-lg:pointer-coarse:size-11 dark:text-gray-400';

function Empty({ icon: Icon, name, settingsUrl }: { icon: LucideIcon; name: string; settingsUrl: string }) {
    const t = useStrings();

    return (
        <div className="flex flex-col items-center px-6 py-12 text-center">
            <span className="flex size-10 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
                <Icon className="size-5" />
            </span>
            <p className="mt-3 text-sm font-medium">{t(`inbox.empty.${name}.heading`)}</p>
            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{t(`inbox.empty.${name}.description`)}</p>
            <ButtonLink variant="outline" href={settingsUrl} className="mt-4">
                {t('inbox.empty.settings')}
            </ButtonLink>
        </div>
    );
}
