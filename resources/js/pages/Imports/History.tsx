import { router, usePage, usePoll } from '@inertiajs/react';
import { cn } from 'cn';
import { Download, TriangleAlert, Upload } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ButtonLink } from '../../components/ButtonLink';
import { PathIcon } from '../../components/PathIcon';
import { Questions } from '../../components/Questions';
import { headLook, SearchBox, SortableHead } from '../../components/record/listing';
import { Message } from '../../components/record/Message';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { ActiveFilters, FilterForm, FilterMenu, FilterSelect } from '../../components/table/FilterTools';
import { Pagination } from '../../components/table/Pagination';
import type { Direction, Rows } from '../../components/table/types';
import { ToneBadge, type Tone } from '../../components/ToneBadge';
import { Button } from '@/components/ui/button';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import { useIsPhone } from '../../lib/screen';
import { send } from '../../lib/send';
import { useStrings } from '../../lib/strings';

const COUNTS = { total: '', created: 'text-success-700 dark:text-success-400', updated: 'text-info-600 dark:text-info-400', skipped: 'text-muted-foreground', failed: 'text-danger-600 dark:text-danger-400' };
const TONES: Record<PastImport['status']['value'], Tone> = { completed: 'success', failed: 'danger', importing: 'warning' };
const NO_FILTERS = { type: null, status: null };
const POLL_EVERY = 10_000;

type Filters = { type: string | null; status: string | null };
type Selection = Filters & { search: string; direction: Direction; page: number; perPage: number };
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
    const isPhone = useIsPhone();
    const { sizes, types, statuses, imports } = usePage<HistoryPage>().props;
    const { asked, change, searchRound, clear, isLate } = useHistory();

    usePoll(POLL_EVERY, { only: ['imports'], onNetworkError: () => false, onHttpException: () => false });

    const active = [
        ...(asked.search ? [{ label: `${t('filtering.search.indicator')}: ${asked.search}`, remove: () => clear({}) }] : []),
        ...types.filter(({ id }) => id === asked.type).map(({ label }) => ({ label: `${t('history.columns.type')}: ${label}`, remove: () => change({ type: null }) })),
        ...statuses.filter(({ id }) => id === asked.status).map(({ label }) => ({ label: `${t('history.status')}: ${label}`, remove: () => change({ status: null }) })),
    ];

    return (
        <WorkspacePage title={t('history.title')}>
            <div data-slot="import-history" className="overflow-hidden bg-white max-sm:-mx-4 sm:rounded-xl sm:shadow-sm sm:ring-1 sm:ring-gray-950/5 dark:bg-gray-900 dark:sm:ring-white/10">
                <div className="flex items-center justify-end gap-2.5 border-b px-4 py-3 max-sm:pt-0 sm:pr-8 lg:pl-6">
                    <SearchBox key={searchRound} search={asked.search} placeholder={t('filtering.search.placeholder')} className="sm:h-9 sm:w-68" onSearch={(search) => change({ search })} />
                    <FilterMenu count={active.length - (asked.search ? 1 : 0)}>{(close) => <FilterFields asked={asked} onChange={change} onClose={close} />}</FilterMenu>
                </div>
                <ActiveFilters filters={active} onClear={() => clear(NO_FILTERS)} />
                <div aria-busy={isLate} className={isLate ? 'opacity-60 transition-opacity delay-150' : undefined}>
                    {imports.data.length === 0 ? (
                        <Message icon={<Upload className="size-5" />} heading={t('history.empty')} />
                    ) : isPhone ? (
                        <PhoneList imports={imports.data} />
                    ) : (
                        <WideTable imports={imports.data} direction={asked.direction} onDirection={(direction) => change({ direction })} />
                    )}
                </div>
                <Pagination rows={imports} sizes={sizes} perPage={asked.perPage} className="border-t" onPage={(page) => change({ page })} onPerPage={(perPage) => change({ perPage })} />
            </div>
            <Questions />
        </WorkspacePage>
    );
}

