import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { Clock, Search, X } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Hint } from '@/components/ui/tooltip';
import { controlSize, Picker } from '../../components/form/Picker';
import { PathIcon } from '../../components/PathIcon';
import { PhoneRow, rowTitleLook } from '../../components/PhoneRow';
import { Message } from '../../components/record/Message';
import { ActivityChanges, type Opened } from '../../components/settings/ActivityChanges';
import { PagedList } from '../../components/settings/PagedList';
import { card, flush } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { usePagedList } from '../../components/settings/usePagedList';
import { FilterForm, FilterMenu, FilterSelect } from '../../components/table/FilterTools';
import type { Rows, Sort } from '../../components/table/types';
import { ToneBadge, type BadgeTone } from '../../components/ToneBadge';
import { useStrings, type Translate } from '../../lib/strings';

type Change = { label: string; old: string; new: string; title: string };

type Entry = {
    id: number;
    when: { text: string; short: string; full: string };
    who: string;
    isMember: boolean;
    source: { label: string; tone: BadgeTone } | null;
    event: { label: string; tone: BadgeTone; icon: string };
    type: { label: string; icon: string | null };
    record: string;
    // Import runs and destroyed records have none.
    isLive: boolean;
    isGone: boolean;
    url: string | null;
    change: Change | null;
    more: number;
    hasMore: boolean;
};

const PICKED = ['event', 'type', 'causer', 'source'] as const;
const DAYS = ['from', 'until'] as const;

type Picked = (typeof PICKED)[number];
type Filters = Record<Picked | (typeof DAYS)[number], string | null>;
type Asks = { search: string; perPage: number; sort: Sort | null; filters: Filters };

type Props = {
    asked: Asks;
    sizes: number[];
    list: Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: Entry[] };
    choices: Record<Picked, { id: string; label: string }[]>;
};

const LIST = ['list', 'asked'];
const NO_FILTERS: Filters = { event: null, type: null, causer: null, source: null, from: null, until: null };

const labelOf = (name: keyof Filters, t: Translate) => t(`activity.filters.${name === 'type' ? 'subject_type' : name}`);

// Words older links already carry, so an address that somebody kept still shows the same rows.
const queryOf = ({ sort, filters: { event, type, causer, source, from, until } }: Asks) => {
    const picked = { event, subject_type: type, causer, source };
    const days = { ...(from && { from }), ...(until && { until }) };
    const filters = {
        ...Object.fromEntries(Object.entries(picked).flatMap(([name, value]) => (value ? [[name, { value }]] : []))),
        ...((from || until) && { created_at: days }),
    };

    return { ...(Object.keys(filters).length > 0 && { filters }), ...(sort && { sort: `${sort.column}:${sort.direction}` }) };
};

