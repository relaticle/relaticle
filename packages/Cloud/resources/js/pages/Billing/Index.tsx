import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { CircleAlert, Clock, CreditCard, ExternalLink, Info, LoaderCircle, Plus, Zap } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import { ButtonLink } from '@/components/ButtonLink';
import { Questions } from '@/components/Questions';
import { WorkspacePage } from '@/components/settings/SettingsPage';
import { SheetBar } from '@/components/SheetBar';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { writeAddress } from '@/lib/address';
import { ask } from '@/lib/ask';
import { useFrame } from '@/lib/frame';
import { useLeave } from '@/lib/leave';
import { whenAtRest } from '@/lib/rest';
import { send } from '@/lib/send';
import { useStrings } from '@/lib/strings';
import { card, cardHeading } from '../../components/look';
import { PlanCards, type Offer } from '../../components/PlanCards';
import { usePayment } from '../../components/usePayment';

type Waiting = { plan: boolean; credits: boolean };
type Credits = { available: string; meter: { percent: number; text: string } | null; elsewhere: string | null; total: string | null; hint: string | null; purchased: string | null };

type Props = {
    waiting: Waiting;
    ending: { keepLabel: string; heading: string; terms: string; isAsked: boolean } | null;
    summary: { plan: string; status: string; tone: keyof typeof TONES; headline: string; card: string | null; canOpenPortal: boolean };
    credits: Credits | null;
    packs: { key: string; label: string }[];
    alerts: { kind: 'due' | 'overdue' | 'ending'; title: string; body: string }[];
    askOwner: string | null;
    managed: { title: string; body: string | null; contactUrl: string; canOpenPortal: boolean } | null;
    offer: Offer | null;
    enterprise: { price: string; body: string; contactUrl: string } | null;
};

const TONES = {
    danger: 'bg-danger-50 text-danger-700 dark:bg-danger-400/10 dark:text-danger-400',
    warning: 'bg-warning-50 text-warning-700 dark:bg-warning-400/10 dark:text-warning-400',
    primary: 'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-400',
    success: 'bg-success-50 text-success-700 dark:bg-success-400/10 dark:text-success-400',
    gray: 'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300',
};

const ALERTS = {
    danger: { box: 'border-danger-200 bg-danger-50 dark:border-danger-400/20 dark:bg-danger-400/6', icon: 'text-danger-500 dark:text-danger-400', title: 'text-danger-800 dark:text-danger-300', body: 'text-danger-700 dark:text-danger-400/70' },
    warning: { box: 'border-warning-200 bg-warning-50 dark:border-warning-400/20 dark:bg-warning-400/6', icon: 'text-warning-500 dark:text-warning-400', title: 'text-warning-800 dark:text-warning-300', body: 'text-warning-700 dark:text-warning-400/70' },
};

export default function Index() {
    const t = useStrings();
    const { waiting, alerts, askOwner, managed, offer, enterprise } = usePage<Props>().props;
    const keep = useKeep();

    return (
        <WorkspacePage title={t('title')}>
            <div className="flex w-full max-w-2xl flex-col gap-5">
                {(waiting.plan || waiting.credits) && <Payments {...waiting} />}
                <Plan />
                {alerts.map(({ kind, title, body }) => (
                    <Alert key={kind} tone={kind === 'ending' ? 'warning' : 'danger'} title={title} body={body}>
                        {kind === 'ending' ? keep && <Button className="h-9 max-sm:h-11" onClick={keep.ask}>{keep.label}</Button> : <Portal isUrgent />}
                    </Alert>
                ))}
                {askOwner && (
                    <div className={cn(card, 'flex items-start gap-3 p-6')}>
                        <Info className="mt-0.5 size-5 shrink-0 text-gray-400" />
                        <p className="text-sm text-gray-600 dark:text-gray-300">{askOwner}</p>
                    </div>
                )}
                {managed && <Managed {...managed} />}
                {offer && <PlanCards offer={offer} />}
                {enterprise && <Enterprise {...enterprise} />}
            </div>
            <Questions />
        </WorkspacePage>
    );
}

