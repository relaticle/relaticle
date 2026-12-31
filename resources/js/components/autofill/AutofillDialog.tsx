import { ExternalLink, Sparkles } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { AUTOFILL_REQUESTED, startAutofill, type AutofillRequest } from '../../lib/autofill';
import { request } from '../../lib/http';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { Dialog } from '../Dialog';
import { Choice } from '../form/Choice';
import type { Choices, Cost, Quote, RecordQuote } from './types';

type Open = { asked: AutofillRequest; cost?: Cost; choices?: Choices['attributes']; items?: RecordQuote['items'] };

const LEVELS: Record<string, string> = { high: 'bg-success-500', medium: 'bg-warning-500', low: 'bg-danger-500' };

// Says what a run changes and costs before it starts: `openAutofill()` asks from anywhere on the page.
export function AutofillDialog({ url, onStarted }: { url: string; onStarted: () => void }) {
    const t = useStrings();
    const [open, setOpen] = useState<Open | null>(null);
    const [picked, setPicked] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const ids = open && 'ids' in open.asked ? open.asked.ids : undefined;

    const quote = (attribute: string, ids?: string[], signal?: AbortSignal) => request<Quote>(`${url}/autofill/quote`, { method: 'POST', body: { attribute, ids }, signal });

    const look = async (asked: AutofillRequest): Promise<{ refusal?: Toast | null } & Omit<Open, 'asked'>> => {
        if ('record' in asked) {
            const { items, ...cost } = await request<RecordQuote>(`${url}/${asked.record}/autofill`);

            return { cost, items };
        }

        if ('ids' in asked) {
            const { refusal, attributes } = await request<Choices>(`${url}/autofill`);

            return { refusal, choices: attributes };
        }

        const { refusal, ...cost } = await quote(asked.attribute);

        return { refusal, cost };
    };

    useWindowEvent<AutofillRequest>(AUTOFILL_REQUESTED, async (asked) => {
        // Counting the records of a long column takes seconds, so the question shows before its cost.
        const isCounting = 'attribute' in asked;

        setPicked(null);
        setOpen(isCounting ? { asked } : null);

        const answer = (found: Open | null) => setOpen((current) => (isCounting && current?.asked !== asked ? current : found));

        try {
            const { refusal, ...found } = await look(asked);

            if (refusal) {
                showToast(refusal);
            }

            answer(refusal ? null : { asked, ...found });
        } catch {
            answer(null);
            tellFailure();
        }
    });

    const latestQuote = useRef(quote);

    latestQuote.current = quote;

    useEffect(() => {
        if (!picked) {
            return;
        }

        const load = new AbortController();
        const show = (cost?: Cost) => setOpen((current) => current && { ...current, cost });

        show();
        latestQuote.current(picked, ids, load.signal).then(show, () => !load.signal.aborted && tellFailure());

        return () => load.abort();
    }, [picked, ids]);

    if (!open) {
        return null;
    }

    const { asked, cost, choices, items } = open;

    const close = () => {
        setOpen(null);

        if ('returnTo' in asked) {
            focusSoon(asked.returnTo);
        }
    };

    const start = async () => {
        setBusy(true);

        try {
            if ('record' in asked) {
                (await request<Toast[]>(`${url}/${asked.record}/autofill`, { method: 'POST' })).forEach(showToast);
            } else {
                await startAutofill(url, 'attribute' in asked ? asked.attribute : picked!, ids);
            }

            close();
            onStarted();

            if ('onDone' in asked) {
                asked.onDone();
            }
        } catch {
            tellFailure();
        } finally {
            setBusy(false);
        }
    };

    const isAsking = !choices && !items;
    const isCounting = !cost && (isAsking || picked !== null);

    return (
        <Dialog heading={t('autofill.heading')} description={isAsking ? <CostLines cost={cost} /> : undefined} submit={t('autofill.confirm')} busy={busy || isCounting} onSubmit={() => void start()} onClose={close}>
            {!isAsking && (
                <>
                    {choices && (
                        <Choice
                            label={t('autofill.attribute')}
                            value={picked}
                            required
                            choices={choices.map(({ id, name, isRunnable }) => ({ value: id, label: name, disabled: !isRunnable }))}
                            onChange={setPicked}
                        />
                    )}
                    {(cost || isCounting) && (
                        <p className="text-sm text-muted-foreground" aria-live="polite">
                            <CostLines cost={cost} />
                        </p>
                    )}
                    {items && <FilledValues items={items} />}
                </>
            )}
        </Dialog>
    );
}

const CostLines = ({ cost }: { cost?: Cost }) => (
    <>
        {cost ? cost.body : <span className="block h-5 w-3/4 animate-pulse rounded bg-muted" />}
        {!cost && <span className="mt-3 block h-9 animate-pulse rounded-lg bg-muted" />}
        {cost?.credits && (
            <span className="mt-3 flex items-center gap-2 rounded-lg bg-muted px-3 py-2 font-medium text-foreground ring-1 ring-foreground/5">
                <Sparkles className="size-4 shrink-0 text-muted-foreground" />
                {cost.credits}
            </span>
        )}
    </>
);

const hostOf = (address: string) => (URL.canParse(address) ? new URL(address).hostname : address);

function FilledValues({ items }: Pick<RecordQuote, 'items'>) {
    const t = useStrings();

    return (
        <ul className="divide-y text-sm">
            {items.map(({ name, filled, level, reasoning, sources }) => (
                <li key={name} className="flex flex-col gap-1 py-2 text-muted-foreground">
                    <span className="flex items-center justify-between gap-3">
                        <span className="font-medium text-foreground">{name}</span>
                        {level ? (
                            <span className="flex items-center gap-1.5">
                                <span aria-hidden="true" className={`size-2 shrink-0 rounded-full ${LEVELS[level] ?? ''}`} />
                                {`${t('confidence.title')}: ${t(`confidence.${level}`)}`}
                            </span>
                        ) : (
                            !filled && t('autofill.never')
                        )}
                    </span>
                    {reasoning && <span>{reasoning}</span>}
                    {sources.length > 0 && (
                        <span className="flex flex-wrap gap-x-3 gap-y-1">
                            {t('autofill.sources')}
                            {sources.map((source) => (
                                <a key={source} href={source} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 text-primary hover:underline">
                                    {hostOf(source)}
                                    <ExternalLink className="size-3.5" />
                                </a>
                            ))}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
