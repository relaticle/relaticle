import { usePage, usePoll } from '@inertiajs/react';
import { cn } from 'cn';
import { Download, TriangleAlert, Upload } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { ButtonLink } from '../../components/ButtonLink';
import { PathIcon } from '../../components/PathIcon';
import { Questions } from '../../components/Questions';
import { Message } from '../../components/record/Message';
import { PagedList } from '../../components/settings/PagedList';
import { card, flush } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { usePagedList } from '../../components/settings/usePagedList';
import { FilterForm, FilterMenu, FilterSelect } from '../../components/table/FilterTools';
import type { Direction, Rows } from '../../components/table/types';
import { ToneBadge, type Tone } from '../../components/ToneBadge';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import { send } from '../../lib/send';
import { useStrings } from '../../lib/strings';

const COUNTS = { total: '', created: 'text-success-700 dark:text-success-400', updated: 'text-info-600 dark:text-info-400', skipped: 'text-muted-foreground', failed: 'text-danger-600 dark:text-danger-400' };
const TONES: Record<PastImport['status']['value'], Tone> = { completed: 'success', failed: 'danger', importing: 'warning' };
const NO_FILTERS = { type: null, status: null };
const POLL_EVERY = 10_000;

type Filters = { type: string | null; status: string | null };
type Selection = Filters & { search: string; direction: Direction; perPage: number };
type Choice = { id: string; label: string };
type PastImport = {
    id: string;
    type: { label: string; icon: string };
    file: string;
    status: { value: 'completed' | 'failed' | 'importing'; label: string };
    counts: Record<keyof typeof COUNTS, string>;
    summary: string;
    member: string | null;
    created: { ago: string; full: string; short: string };
    failedRowsUrl: string | null;
    isStalled: boolean;
};
type HistoryPage = { selection: Selection; sizes: number[]; types: Choice[]; statuses: Choice[]; imports: Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: PastImport[] } };

export default function History() {
    const t = useStrings();
    const title = t('history.title');
    const { sizes, types, statuses, imports } = usePage<HistoryPage>().props;
    const asking = useHistory();
    const { shown, ask: change } = asking;
    const hasActions = imports.data.some(({ failedRowsUrl, isStalled }) => failedRowsUrl || isStalled);

    const active = [
        ...types.filter(({ id }) => id === shown.type).map(({ label }) => ({ label: `${t('history.columns.type')}: ${label}`, remove: () => change({ type: null }) })),
        ...statuses.filter(({ id }) => id === shown.status).map(({ label }) => ({ label: `${t('history.status')}: ${label}`, remove: () => change({ status: null }) })),
    ];

    return (
        <WorkspacePage title={title}>
            <section className={cn(flush, card)}>
                <h2 className="sr-only">{title}</h2>
                <PagedList
                    label={title}
                    asking={asking}
                    list={imports}
                    sizes={sizes}
                    searchLabel={t('filtering.search.placeholder')}
                    tools={<FilterMenu count={active.length}>{(close) => <FilterFields asked={shown} onChange={change} onClose={close} />}</FilterMenu>}
                    filters={active}
                    onClear={() => asking.clearSearch(NO_FILTERS)}
                    sort={{ column: 'created_at', direction: shown.direction }}
                    onSort={() => change({ direction: shown.direction === 'asc' ? 'desc' : 'asc' })}
                    columns={[
                        { name: 'type', label: t('history.columns.type'), draw: ({ type }) => <TypeBadge {...type} /> },
                        { name: 'file', label: t('history.columns.file'), className: cn('truncate', hasActions ? 'max-w-40 2xl:max-w-58' : 'max-w-58'), draw: ({ file }) => <span title={file}>{file}</span> },
                        { name: 'status', label: t('history.status'), draw: ({ status }) => <ToneBadge tone={TONES[status.value]}>{status.label}</ToneBadge> },
                        ...Object.entries(COUNTS).map(([count, look]) => ({
                            name: count,
                            label: t(`history.columns.${count}`),
                            draw: ({ counts }: PastImport) => <span className={cn('tabular-nums', look)}>{counts[count as keyof typeof COUNTS]}</span>,
                        })),
                        { name: 'user', label: t('history.columns.user'), draw: ({ member }) => member },
                        { name: 'created_at', label: t('history.columns.date'), isSortable: true, draw: ({ created }) => <time title={created.full}>{created.ago}</time> },
                        // The table can be wider than its card, and what a member can do stays in sight.
                        ...(hasActions ? [{ name: 'actions', label: '', className: 'sticky right-0 bg-white px-2 text-right dark:bg-gray-900', draw: (past: PastImport) => <Actions past={past} isShort /> }] : []),
                    ]}
                    phoneRow={(past) => <Line key={past.id} past={past} />}
                    empty={<Message icon={<Upload className="size-5" />} heading={t('history.empty')} />}
                />
            </section>
            <Questions />
        </WorkspacePage>
    );
}