export default function Activity() {
    const t = useStrings();
    const title = t('title');
    const { asked, sizes, list, choices } = usePage<Props>().props;
    const asking = usePagedList({ asked, list, only: LIST, queryOf });
    const [opened, setOpened] = useState<Opened | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const { filters } = asking.shown;

    const without = (name: keyof Filters) => () => asking.ask({ filters: { ...asking.asked.filters, [name]: null } });
    const clear = () => asking.clearSearch({ filters: NO_FILTERS });

    const active = [
        ...PICKED.flatMap((name) => (filters[name] ? [{ label: `${labelOf(name, t)}: ${choices[name].find(({ id }) => id === filters[name])?.label ?? t('activity.former_member')}`, remove: without(name) }] : [])),
        ...DAYS.flatMap((name) => (filters[name] ? [{ label: `${labelOf(name, t)}: ${filters[name]}`, remove: without(name) }] : [])),
    ];

    const open = ({ id, record, type, event, who, when }: Entry) => {
        setOpened({ id, icon: event.icon, name: record, about: [type.label, event.label, who, when.full].join(' · ') });
        setIsOpen(true);
    };

    const isNarrowed = asking.shown.search !== '' || active.length > 0;

    return (
        <WorkspacePage title={title}>
            <section className={cn(flush, card)}>
                <h2 className="sr-only">{title}</h2>
                <PagedList
                    label={title}
                    asking={asking}
                    list={list}
                    sizes={sizes}
                    searchLabel={t('activity.search_placeholder')}
                    tools={
                        <FilterMenu count={active.length}>
                            {(close) => (
                                <FilterFields
                                    filters={filters}
                                    choices={choices}
                                    onApply={(next) => {
                                        asking.ask({ filters: next });
                                        close();
                                    }}
                                    onReset={() => asking.ask({ filters: NO_FILTERS })}
                                />
                            )}
                        </FilterMenu>
                    }
                    filters={active}
                    onClear={clear}
                    sort={asking.shown.sort}
                    onSort={(sort) => asking.ask({ sort })}
                    urlOf={({ url }) => url}
                    columns={[
                        { name: 'created_at', label: t('activity.columns.created_at'), isSortable: true, draw: ({ when }) => <When {...when} /> },
                        { name: 'causer', label: t('activity.columns.causer'), draw: ({ who, isMember }) => <span className={isMember ? 'font-medium' : 'text-gray-500 dark:text-gray-400'}>{who}</span> },
                        { name: 'source', label: t('activity.columns.source'), draw: ({ source }) => (source ? <ToneBadge tone={source.tone}>{source.label}</ToneBadge> : <Nothing />) },
                        { name: 'event', label: t('activity.columns.event'), draw: ({ event }) => <EventBadge {...event} /> },
                        { name: 'type', label: t('activity.columns.subject_type'), draw: ({ type }) => <TypeName {...type} /> },
                        { name: 'record', label: t('activity.columns.record'), isName: true, className: 'w-1/5 min-w-32 whitespace-normal lg:min-w-40', draw: (entry) => <RecordName entry={entry} /> },
                        { name: 'changes', label: t('activity.columns.changes'), isApart: true, className: 'w-1/3 min-w-56 whitespace-normal', draw: (entry) => <FirstChange entry={entry} onOpen={() => open(entry)} /> },
                    ]}
                    phoneRow={(entry) => <Line key={entry.id} entry={entry} onOpen={() => open(entry)} />}
                    empty={
                        isNarrowed ? (
                            <Message icon={<Search className="size-5" />} heading={t('activity.no_results.heading')} text={t('activity.no_results.description')}>
                                <Button variant="outline" className="max-sm:h-11" onClick={clear}>
                                    <X />
                                    {t('activity.no_results.action')}
                                </Button>
                            </Message>
                        ) : (
                            <Message icon={<Clock className="size-5" />} heading={t('activity.empty.heading')} text={t('activity.empty.description')} />
                        )
                    }
                />
            </section>
            <ActivityChanges opened={opened} isOpen={isOpen} onClose={() => setIsOpen(false)} />
        </WorkspacePage>
    );
}

const When = ({ text, full }: Entry['when']) => (
    <Hint text={full}>
        <span>{text}</span>
    </Hint>
);

const Nothing = () => <span className="text-gray-400 dark:text-gray-500">{useStrings()('none')}</span>;

const EventBadge = ({ label, tone, icon }: Entry['event']) => (
    <ToneBadge tone={tone}>
        <PathIcon d={icon} />
        {label}
    </ToneBadge>
);

// A tablet only has room for the icon.
const TypeName = ({ label, icon }: Entry['type']) => (
    <span title={label} className="flex items-center gap-1 text-gray-500 dark:text-gray-400">
        {icon && <PathIcon d={icon} className="size-4 shrink-0" />}
        <span className={icon ? 'max-lg:sr-only' : undefined}>{label}</span>
    </span>
);

function RecordName({ entry: { record, isGone, isLive } }: { entry: Entry }) {
    const t = useStrings();

    return (
        <Hint text={isGone ? t('activity.record_destroyed') : ''}>
            <span className={cn('font-medium wrap-anywhere', !isLive && 'text-gray-500 dark:text-gray-400')}>{record}</span>
        </Hint>
    );
}

const ChangeText = ({ change: { label, old, new: now, title }, className }: { change: Change; className?: string }) => (
    <span title={title} className={cn('text-gray-500 dark:text-gray-400', className)}>
        {label}: <span className="line-through decoration-gray-300 max-sm:no-underline dark:decoration-gray-600">{old}</span>{' '}
        <span aria-hidden="true" className="text-gray-300 max-sm:text-inherit sm:dark:text-gray-600">
            →
        </span>{' '}
        <span className="font-medium text-gray-950 max-sm:text-inherit sm:dark:text-white">{now}</span>
    </span>
);

