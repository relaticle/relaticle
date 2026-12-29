import { Calendar, Layers, Lock, type LucideIcon } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { OwnStrings, useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import type { UpgradeOffer } from '../../lib/upgrade';
import { useWindowEvent } from '../../lib/window-event';
import { CornerClose } from '../Dialog';

const UPGRADE_ASKED = 'upgrade:open';
const INTERVALS = ['yearly', 'monthly'] as const;

type Interval = (typeof INTERVALS)[number];

export const openUpgrade = () => window.dispatchEvent(new CustomEvent(UPGRADE_ASKED));

export function Upgrade({ offer }: { offer: UpgradeOffer }) {
    const { strings } = useFrame();
    const [isOpen, setIsOpen] = useState(false);

    useWindowEvent(UPGRADE_ASKED, () => setIsOpen(true));

    return (
        isOpen && (
            <OwnStrings value={{ ...strings, upgrade: offer.words }}>
                <UpgradeDialog offer={offer} onClose={() => setIsOpen(false)} />
            </OwnStrings>
        )
    );
}

function UpgradeDialog({ offer: { url, trialNotice, plans }, onClose }: { offer: UpgradeOffer; onClose: () => void }) {
    const t = useStrings();
    const [name, setName] = useState(plans[0]!.name);
    const [interval, setInterval] = useState<Interval>('yearly');
    const [isBusy, setIsBusy] = useState(false);
    const plan = plans.find((offered) => offered.name === name)!;
    const { amount } = plan[interval];

    const pay = async () => {
        setIsBusy(true);

        try {
            const { url: payment, notice } = await request<{ url?: string; notice?: Toast }>(url, { method: 'POST', body: { plan: name, interval } });

            if (payment) {
                window.location.assign(payment);

                return;
            }

            if (notice) {
                showToast(notice);
            }
        } catch {
            tellFailure();
        }

        setIsBusy(false);
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                showCloseButton={false}
                className="max-h-[calc(100dvh-2rem)] gap-6 overflow-y-auto p-6 max-sm:top-(--visible-top,0px)! max-sm:max-h-none! max-sm:content-start max-sm:rounded-none max-sm:pb-0 sm:max-w-3xl"
            >
                <DialogHeader className="pr-8">
                    <DialogTitle>{t('upgrade.heading')}</DialogTitle>
                    <DialogDescription>{t('upgrade.per_workspace')}</DialogDescription>
                    <CornerClose />
                </DialogHeader>
                <div className="flex flex-col gap-6 md:grid md:grid-cols-2">
                    <div className="flex flex-col gap-6">
                        <Cards icon={Layers} label={t('upgrade.review.plan')} value={name} onChange={setName}>
                            {plans.map((offered) => (
                                <Card key={offered.name} value={offered.name} label={offered.label} text={offered.tagline} rate={offered[interval].rate} />
                            ))}
                        </Cards>
                        <Cards icon={Calendar} label={t('upgrade.review.billing_period')} value={interval} onChange={setInterval}>
                            {INTERVALS.map((offered) => (
                                <Card key={offered} value={offered} label={t(`upgrade.${offered}`)} badge={offered === 'yearly' ? plan.save : undefined} rate={plan[offered].rate} />
                            ))}
                        </Cards>
                    </div>
                    <aside className="max-md:contents md:rounded-xl md:bg-gray-50 md:p-5 md:dark:bg-white/3">
                        <div className="max-md:rounded-xl max-md:bg-gray-50 max-md:p-5 max-md:dark:bg-white/3">
                            <div className="flex items-center justify-between">
                                <h3 className="font-semibold">{t('upgrade.review.summary')}</h3>
                                <span className="rounded-md border bg-white px-2 py-0.5 text-xs text-gray-600 dark:bg-white/4 dark:text-gray-300">{t(`upgrade.review.${PER[interval]}`)}</span>
                            </div>
                            <dl className="mt-5 flex flex-col gap-3">
                                <Line label={plan.lineItem} value={amount} />
                                <Line label={plan.credits} value={t('upgrade.review.credits_included')} />
                                <Line label={t('upgrade.review.subtotal')} value={amount} className="border-t pt-3 text-muted-foreground" />
                                <Line label={t('upgrade.review.tax')} value={t('upgrade.review.tax_at_checkout')} className="text-muted-foreground" />
                                <div className="flex items-baseline justify-between gap-4 border-t pt-3">
                                    <dt className="font-medium">{t(`upgrade.review.total_${interval}`)}</dt>
                                    <dd className="font-display text-2xl font-semibold tracking-tight tabular-nums">{amount}</dd>
                                </div>
                            </dl>
                            {trialNotice && <p className="mt-4 rounded-lg bg-primary/6 p-3 text-xs text-primary-700 dark:text-primary-300">{trialNotice}</p>}
                        </div>
                        <div className="max-md:sticky max-md:bottom-0 max-md:z-10 max-md:-mx-6 max-md:-mb-6 max-md:border-t max-md:bg-popover max-md:px-4 max-md:pt-3 max-md:pb-[max(0.75rem,env(safe-area-inset-bottom))] max-sm:mb-0 md:mt-6">
                            <Button size="lg" disabled={isBusy} focusableWhenDisabled className="w-full max-md:h-12 max-md:text-base" onClick={() => void pay()}>
                                {t('upgrade.review.proceed')}
                                <span className="md:hidden">· {amount}</span>
                            </Button>
                            <p className="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted-foreground max-md:mt-2">
                                <Lock className="size-3.5" />
                                {t('upgrade.review.secure')}
                            </p>
                        </div>
                    </aside>
                </div>
            </DialogContent>
        </Dialog>
    );
}

const PER: Record<Interval, string> = { yearly: 'per_year', monthly: 'per_month' };

type CardsProps<Value> = { icon: LucideIcon; label: string; value: Value; onChange: (value: Value) => void; children: ReactNode };

function Cards<Value extends string>({ icon: Icon, label, value, onChange, children }: CardsProps<Value>) {
    const id = useId();

    return (
        <section>
            <h3 id={id} className="flex items-center gap-2 font-semibold">
                <Icon className="size-4 text-muted-foreground" />
                {label}
            </h3>
            <RadioGroup aria-labelledby={id} value={value} className="mt-4 gap-2.5" onValueChange={(next) => onChange(next as Value)}>
                {children}
            </RadioGroup>
        </section>
    );
}

function Card({ value, label, text, badge, rate }: { value: string; label: string; text?: string; badge?: string; rate: string }) {
    return (
        <label className="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3.5 transition hover:border-gray-300 has-focus-visible:ring-3 has-focus-visible:ring-ring/50 has-data-checked:border-primary has-data-checked:bg-primary/5 dark:hover:border-white/20 dark:has-data-checked:bg-primary/10">
            <RadioGroupItem value={value} aria-label={label} className="mt-0.5 focus-visible:ring-0" />
            <span className="min-w-0 flex-1">
                <span className="flex items-center gap-3 font-medium">
                    {label}
                    {badge && <span className="rounded-full bg-primary/10 px-1.5 py-0.5 text-[0.6875rem] leading-none font-semibold text-primary-700 dark:bg-primary/25 dark:text-primary-300">{badge}</span>}
                </span>
                {text && <span className="mt-0.5 block text-xs text-muted-foreground">{text}</span>}
            </span>
            <span className="rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700 dark:bg-white/6 dark:text-gray-300">{rate}</span>
        </label>
    );
}

const Line = ({ label, value, className }: { label: string; value: string; className?: string }) => (
    <div className={cn('flex justify-between gap-4', className)}>
        <dt>{label}</dt>
        <dd className="text-muted-foreground tabular-nums">{value}</dd>
    </div>
);