function useHistory() {
    const { selection, imports } = usePage<HistoryPage>().props;
    const history = usePagedList({
        asked: selection,
        list: imports,
        only: ['imports', 'selection'],
        queryOf: ({ type, status, direction, perPage }) => ({ ...(type && { type }), ...(status && { status }), direction, perPage }),
    });
    const { start, stop } = usePoll(POLL_EVERY, { only: ['imports'], onNetworkError: () => false, onHttpException: () => false });

    // An answer to the address of before would put its rows under the filters of now.
    useEffect(() => (history.busy ? stop() : start()), [history.busy, start, stop]);

    return history;
}

const TypeBadge = ({ icon, label }: PastImport['type']) => (
    <ToneBadge tone="primary" className="gap-1">
        <PathIcon d={icon} />
        {label}
    </ToneBadge>
);

function FilterFields({ asked, onChange, onClose }: { asked: Filters; onChange: (filters: Filters) => void; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const { types, statuses } = usePage<HistoryPage>().props;
    const [draft, setDraft] = useState<Filters>({ type: asked.type, status: asked.status });
    const all = { id: '', label: t('filtering.filters.select.placeholder') };

    const apply = () => {
        onChange(draft);
        onClose();
    };

    const reset = () => {
        setDraft(NO_FILTERS);
        onChange(NO_FILTERS);
    };

    return (
        <FilterForm onApply={apply} onReset={reset}>
            <FilterSelect id={`${id}-type`} label={t('history.columns.type')} value={draft.type ?? ''} options={[all, ...types]} onChange={(type) => setDraft({ ...draft, type: type || null })} />
            <FilterSelect id={`${id}-status`} label={t('history.status')} value={draft.status ?? ''} options={[all, ...statuses]} onChange={(status) => setDraft({ ...draft, status: status || null })} />
        </FilterForm>
    );
}

function Line({ past }: { past: PastImport }) {
    return (
        <li data-row={past.id} className="pl-4 last:[&>div]:border-b-0">
            <div className="border-b py-2.5 pr-4">
                <div className="flex items-baseline justify-between gap-3">
                    <span className="min-w-0 truncate text-base/6 font-medium">{past.file}</span>
                    <time className="shrink-0 text-sm text-muted-foreground">{past.created.short}</time>
                </div>
                <p className="flex items-center gap-1 text-sm/5.5 text-muted-foreground">
                    <PathIcon d={past.type.icon} className="size-4 shrink-0" />
                    {past.type.label}
                    <span className="mx-1">·</span>
                    <span className={past.status.value === 'failed' ? 'text-danger-600 dark:text-danger-400' : undefined}>{past.status.label}</span>
                </p>
                <p className="text-sm/5.5 text-muted-foreground">{past.summary}</p>
                <Actions past={past} />
            </div>
        </li>
    );
}

function Actions({ past, isShort = false }: { past: PastImport; isShort?: boolean }) {
    const t = useStrings();
    const { url } = useFrame();
    const look = (action: string) =>
        isShort ? { variant: 'ghost' as const, size: 'icon' as const, 'aria-label': t(`history.actions.${action}`), title: t(`history.actions.${action}`), className: red } : { variant: 'link' as const, className: cn(red, 'mr-4 h-11 gap-1 px-0') };

    const markFailed = () =>
        ask({
            title: t('history.actions.mark_failed'),
            body: t('history.actions.mark_failed_description'),
            submit: t('history.confirm'),
            tone: 'danger',
            run: () => send('post', `${url}/imports/${past.id}/failure`),
        });

    return (
        <>
            {past.failedRowsUrl && (
                <ButtonLink href={past.failedRowsUrl} target="_blank" {...look('failed_rows')}>
                    <Download />
                    {!isShort && t('history.actions.failed_rows')}
                </ButtonLink>
            )}
            {past.isStalled && (
                <Button tabIndex={0} onClick={markFailed} {...look('mark_failed')}>
                    <TriangleAlert />
                    {!isShort && t('history.actions.mark_failed')}
                </Button>
            )}
        </>
    );
}

const red = 'text-danger-600 hover:text-danger-600 dark:text-danger-400 dark:hover:text-danger-400';