function FirstChange({ entry: { change, more, hasMore }, onOpen }: { entry: Entry; onOpen: () => void }) {
    const t = useStrings();

    if (!change) {
        return <Nothing />;
    }

    return (
        <div className="flex flex-col items-start py-1">
            <ChangeText change={change} className="line-clamp-2 wrap-anywhere" />
            {more > 0 && <span className="text-gray-500 dark:text-gray-400">{t('more', { count: more })}</span>}
            {hasMore && <OpenChanges more={more} onOpen={onOpen} className="touch-target relative" />}
        </div>
    );
}

function OpenChanges({ more, className, onOpen }: { more: number; className?: string; onOpen: () => void }) {
    const t = useStrings();

    return (
        <button
            type="button"
            className={cn('rounded-sm text-sm font-medium text-primary-600 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring dark:text-primary-400', className)}
            onClick={onOpen}
        >
            {t(more > 0 ? 'activity.changes_modal.trigger' : 'activity.changes_modal.trigger_full')}
        </button>
    );
}

// A row on a phone: the record over who did what, and under it the first change.
function Line({ entry, onOpen }: { entry: Entry; onOpen: () => void }) {
    const { id, url, record, who, isMember, event, when, change, more, hasMore } = entry;
    const look = cn(rowTitleLook, !url && 'after:hidden');

    return (
        <PhoneRow
            data-row={id}
            title={
                url ? (
                    <a href={url} className={look}>
                        {record}
                    </a>
                ) : (
                    <span className={look}>{record}</span>
                )
            }
            lines={[
                <span className={isMember ? 'font-medium' : undefined}>{who}</span>,
                <>
                    <PathIcon d={event.icon} className="mr-1 inline size-4 align-text-bottom" />
                    {event.label}
                </>,
            ]}
            below={
                change && (
                    <div className="-mt-0.5 flex items-center gap-3 pr-4 pb-2.5 text-sm/5">
                        <ChangeText change={change} className="min-w-0 flex-1 truncate" />
                        {hasMore && <OpenChanges more={more} onOpen={onOpen} className="relative z-1 shrink-0 after:absolute after:-inset-3" />}
                    </div>
                )
            }
        >
            <span className="shrink-0 pr-4 pl-3 text-sm text-muted-foreground tabular-nums">{when.short}</span>
        </PhoneRow>
    );
}

type FieldsProps = { filters: Filters; choices: Props['choices']; onApply: (filters: Filters) => void; onReset: () => void };

function FilterFields({ filters, choices, onApply, onReset }: FieldsProps) {
    const t = useStrings();
    const id = useId();
    const [draft, setDraft] = useState(filters);
    const all = t('filtering.filters.select.placeholder');
    const change = (name: keyof Filters) => (value: string) => setDraft({ ...draft, [name]: value || null });

    const reset = () => {
        setDraft(NO_FILTERS);
        onReset();
    };

    const select = (name: Picked) => <FilterSelect id={`${id}-${name}`} label={labelOf(name, t)} value={draft[name] ?? ''} options={[{ id: '', label: all }, ...choices[name]]} onChange={change(name)} />;

    return (
        <FilterForm onApply={() => onApply(draft)} onReset={reset}>
            {select('event')}
            {select('type')}
            <div className="flex flex-col gap-2">
                <Label id={`${id}-causer-label`} htmlFor={`${id}-causer`}>
                    {labelOf('causer', t)}
                </Label>
                <Picker
                    id={`${id}-causer`}
                    label={labelOf('causer', t)}
                    options={choices.causer}
                    chosen={choices.causer.filter((member) => member.id === draft.causer)}
                    placeholder={all}
                    searchLabel={t('ui.search')}
                    onChange={([member]) => change('causer')(member?.id ?? '')}
                />
            </div>
            {select('source')}
            {DAYS.map((name) => (
                <div key={name} className="flex flex-col gap-2">
                    <Label htmlFor={`${id}-${name}`}>{labelOf(name, t)}</Label>
                    <Input id={`${id}-${name}`} type="date" value={draft[name] ?? ''} className={controlSize} onChange={(event) => change(name)(event.target.value)} />
                </div>
            ))}
        </FilterForm>
    );
}
