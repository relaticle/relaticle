import { CircleCheck, CircleX, Download, Link, ListOrdered, Minus, Play, Plus, RefreshCw, Repeat, Tag, TriangleAlert, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { Dialog } from '../Dialog';
import { PathIcon } from '../PathIcon';
import { catchUp, keepProp } from './catch-up';
import { capsLook, headLook, navButton, panelLook, StepNav, StepPages, stripLook } from './parts';
import type { LinkedRecord, Preview, PreviewAsked, PreviewCell, PreviewRow, Run, Step } from './types';

const MATCHES_EVERY = 1000;
const RUN_EVERY = 2000;

export function PreviewStep({ url, preview, onGo }: { url: string; preview: Preview; onGo: (step: Step) => void }) {
    const t = useStrings();
    const [isAsking, setIsAsking] = useState(false);
    const [isStarting, setIsStarting] = useState(false);
    const { asked, isLate, shown, ask, read } = usePreview(url, preview);
    const { run, matching, pages } = preview;

    const start = async () => {
        setIsStarting(true);

        try {
            const { run: started } = await request<{ run: Run | null }>(`${url}/run`, { method: 'POST' });

            // Without a run the records of the rows are still looked up, so the page reads again.
            await (started ? keepProp('preview', { ...preview, run: started, warnings: [] }) : read());
        } catch (failure) {
            catchUp(failure);
        }

        setIsStarting(false);
        setIsAsking(false);
    };

    return (
        <>
            <div className="flex min-h-80 flex-1 flex-col sm:overflow-hidden">
                {run ? (
                    <RunState run={run} />
                ) : (
                    preview.warnings.map((warning) => (
                        <div key={warning} className="mb-3 flex shrink-0 items-start gap-2.5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-xs text-warning-800 dark:border-warning-500/30 dark:bg-warning-950/30 dark:text-warning-300">
                            <TriangleAlert className="mt-0.5 size-4 shrink-0 text-warning-500" />
                            <p>{warning}</p>
                        </div>
                    ))
                )}
                <div className={cn(panelLook, 'min-h-0')} aria-busy={isLate}>
                    <div className={cn(headLook, 'shrink-0 max-sm:bg-transparent max-sm:px-4 max-sm:py-0 max-sm:dark:bg-transparent')}>
                        <div className={cn('flex gap-1 text-xs max-sm:-mx-4 max-sm:gap-2 max-sm:px-4 max-sm:pb-2 max-sm:text-sm sm:flex-wrap', stripLook)}>
                            {preview.tabs.map((tab) => (
                                <button
                                    key={tab.link}
                                    type="button"
                                    aria-pressed={tab.link === asked.link}
                                    className={cn(
                                        'flex items-center gap-1.5 rounded px-2.5 py-1.5 font-medium whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset tablet:min-h-11 max-sm:min-h-11 max-sm:shrink-0 max-sm:rounded-full max-sm:px-3',
                                        tab.link === asked.link ? 'bg-primary-100 text-primary-700 dark:bg-primary-900/50 dark:text-primary-300' : 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800',
                                    )}
                                    onClick={() => ask({ link: tab.link, page: 1 })}
                                >
                                    <PathIcon d={tab.icon} className="size-3.5" />
                                    {tab.label}
                                    <span className="text-gray-500 dark:text-gray-400">{tab.count}</span>
                                </button>
                            ))}
                        </div>
                    </div>
                    <div className="flex shrink-0 items-center gap-4 border-b border-gray-200 px-3 py-2 text-xs text-gray-500 max-sm:px-4 max-sm:text-sm dark:border-gray-700 dark:text-gray-400">
                        {preview.rows ? (
                            <>
                                <Total icon={Plus} tone="text-success-500" count={preview.totals.create} label={t('preview.will_create')} />
                                <Total icon={RefreshCw} tone="text-primary-500" count={preview.totals.other} label={t('preview.will_update')} />
                            </>
                        ) : (
                            <>
                                <Total icon={Link} tone="text-primary-500" count={preview.totals.other} label={t('preview.will_link')} />
                                <Total icon={Plus} tone="text-success-500" count={preview.totals.create} label={t('preview.will_create')} />
                            </>
                        )}
                    </div>
                    <div key={`${shown.link}:${shown.page}`} className={cn('min-h-0 flex-1 transition-opacity sm:overflow-auto', isLate && 'opacity-60 delay-150')}>
                        {preview.rows ? <Rows rows={preview.rows} columns={preview.columns} /> : <Records records={preview.records ?? []} />}
                    </div>
                    <StepPages pages={pages} onPage={(page) => ask({ page })} />
                </div>
            </div>
            {!run && (
                <StepNav>
                    <Button variant="outline" className={navButton} onClick={() => onGo('review')}>
                        {t('back')}
                    </Button>
                    <Button className={navButton} disabled={matching !== 'done'} onClick={() => setIsAsking(true)}>
                        {matching === 'running' ? <RefreshCw className="animate-spin" /> : matching === 'failed' ? <TriangleAlert /> : <Play />}
                        {t(matching === 'running' ? 'preview.matching' : matching === 'failed' ? 'preview.matching_failed' : 'preview.start')}
                    </Button>
                </StepNav>
            )}
            {isAsking && <Dialog heading={t('actions.start_import.heading')} description={preview.question} submit={t('actions.start_import.submit')} cancel={t('actions.cancel')} busy={isStarting} onSubmit={() => void start()} onClose={() => setIsAsking(false)} />}
        </>
    );
}

function usePreview(url: string, preview: Preview) {
    const shown = preview.asked ?? { link: null, page: 1 };
    const [asked, setAsked] = useState<PreviewAsked>(shown);
    const latest = useRef(shown);
    const reading = useRef<AbortController | null>(null);
    const { run, matching } = preview;
    const isRunning = run?.status === 'importing';

    useEffect(() => () => reading.current?.abort(), []);

    const read = async (next: PreviewAsked = latest.current, isQuiet = false) => {
        reading.current?.abort();

        const { signal } = (reading.current = new AbortController());

        latest.current = next;
        setAsked(next);

        try {
            const answer = await request<Preview>(`${url}/preview?${new URLSearchParams({ ...(next.link !== null && { link: next.link }), page: String(next.page) })}`, { signal });

            await keepProp('preview', { ...answer, asked: next });
        } catch (failure) {
            if (signal.aborted) {
                return;
            }

            latest.current = shown;
            setAsked(shown);

            if (!isQuiet) {
                catchUp(failure);
            }
        }
    };

    useRepeat(() => read(undefined, true), matching === 'running' && !run ? MATCHES_EVERY : null);

    useRepeat(async () => {
        const { run: now } = await request<{ run: Run | null }>(`${url}/run`);

        await (now?.status === 'importing' ? keepProp('preview', { ...preview, run: now }) : read(undefined, true));
    }, isRunning ? RUN_EVERY : null);

    return { asked, shown, isLate: asked.link !== shown.link || asked.page !== shown.page, read, ask: (changed: Partial<PreviewAsked>) => void read({ ...latest.current, ...changed }) };
}

// Asks again some time after each answer, also after a lost connection.
function useRepeat(run: () => Promise<unknown>, every: number | null) {
    const latest = useRef(run);

    latest.current = run;

    useEffect(() => {
        if (every === null) {
            return;
        }

        let timer = 0;

        const wait = () => {
            timer = window.setTimeout(() => void latest.current().catch(() => {}).then(() => timer && wait()), every);
        };

        wait();

        return () => {
            clearTimeout(timer);
            timer = 0;
        };
    }, [every]);
}

function RunState({ run }: { run: Run }) {
    const t = useStrings();

    if (run.status === 'importing') {
        return (
            <div role="status" className={cn(runLook, 'flex items-center gap-3')}>
                <RefreshCw className="size-5 shrink-0 animate-spin text-primary-600 dark:text-primary-400" />
                <div className="min-w-0 flex-1">
                    <div className="mb-1.5 flex items-center justify-between">
                        <p className="text-sm font-medium text-gray-900 dark:text-white">
                            {t('preview.importing')} <span className="text-xs font-normal text-gray-500 dark:text-gray-400">{run.progress}</span>
                        </p>
                        <span className="text-xs font-medium text-gray-700 dark:text-gray-300">{run.percent}%</span>
                    </div>
                    <div className="h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div className="h-full rounded-full bg-primary-500 transition-all duration-500 ease-out" style={{ width: `${run.percent}%` }} />
                    </div>
                </div>
            </div>
        );
    }

    const isFailed = run.status === 'failed';
    const Icon = isFailed ? CircleX : CircleCheck;

    return (
        <div role="status" className={cn(runLook, 'flex items-center gap-3 max-sm:flex-wrap')}>
            <Icon className={cn('size-5 shrink-0', isFailed ? 'text-danger-600 dark:text-danger-400' : 'text-success-600 dark:text-success-400')} />
            <div className="min-w-0 max-sm:flex-1">
                <p className="text-sm font-medium text-gray-900 max-sm:text-base dark:text-white">{t(isFailed ? 'preview.failed' : 'preview.complete')}</p>
                {isFailed && <p className="text-xs text-gray-500 max-sm:text-sm dark:text-gray-400">{t('preview.failed_description')}</p>}
            </div>
            <div className="ml-auto flex shrink-0 items-center gap-4 text-xs text-gray-500 max-sm:ml-0 max-sm:w-full max-sm:text-sm dark:text-gray-400">
                <Result count={run.created} label={t('preview.created')} tone="text-success-700 dark:text-success-300" />
                <Result count={run.updated} label={t('preview.updated')} tone="text-primary-700 dark:text-primary-300" />
                <Result count={run.failed} label={t('preview.failed_rows')} tone="text-danger-700 dark:text-danger-300" />
            </div>
            {run.failedRowsUrl && (
                <ButtonLink variant="outline" href={run.failedRowsUrl} target="_blank" className={cn(navButton, 'max-sm:w-full')}>
                    <Download />
                    {t('actions.download_failed_rows')}
                </ButtonLink>
            )}
            {run.continueUrl && (
                <ButtonLink href={run.continueUrl} className={cn(navButton, 'max-sm:w-full')}>
                    {t('preview.continue_with_assistant')}
                </ButtonLink>
            )}
        </div>
    );
}

const runLook = 'mb-3 shrink-0 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5';

const Result = ({ count, label, tone }: { count: string; label: string; tone: string }) => (
    <span className="flex items-center gap-1.5">
        <span className={cn('font-semibold', tone)}>{count}</span>
        {label}
    </span>
);

const Total = ({ icon: Icon, tone, count, label }: { icon: LucideIcon; tone: string; count: string; label: string }) => (
    <span className="flex items-center gap-1">
        <Icon className={cn('size-3.5 shrink-0', tone)} />
        <span className="font-medium text-gray-700 dark:text-gray-300">{count}</span>
        {label}
    </span>
);

const ACTIONS = { create: { icon: Plus, tone: 'text-success-500' }, update: { icon: RefreshCw, tone: 'text-primary-500' }, skip: { icon: Minus, tone: 'text-gray-400' } };
const MARKS = { link: { icon: Link, tone: 'text-primary-500' }, create: { icon: Plus, tone: 'text-success-500' }, problem: { icon: TriangleAlert, tone: 'text-warning-500' } };

const wideCell = 'sm:w-36 sm:shrink-0 sm:border-r sm:border-gray-200 sm:px-2 sm:dark:border-gray-700';
const markCell = 'sm:w-8 sm:shrink-0 sm:border-r sm:border-gray-200 sm:dark:border-gray-700';

// A record to import reads as a line of the table. On a phone it is its name, with every other value on the lines under it.
function Rows({ rows, columns }: { rows: PreviewRow[]; columns: Preview['columns'] }) {
    const t = useStrings();

    return (
        <div className="sm:min-w-max">
            <div className={cn(capsLook, 'sticky top-0 z-10 flex items-stretch border-b border-gray-200 bg-gray-50 text-[0.625rem] max-sm:hidden dark:border-gray-700 dark:bg-gray-800')}>
                <span className={cn(markCell, 'py-1.5')} />
                {columns.map((column) => (
                    <span key={column.source} title={column.label} className={cn(wideCell, 'flex items-center gap-1 py-1.5')}>
                        <PathIcon d={column.icon} className="size-3 shrink-0" />
                        <span className="truncate">{column.label}</span>
                    </span>
                ))}
            </div>
            <ul>
                {rows.map((row) => {
                    const action = row.action && ACTIONS[row.action];

                    return (
                        <li key={row.number} data-slot="import-record" className="border-b border-gray-100 text-sm max-sm:relative max-sm:py-3 max-sm:pr-4 max-sm:pl-12 max-sm:text-sm/6 sm:flex sm:items-stretch dark:border-gray-800">
                            <span className={cn(markCell, 'flex items-center justify-center max-sm:absolute max-sm:top-4 max-sm:left-4 sm:py-2')}>{action && <action.icon className={cn('size-4 max-sm:size-5', action.tone)} />}</span>
                            {row.cells.map((cell, index) => (
                                <Cell key={index} cell={cell} label={columns[index]?.label ?? ''} isTitle={index === 0} />
                            ))}
                        </li>
                    );
                })}
            </ul>
            {rows.length === 0 && <Empty>{t('preview.empty')}</Empty>}
        </div>
    );
}

function Cell({ cell, label, isTitle }: { cell: PreviewCell; label: string; isTitle: boolean }) {
    const mark = cell?.mark && MARKS[cell.mark];

    return (
        <span className={cn(wideCell, 'min-w-0 items-center sm:flex sm:py-2', cell === null ? 'max-sm:hidden' : isTitle ? 'max-sm:block max-sm:text-base/6 max-sm:font-medium' : 'max-sm:mr-3 max-sm:inline-block max-sm:max-w-full max-sm:text-gray-500 max-sm:dark:text-gray-400')}>
            {cell && (
                <>
                    {!isTitle && <span className="sm:hidden">{label} </span>}
                    <span title={cell.title} className={cn('min-w-0 truncate sm:text-xs', mark && 'inline-flex max-w-full items-center gap-1 align-bottom', cell.mark === 'problem' ? 'cursor-help text-warning-700 dark:text-warning-400' : 'text-gray-900 dark:text-white')}>
                        {mark ? (
                            <>
                                <mark.icon className={cn('size-3.5 shrink-0', mark.tone)} />
                                <span className="truncate">{cell.text}</span>
                            </>
                        ) : (
                            cell.text
                        )}
                    </span>
                </>
            )}
        </span>
    );
}

const partLook = 'flex items-center px-2 sm:border-r sm:border-gray-200 sm:dark:border-gray-700';

function Records({ records }: { records: LinkedRecord[] }) {
    const t = useStrings();

    return (
        <>
            <div className={cn(capsLook, 'sticky top-0 z-10 flex items-stretch border-b border-gray-200 bg-gray-50 text-[0.625rem] max-sm:hidden dark:border-gray-700 dark:bg-gray-800')}>
                <span className={cn(markCell, 'py-1.5')} />
                {(
                    [
                        [Tag, 'value', cn(partLook, 'w-2/5')],
                        [Repeat, 'resolution', cn(partLook, 'w-2/5')],
                        [ListOrdered, 'rows', 'flex flex-1 items-center justify-end px-2'],
                    ] as const
                ).map(([Icon, name, look]) => (
                    <span key={name} className={cn(look, 'gap-1 py-1.5')}>
                        <Icon className="size-3 shrink-0" />
                        {t(`preview.${name}`)}
                    </span>
                ))}
            </div>
            <ul>
                {records.map((record) => {
                    const { icon: Icon, tone } = MARKS[record.action];

                    return (
                        <li key={`${record.action}:${record.name}`} className="flex items-stretch border-b border-gray-100 text-sm max-sm:min-h-14 max-sm:items-center max-sm:px-4 dark:border-gray-800">
                            <span className={cn(markCell, 'flex w-8 shrink-0 items-center py-2 sm:justify-center')}>
                                <Icon className={cn('size-4', tone)} />
                            </span>
                            <span className={cn(partLook, 'w-2/5 min-w-0 py-2 max-sm:w-auto max-sm:flex-1 max-sm:pl-0')}>
                                <span title={record.name} className="truncate text-xs text-gray-900 max-sm:text-base dark:text-white">
                                    {record.text}
                                </span>
                            </span>
                            <span className={cn(partLook, 'w-2/5 py-2 max-sm:w-auto max-sm:shrink-0')}>
                                <span
                                    className={cn(
                                        'inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[0.6875rem] font-medium',
                                        record.action === 'link' ? 'bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300' : 'bg-success-50 text-success-700 dark:bg-success-900/30 dark:text-success-300',
                                    )}
                                >
                                    <Icon className="size-3" />
                                    {t(`preview.${record.action}`)}
                                </span>
                            </span>
                            <span className="flex flex-1 items-center justify-end px-2 py-2 text-xs text-gray-500 max-sm:flex-none max-sm:pr-0 dark:text-gray-400">{record.count}</span>
                        </li>
                    );
                })}
            </ul>
            {records.length === 0 && <Empty>{t('preview.empty_links')}</Empty>}
        </>
    );
}

const Empty = ({ children }: { children: ReactNode }) => <p className="flex items-center justify-center py-8 text-sm text-gray-500 dark:text-gray-400">{children}</p>;