// The address holds what is asked for, so a link or a reload shows the same imports.
function useHistory() {
    const { selection } = usePage<HistoryPage>().props;
    const [asked, setAsked] = useState(selection);
    const [searchRound, setSearchRound] = useState(0);
    const [isLate, setIsLate] = useState(false);
    // The search box waits while the member types, and must not send the filters of before.
    const latest = useRef(asked);

    const change = (changed: Partial<Selection>) => {
        const next = { ...latest.current, page: 1, ...changed };
        const query = Object.fromEntries(Object.entries({ ...next, page: next.page > 1 ? next.page : null }).filter(([, value]) => value !== null && value !== ''));

        latest.current = next;
        setAsked(next);
        router.get(window.location.pathname, query, {
            only: ['imports', 'selection'],
            replace: true,
            preserveState: true,
            preserveScroll: true,
            onStart: () => setIsLate(true),
            onFinish: () => setIsLate(false),
        });
    };

    const clear = (changed: Partial<Filters>) => {
        setSearchRound((round) => round + 1);
        change({ ...changed, search: '' });
    };

    return { asked, change, searchRound, clear, isLate };
}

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

function WideTable({ imports, direction, onDirection }: { imports: PastImport[]; direction: Direction; onDirection: (direction: Direction) => void }) {
    const t = useStrings();
    const hasActions = imports.some(({ failedRowsUrl, isStalled }) => failedRowsUrl || isStalled);

    return (
        <Table aria-label={t('history.title')}>
            <TableHeader>
                <TableRow className="hover:bg-transparent">
                    <TableHead className={cn(headLook, 'pl-6')}>{t('history.columns.type')}</TableHead>
                    <TableHead className={headLook}>{t('history.columns.file')}</TableHead>
                    <TableHead className={headLook}>{t('history.status')}</TableHead>
                    {Object.keys(COUNTS).map((count) => (
                        <TableHead key={count} className={headLook}>
                            {t(`history.columns.${count}`)}
                        </TableHead>
                    ))}
                    <TableHead className={headLook}>{t('history.columns.user')}</TableHead>
                    <SortableHead name="created_at" label={t('history.columns.date')} sort={{ column: 'created_at', direction }} onSort={() => onDirection(direction === 'asc' ? 'desc' : 'asc')} />
                    {hasActions && <TableHead className={cn(headLook, actionsLook)} aria-label={t('history.actions_label')} />}
                </TableRow>
            </TableHeader>
            <TableBody>
                {imports.map((past) => (
                    <TableRow key={past.id} data-slot="past-import" className="group/import border-border">
                        <TableCell className={cn(cellLook, 'pl-6')}>
                            <ToneBadge tone="primary" className="gap-1">
                                <PathIcon d={past.type.icon} />
                                {past.type.label}
                            </ToneBadge>
                        </TableCell>
                        <TableCell title={past.file} className={cn(cellLook, 'truncate', hasActions ? 'max-w-40 2xl:max-w-58' : 'max-w-58')}>
                            {past.file}
                        </TableCell>
                        <TableCell className={cellLook}>
                            <ToneBadge tone={TONES[past.status.value]}>{past.status.label}</ToneBadge>
                        </TableCell>
                        {(Object.keys(COUNTS) as (keyof typeof COUNTS)[]).map((count) => (
                            <TableCell key={count} className={cn(cellLook, 'tabular-nums', COUNTS[count])}>
                                {past.counts[count]}
                            </TableCell>
                        ))}
                        <TableCell className={cellLook}>{past.member}</TableCell>
                        <TableCell className={cn(cellLook, !hasActions && 'border-r-0')} title={past.created.full}>
                            {past.created.ago}
                        </TableCell>
                        {hasActions && (
                            <TableCell className={cn(cellLook, actionsLook)}>
                                <Actions past={past} isShort />
                            </TableCell>
                        )}
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

const cellLook = 'h-10 border-r px-3 py-0';
// The table can be wider than its card, and what a member can do stays in sight.
const actionsLook = 'sticky right-0 border-r-0 bg-white bg-linear-to-r px-2 text-right group-hover/import:from-muted/50 group-hover/import:to-muted/50 dark:bg-gray-900';

function PhoneList({ imports }: { imports: PastImport[] }) {
    const t = useStrings();

    return (
        <ul aria-label={t('history.title')}>
            {imports.map((past) => (
                <li key={past.id} data-slot="past-import" className="pl-4 last:[&>div]:border-b-0">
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
            ))}
        </ul>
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
