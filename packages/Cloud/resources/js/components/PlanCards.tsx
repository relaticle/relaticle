import { cn } from 'cn';
import { Check, ShieldCheck } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useFrame } from '@/lib/frame';
import { useLeave } from '@/lib/leave';
import { send } from '@/lib/send';
import { useStrings } from '@/lib/strings';
import { tellProblem } from '@/lib/toast';
import { card, cardHeading } from './look';

const INTERVALS = ['yearly', 'monthly'] as const;

type Interval = (typeof INTERVALS)[number];
type Price = { price: string; terms: string };
type Plan = { name: string; label: string; tagline: string; save: string; badge: string | null; includes: string | null; features: string[]; button: string } & Record<Interval, Price>;

export type Offer = { legacy: { title: string; body: string } | null; canStartTrial: boolean; trialNotice: string | null; plans: Plan[] };

const wide = 'h-10 w-full max-sm:h-11';

export function PlanCards({ offer: { legacy, canStartTrial, trialNotice, plans } }: { offer: Offer }) {
    const t = useStrings();
    const { url } = useFrame();
    const { isLeaving, leave } = useLeave();
    const [interval, setInterval] = useState<Interval>('yearly');
    const [isStarting, setIsStarting] = useState(false);

    const startTrial = async () => {
        setIsStarting(true);
        await send('post', `${url}/billing/trial`).catch(tellProblem);
        setIsStarting(false);
    };

    return (
        <>
            {legacy && (
                <div className={cn(card, 'flex items-start gap-3 p-5')}>
                    <ShieldCheck className="mt-0.5 size-5 shrink-0 text-primary dark:text-primary-400" />
                    <div>
                        <h2 className="text-sm font-semibold text-gray-900 dark:text-white">{legacy.title}</h2>
                        <p className="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{legacy.body}</p>
                    </div>
                </div>
            )}
            <section className="flex flex-col gap-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className={cardHeading}>{t('upgrade.heading')}</h2>
                        <p className="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{t('upgrade.per_workspace')}</p>
                    </div>
                    <IntervalToggle interval={interval} onChange={setInterval} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    {plans.map((plan, index) => {
                        const isTrial = canStartTrial && index === 0;

                        return (
                            <PlanCard key={plan.name} plan={plan} interval={interval}>
                                {isTrial ? (
                                    <>
                                        <p className="mb-2.5 text-center text-xs text-gray-500 dark:text-gray-400">{t('trial.no_card')}</p>
                                        <Button disabled={isStarting} focusableWhenDisabled className={wide} onClick={() => void startTrial()}>
                                            {t('trial.start')}
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        <Button variant={plan.badge ? 'default' : 'outline'} disabled={isLeaving} focusableWhenDisabled className={wide} onClick={() => void leave(`${url}/checkout`, { plan: plan.name, interval })}>
                                            {plan.button}
                                        </Button>
                                        {trialNotice && <p className="mt-2.5 text-center text-xs text-gray-500 dark:text-gray-400">{trialNotice}</p>}
                                    </>
                                )}
                            </PlanCard>
                        );
                    })}
                </div>
            </section>
        </>
    );
}

function PlanCard({ plan: { label, tagline, save, badge, includes, features, ...prices }, interval, children }: { plan: Plan; interval: Interval; children: React.ReactNode }) {
    const t = useStrings();
    const { price, terms } = prices[interval];

    return (
        <div className={cn(card, 'relative flex flex-col p-6', badge && 'border-primary-300 dark:border-primary-400/40')}>
            {badge && <span className="absolute -top-3 left-6 rounded-full bg-primary px-2.5 py-1 text-[11px] font-semibold tracking-wider text-white uppercase">{badge}</span>}
            <h3 className="font-display text-xl font-semibold text-gray-900 dark:text-white">{label}</h3>
            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{tagline}</p>
            <div className="mt-5 flex items-baseline gap-1.5">
                <span className="font-display text-4xl font-bold tracking-tight text-gray-950 dark:text-white">{price}</span>
                <span className="text-sm text-gray-500 dark:text-gray-400">{t('upgrade.per_month')}</span>
                {interval === 'yearly' && <span className="ml-1 rounded-full bg-primary/10 px-1.5 py-0.5 text-micro leading-none font-semibold text-primary-700 dark:bg-primary/25 dark:text-primary-300">{save}</span>}
            </div>
            <p className="mt-1.5 text-xs text-gray-500 dark:text-gray-400">{terms}</p>
            <div className="mt-5 h-px w-full bg-gray-100 dark:bg-white/6" />
            {includes && <p className="mt-5 text-xs font-medium text-gray-500 dark:text-gray-400">{includes}</p>}
            <ul className={cn('grid gap-2.5', includes ? 'mt-2.5' : 'mt-5')}>
                {features.map((feature) => (
                    <li key={feature} className="flex items-start gap-2.5 text-sm text-gray-600 dark:text-gray-300">
                        <Check className="mt-0.5 size-4 shrink-0 text-primary dark:text-primary-400" />
                        {feature}
                    </li>
                ))}
            </ul>
            <div className="mt-auto pt-6">{children}</div>
        </div>
    );
}

function IntervalToggle({ interval, onChange }: { interval: Interval; onChange: (interval: Interval) => void }) {
    const t = useStrings();
    const name = useId();

    return (
        <div role="radiogroup" aria-label={t('upgrade.interval')} className="inline-flex items-center rounded-full bg-gray-100 p-1 max-sm:w-full dark:bg-white/6">
            {INTERVALS.map((offered) => (
                <label
                    key={offered}
                    className="inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full px-4 text-sm font-medium text-gray-600 transition-colors duration-200 hover:text-gray-950 has-checked:bg-white has-checked:text-gray-950 has-checked:shadow-[0_1px_2px_rgba(0,0,0,0.06)] has-checked:ring-1 has-checked:ring-gray-200/80 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary max-sm:min-h-11 max-sm:flex-1 max-sm:justify-center tablet:min-h-11 dark:text-gray-400 dark:hover:text-white dark:has-checked:bg-gray-800 dark:has-checked:text-white dark:has-checked:ring-white/8"
                >
                    <input type="radio" name={name} value={offered} checked={interval === offered} className="sr-only" onChange={() => onChange(offered)} />
                    {t(`upgrade.${offered}`)}
                </label>
            ))}
            <p role="status" className="sr-only">
                {t(`upgrade.showing_${interval}`)}
            </p>
        </div>
    );
}