// Takes a cancellation back. The link in an email opens the question at once.
function useKeep() {
    const t = useStrings();
    const { url } = useFrame();
    const { ending } = usePage<Props>().props;

    const question = () => ending && ask({ title: ending.heading, body: ending.terms, submit: ending.keepLabel, keep: t('keep_dismiss'), run: () => send('delete', `${url}/billing/cancellation`) });

    const onAsked = useEffectEvent(question);
    const isAsked = ending?.isAsked;

    useEffect(() => {
        if (isAsked) {
            onAsked();
            // A reload asks nothing. Inertia writes the address of a new page first.
            whenAtRest(() => writeAddress({ action: null }));
        }
    }, [isAsked]);

    return ending && { label: ending.keepLabel, ask: question };
}

function Portal({ isUrgent = false, hasIcon = false }: { isUrgent?: boolean; hasIcon?: boolean }) {
    const t = useStrings();
    const { url } = useFrame();
    const { isLeaving, leave } = useLeave();

    return (
        <Button
            variant={isUrgent ? 'default' : 'outline'}
            disabled={isLeaving}
            focusableWhenDisabled
            className={cn('max-sm:h-11', hasIcon ? 'h-8' : 'h-9', isUrgent && 'bg-danger-600 text-white hover:bg-danger-500 dark:bg-danger-600 dark:hover:bg-danger-500')}
            onClick={() => void leave(`${url}/billing/portal`)}
        >
            {hasIcon && <ExternalLink />}
            {t('portal')}
        </Button>
    );
}

function Payments({ plan, credits }: Waiting) {
    const t = useStrings();
    const isLate = usePayment('waiting', (now) => !(now as Waiting).plan && !(now as Waiting).credits);

    return [plan && 'upgrade', credits && 'packs'].map((words) => {
        if (!words) {
            return null;
        }

        const wait = { upgrade: ['activating', 'delayed_title', 'delayed_body'], packs: ['fulfilling_title', 'fulfilling_delayed_title', 'fulfilling_delayed_body'] }[words]!.map((word) => t(`${words}.${word}`));

        return isLate ? (
            <Alert key={words} tone="warning" title={wait[1]!} body={wait[2]!} />
        ) : (
            <div key={words} role="status" className={cn(card, 'flex items-center gap-3 p-5')}>
                <LoaderCircle className="size-5 animate-spin text-primary" />
                <span className="text-sm font-medium text-gray-700 dark:text-gray-200">{wait[0]}</span>
            </div>
        );
    });
}

function Plan() {
    const t = useStrings();
    const { summary, credits, packs } = usePage<Props>().props;

    return (
        <section aria-label={t('title')} className={cn(card, 'overflow-hidden')}>
            <div className="grid gap-px bg-gray-200/60 sm:grid-cols-5 dark:bg-white/6">
                <div className="flex flex-col bg-white p-5 sm:col-span-3 sm:p-6 dark:bg-transparent">
                    <div className="flex items-start gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/8 dark:bg-primary/15">
                            <Zap className="size-5 text-primary dark:text-primary-400" />
                        </div>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="font-display text-2xl leading-tight font-semibold text-gray-950 dark:text-white">{summary.plan}</h2>
                                <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-micro font-semibold ${TONES[summary.tone]}`}>{summary.status}</span>
                            </div>
                            <p className="mt-1.5 text-sm text-gray-600 dark:text-gray-300">{summary.headline}</p>
                            {summary.card && (
                                <p className="mt-1 flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400">
                                    <CreditCard className="size-4 shrink-0" />
                                    {summary.card}
                                </p>
                            )}
                        </div>
                    </div>
                    {summary.canOpenPortal && (
                        <div className="mt-6 sm:mt-auto sm:pt-6">
                            <Portal hasIcon />
                        </div>
                    )}
                </div>
                <div className="bg-white p-5 sm:col-span-2 sm:p-6 dark:bg-transparent">
                    <p className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('usage.title')}</p>
                    {credits ? <Usage {...credits} /> : <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">{t('usage.empty')}</p>}
                    {packs.length > 0 && <BuyCredits packs={packs} />}
                </div>
            </div>
        </section>
    );
}

const line = 'mt-1 text-xs text-gray-600 dark:text-gray-400';
const quietLine = 'mt-1 text-xs text-gray-500 dark:text-gray-400';

function Usage({ available, meter, elsewhere, total, hint, purchased }: Credits) {
    const t = useStrings();

    return (
        <>
            <p className="mt-2 flex flex-wrap items-baseline gap-x-1.5">
                <span className="font-display text-3xl font-semibold tracking-tight text-gray-950 dark:text-white">{available}</span>
                <span className="text-sm text-gray-500 dark:text-gray-400">{t('usage.available')}</span>
            </p>
            {elsewhere && <p className={cn(line, 'mt-2')}>{elsewhere}</p>}
            {meter && (
                <>
                    <div
                        role="progressbar"
                        aria-label={meter.text}
                        aria-valuenow={meter.percent}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        className="mt-4 h-1.5 w-full overflow-hidden rounded-full bg-gray-200/80 dark:bg-white/8"
                    >
                        <div className={cn('h-full rounded-full', meterLook(meter.percent))} style={{ width: `${meter.percent}%` }} />
                    </div>
                    <p className={cn(line, 'mt-2')}>{meter.text}</p>
                </>
            )}
            {total && <p className={line}>{total}</p>}
            {hint && <p className={quietLine}>{hint}</p>}
            {purchased && <p className={quietLine}>{purchased}</p>}
        </>
    );
}

function meterLook(percent: number) {
    if (percent >= 100) {
        return 'bg-danger-500';
    }

    return percent >= 80 ? 'bg-warning-500' : 'bg-primary';
}

function BuyCredits({ packs }: Pick<Props, 'packs'>) {
    const t = useStrings();
    const { url } = useFrame();
    const { isLeaving, leave } = useLeave();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="outline" disabled={isLeaving} focusableWhenDisabled className="mt-5 max-sm:h-11" />}>
                <Plus />
                {t('packs.buy_more')}
            </DropdownMenuTrigger>
            <DropdownMenuContent sideOffset={8} aria-label={t('packs.buy_more')} heading={<SheetBar title={t('packs.buy_more')} onClose={() => setIsOpen(false)} />}>
                {packs.map(({ key, label }) => (
                    <DropdownMenuItem key={key} onClick={() => void leave(`${url}/billing/credits`, { pack: key })}>
                        {label}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Alert({ tone, title, body, children }: { tone: keyof typeof ALERTS; title: string; body: string; children?: React.ReactNode }) {
    const look = ALERTS[tone];
    const Icon = tone === 'danger' ? CircleAlert : Clock;

    return (
        <div className={cn('flex gap-3 rounded-2xl border p-5', look.box)}>
            <Icon className={cn('mt-0.5 size-5 shrink-0', look.icon)} />
            <div className="flex-1">
                <h2 className={cn('text-sm font-semibold', look.title)}>{title}</h2>
                <p className={cn('mt-0.5 text-sm', look.body)}>{body}</p>
                {children && <div className="mt-3">{children}</div>}
            </div>
        </div>
    );
}

function Managed({ title, body, contactUrl, canOpenPortal }: NonNullable<Props['managed']>) {
    const t = useStrings();

    return (
        <section className={cn(card, 'p-6')}>
            <h2 className={cardHeading}>{title}</h2>
            {body && <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">{body}</p>}
            <div className="mt-5 flex flex-wrap gap-3">
                <ButtonLink variant="outline" href={contactUrl} className="h-9 max-sm:h-11">
                    {t('enterprise.manage')}
                </ButtonLink>
                {canOpenPortal && <Portal />}
            </div>
        </section>
    );
}

function Enterprise({ price, body, contactUrl }: NonNullable<Props['enterprise']>) {
    const t = useStrings();

    return (
        <section aria-label={t('enterprise.title')} className={cn(card, 'p-6')}>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 className="text-base font-semibold text-gray-900 dark:text-white">{t('enterprise.title')}</h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">{price}</p>
                </div>
                <ButtonLink variant="outline" href={contactUrl} className="h-9 max-sm:h-11">
                    {t('enterprise.contact')}
                </ButtonLink>
            </div>
            <p className="mt-4 text-sm/6 text-gray-600 dark:text-gray-400">{body}</p>
        </section>
    );
}
