import { router } from '@inertiajs/react';
import { ArrowRight, ChevronDown, Funnel, RefreshCw, Search, Settings } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Panel, PanelItem, PanelRule, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { capsLook, cardLook, headLook, navButton, panelLook, StepNav, StepPages, stripLook } from './parts';
import { ReviewRow } from './ReviewRow';
import type { Review, ReviewChoice, ReviewChoices, ReviewColumn, SelectedColumn, Step } from './types';
import { useReview, type ReviewStore } from './useReview';

type Props = { url: string; review: Review; choices: ReviewChoices; onGo: (step: Step) => void };

export function ReviewStep({ url, review, choices, onGo }: Props) {
    const t = useStrings();
    const store = useReview(url, review);
    const [isLeaving, setIsLeaving] = useState(false);
    const { selected, columns, rows } = review;
    const column = columns.find(({ source }) => source === selected.source);

    // A value that was typed last is saved before the page goes on.
    const leave = async () => {
        setIsLeaving(true);

        if (await store.settled()) {
            router.put(`${url}/step`, { step: 'previewing' }, { onError: () => void tellFailure(), onFinish: () => setIsLeaving(false) });
        } else {
            setIsLeaving(false);
        }
    };

    return (
        <>
            {review.failure && (
                <div role="alert" className="mb-4 flex items-center justify-between gap-4 rounded-xl bg-danger-50 p-4 text-sm text-danger-700 dark:bg-danger-950/50 dark:text-danger-300">
                    {review.failure}
                    <Button variant="destructive" className="max-sm:h-11" onClick={store.retry}>
                        {t('review.retry')}
                    </Button>
                </div>
            )}
            <div className="flex min-h-48 flex-1 gap-4 max-md:flex-col md:overflow-hidden">
                <ColumnList columns={columns} open={store.asked.column} onOpen={(source) => store.ask({ column: source, filter: 'all' })} />
                <section aria-label={selected.source} aria-busy={store.isLate || rows === null} className={panelLook}>
                    <div className={cn(headLook, 'flex shrink-0 items-start justify-between gap-2 max-sm:flex-col max-sm:rounded-none max-sm:px-4')}>
                        <div className="min-w-0">
                            <h2 className="text-sm font-medium wrap-anywhere text-gray-900 max-sm:text-base/6 dark:text-white">{selected.source}</h2>
                            <p className="text-[0.625rem]/4 text-gray-500 max-sm:text-sm/5 dark:text-gray-400">
                                {t('review.mapped_to')} <span className="font-medium">{column?.label}</span>
                                {rows && ` · ${rows.unique}`}
                            </p>
                        </div>
                        {rows && selected.format && <FormatPicker key={selected.source} format={selected.format} onPick={store.setFormat} />}
                    </div>
                    {rows === null ? (
                        <Checking key={selected.source} />
                    ) : (
                        <>
                            <Filters store={store} counts={review.counts ?? {}} choices={choices} />
                            <div className={cn(capsLook, 'flex shrink-0 items-center border-b border-gray-200 bg-gray-50/50 px-3 py-1.5 text-[0.625rem] max-sm:hidden dark:border-gray-700 dark:bg-gray-800/30')}>
                                <span className="w-1/2">{t('review.raw')}</span>
                                <span className="w-6">
                                    <ArrowRight className="mx-auto size-3" />
                                </span>
                                <span className="flex-1">{t('review.mapped')}</span>
                            </div>
                            <ul key={store.shownKey} className={cn('flex-1 transition-opacity md:overflow-y-auto', store.isLate && 'opacity-60 delay-150')}>
                                {rows.data.map((value) => (
                                    <ReviewRow key={value.raw} row={value} column={selected} onChange={store.change} />
                                ))}
                                {rows.data.length === 0 && <NoValues store={store} filters={choices.filters} />}
                            </ul>
                            <StepPages pages={rows} onPage={(page) => store.ask({ page })} />
                        </>
                    )}
                </section>
            </div>
            <StepNav>
                <Button variant="outline" className={navButton} disabled={isLeaving} onClick={() => onGo('mapping')}>
                    {t('back')}
                </Button>
                <Button className={navButton} disabled={!review.canContinue || isLeaving} onClick={() => void leave()}>
                    {t('actions.continue.label')}
                </Button>
            </StepNav>
        </>
    );
}

// On a phone the columns are a strip, and the ones that need a fix come first.
function ColumnList({ columns, open, onOpen }: { columns: ReviewColumn[]; open: string; onOpen: (source: string) => void }) {
    const t = useStrings();

    return (
        <nav aria-label={t('review.columns')} className={cn(cardLook, 'max-md:max-h-48 max-sm:-mx-4 max-sm:max-h-none max-sm:rounded-none max-sm:border-0 max-sm:bg-transparent md:w-56 md:shrink-0 max-sm:dark:bg-transparent')}>
            <div aria-hidden="true" className={cn(headLook, capsLook, 'shrink-0 max-sm:hidden')}>
                {t('review.columns')}
            </div>
            <ul className={cn('flex-1 overflow-y-auto max-sm:flex max-sm:gap-2 max-sm:overflow-y-hidden max-sm:px-4', stripLook)}>
                {columns.map((column) => {
                    const isOpen = column.source === open;

                    return (
                        <li key={column.source} className={cn('border-gray-100 max-sm:order-1 max-sm:shrink-0 sm:border-b sm:last:border-b-0 dark:border-gray-800', column.hasProblem && 'max-sm:order-0')}>
                            <button
                                type="button"
                                data-slot="import-review-column"
                                aria-current={isOpen ? 'true' : undefined}
                                className={cn(
                                    'flex w-full items-start gap-2 px-3 py-2.5 text-left transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-sm:h-full max-sm:min-h-12 max-sm:max-w-56 max-sm:rounded-xl max-sm:border max-sm:py-1.5',
                                    isOpen ? 'bg-primary-50 max-sm:border-primary-600 dark:bg-primary-950/30 max-sm:dark:border-primary-500' : 'hover:bg-gray-50 max-sm:border-gray-200 dark:hover:bg-gray-800/50 max-sm:dark:border-white/10',
                                )}
                                onClick={() => onOpen(column.source)}
                            >
                                <span className={cn('mt-0.5 flex size-5 shrink-0 items-center justify-center rounded', isOpen ? 'bg-primary-100 text-primary-500 dark:bg-primary-900/50 dark:text-primary-400' : 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400')}>
                                    <PathIcon d={column.icon} className="size-3" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex items-center gap-1.5">
                                        <span className={cn('truncate text-sm font-medium', isOpen ? 'text-primary-700 dark:text-primary-300' : 'text-gray-900 dark:text-white')}>{column.label}</span>
                                        {column.matcher && (
                                            <>
                                                <span className="text-gray-400 dark:text-gray-500">·</span>
                                                <span className="truncate text-xs text-gray-500 dark:text-gray-400">{column.matcher}</span>
                                            </>
                                        )}
                                    </span>
                                    <span className="block truncate text-[0.6875rem] text-gray-500 dark:text-gray-400">{column.source}</span>
                                </span>
                                {column.hasProblem && <span className="mt-2 size-1.5 shrink-0 rounded-full bg-amber-400 max-sm:size-2 max-sm:bg-warning-500" />}
                            </button>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

function FormatPicker({ format, onPick }: { format: NonNullable<SelectedColumn['format']>; onPick: (format: string) => void }) {
    const [isOpen, setIsOpen] = useState(false);
    const chosen = format.options.find((option) => option.value === format.value);

    return (
        <div className="flex shrink-0 flex-col items-end gap-1 max-sm:w-full max-sm:items-stretch">
            <Popover open={isOpen} onOpenChange={setIsOpen}>
                <PopoverTrigger
                    aria-haspopup="listbox"
                    render={<Button variant="outline" className="h-8.5 justify-start gap-1.5 bg-white font-normal max-sm:h-12 max-sm:text-base dark:border-gray-700 dark:bg-gray-900" />}
                >
                    <Settings />
                    <span className="text-gray-500 dark:text-gray-400">
                        {format.label} <span className="text-gray-900 dark:text-white">{chosen?.label}</span>
                    </span>
                    <ChevronDown className={cn('ml-auto size-3.5 transition-transform duration-150', isOpen && 'rotate-180')} />
                </PopoverTrigger>
                <Panel title={format.label.replace(/:$/, '')} role="listbox" align="end" sideOffset={4} className="w-64 max-sm:w-auto" onClose={() => setIsOpen(false)}>
                    {format.options.map((option) => (
                        <PanelItem
                            key={option.value}
                            role="option"
                            aria-selected={option.value === format.value}
                            isChosen={option.value === format.value}
                            className="h-auto! py-1.5 max-sm:min-h-14"
                            onClick={() => {
                                setIsOpen(false);

                                if (option.value !== format.value) {
                                    onPick(option.value);
                                }
                            }}
                        >
                            <span className="flex min-w-0 flex-col text-left">
                                {option.label}
                                <span className="truncate text-xs text-muted-foreground max-sm:text-sm">{option.description}</span>
                            </span>
                        </PanelItem>
                    ))}
                </Panel>
            </Popover>
            {format.note && <p className="text-[0.625rem] text-gray-500 max-sm:text-sm dark:text-gray-400">{format.note}</p>}
        </div>
    );
}

// The server says nothing about how far the checks are, so the bar only shows that they run.
function Checking() {
    const t = useStrings();
    const [percent, setPercent] = useState(5);

    useEffect(() => {
        const timer = setInterval(() => setPercent((now) => Math.min(90, now + Math.random() * 8)), 200);

        return () => clearInterval(timer);
    }, []);

    return (
        <div className="flex flex-1 items-center justify-center max-sm:px-4 max-sm:py-12">
            <div role="status" className="flex max-w-sm flex-col items-center text-center">
                <RefreshCw strokeWidth={1.75} className="size-12 animate-spin text-primary-500" />
                <p className="mt-6 text-sm font-medium text-gray-700 dark:text-gray-300">{t('review.checking')}</p>
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{t('review.checking_description')}</p>
                <div aria-hidden="true" className="mt-6 w-full">
                    <p className="mb-2 flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
                        <span className="font-medium text-gray-900 tabular-nums dark:text-white">{Math.round(percent)}%</span>
                        {t('review.complete')}
                    </p>
                    <div className="h-1.5 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                        <div className="h-full rounded-full bg-primary-500 transition-all duration-200" style={{ width: `${percent}%` }} />
                    </div>
                </div>
            </div>
        </div>
    );
}

const TYPING_DELAY = 300;

function Filters({ store, counts, choices }: { store: ReviewStore; counts: Record<string, number>; choices: ReviewChoices }) {
    const t = useStrings();
    const { asked, ask } = store;

    return (
        <div className="shrink-0 border-b border-gray-200 px-3 py-2 max-sm:px-4 dark:border-gray-700">
            <div className="flex items-center flex-wrap justify-between gap-x-3 gap-y-2 max-sm:flex-col max-sm:flex-nowrap max-sm:items-stretch max-sm:gap-3">
                <div className={cn('flex gap-1 text-xs max-sm:-mx-4 max-sm:gap-2 max-sm:px-4', stripLook)}>
                    {choices.filters.map((filter) => (
                        <button
                            key={filter.value}
                            type="button"
                            aria-pressed={asked.filter === filter.value}
                            className={cn(
                                'flex items-center gap-1 rounded px-2 py-1 whitespace-nowrap transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring tablet:min-h-11 max-sm:min-h-11 max-sm:shrink-0 max-sm:rounded-full max-sm:px-3 max-sm:text-sm',
                                asked.filter === filter.value ? 'bg-primary-100 text-primary-700 dark:bg-primary-900/50 dark:text-primary-300' : 'text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800',
                            )}
                            onClick={() => ask({ filter: filter.value })}
                        >
                            {filter.icon && <PathIcon d={filter.icon} className="size-3" />}
                            {filter.label} ({counts[filter.value] ?? 0})
                        </button>
                    ))}
                </div>
                <div className="flex items-center gap-2">
                    <SearchField search={asked.search} onSearch={(search) => ask({ search })} />
                    <SortPicker store={store} choices={choices} />
                </div>
            </div>
        </div>
    );
}

function SearchField({ search, onSearch }: { search: string; onSearch: (search: string) => void }) {
    const t = useStrings();
    const [typed, setTyped] = useState(search);
    const [known, setKnown] = useState(search);
    const typing = useRef(0);

    // A cleared search also empties what was typed.
    if (known !== search) {
        setKnown(search);
        setTyped(search);
    }

    useEffect(() => () => clearTimeout(typing.current), []);

    return (
        <label className="relative max-sm:min-w-0 max-sm:flex-1">
            <Search className="pointer-events-none absolute top-1/2 left-2 size-3.5 -translate-y-1/2 text-gray-400" />
            <input
                type="text"
                value={typed}
                maxLength={1000}
                autoComplete="off"
                placeholder={t('review.search')}
                aria-label={t('review.search')}
                className={cn(
                    'rounded border border-gray-200 bg-white py-1 pr-2 pl-7 text-xs text-gray-900 transition-all placeholder:text-gray-400 focus:w-48 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 focus:outline-none tablet:h-11 max-sm:h-11 max-sm:w-full max-sm:rounded-lg max-sm:text-base max-sm:focus:w-full dark:border-gray-700 dark:bg-gray-800 dark:text-white',
                    typed === '' ? 'w-32' : 'w-48',
                )}
                onChange={({ target }) => {
                    setTyped(target.value);
                    clearTimeout(typing.current);
                    typing.current = window.setTimeout(() => onSearch(target.value), TYPING_DELAY);
                }}
            />
        </label>
    );
}

function SortPicker({ store: { asked, ask }, choices }: { store: ReviewStore; choices: ReviewChoices }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const close = () => setIsOpen(false);
    const sort = choices.sorts.find(({ value }) => value === asked.sort);
    const direction = choices.directions.find(({ value }) => value === asked.direction);

    const item = (choice: ReviewChoice, isChosen: boolean, pick: () => void) => (
        <PanelItem
            key={choice.value}
            role="menuitemradio"
            aria-checked={isChosen}
            isChosen={isChosen}
            onClick={() => {
                close();
                pick();
            }}
        >
            {choice.icon && <PathIcon d={choice.icon} />}
            {choice.label}
        </PanelItem>
    );

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen: () => setIsOpen(true), onClose: close })}>
            <PopoverTrigger
                aria-haspopup="menu"
                aria-label={`${t('actions.sort')}: ${sort?.label}, ${direction?.label}`}
                render={<Button variant="outline" className="h-6.5 gap-1.5 rounded px-2 text-xs font-normal max-sm:h-11 max-sm:rounded-lg max-sm:px-3 max-sm:text-sm dark:border-gray-700 dark:bg-gray-800" />}
            >
                {direction?.icon && <PathIcon d={direction.icon} />}
                {sort?.label}
                <ChevronDown className="size-3" />
            </PopoverTrigger>
            <Panel title={t('actions.sort')} role="menu" align="end" sideOffset={4} className="w-52 max-sm:w-auto" onClose={close}>
                {choices.sorts.map((choice) => item(choice, choice.value === asked.sort, () => ask({ sort: choice.value })))}
                <PanelRule />
                {choices.directions.map((choice) => item(choice, choice.value === asked.direction, () => ask({ direction: choice.value })))}
            </Panel>
        </Popover>
    );
}

function NoValues({ store: { asked, ask }, filters }: { store: ReviewStore; filters: ReviewChoice[] }) {
    const t = useStrings();
    const isSearched = asked.search !== '';
    const isFiltered = asked.filter !== 'all';
    const Icon = isSearched ? Search : Funnel;
    const filter = filters.find(({ value }) => value === asked.filter)?.label ?? '';

    return (
        <li className="flex flex-col items-center justify-center px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
            {(isSearched || isFiltered) && <Icon strokeWidth={1.75} className="mb-2 size-8 text-gray-300 dark:text-gray-600" />}
            <span className="wrap-anywhere">{t(isSearched && isFiltered ? 'review.none_for_search_and_filter' : isSearched ? 'review.none_for_search' : isFiltered ? 'review.none_for_filter' : 'review.none', { search: asked.search, filter })}</span>
            {(isSearched || isFiltered) && (
                <button type="button" className="mt-2 text-xs text-primary-600 outline-none hover:underline focus-visible:underline tablet:min-h-11 max-sm:min-h-11 max-sm:text-sm dark:text-primary-400" onClick={() => ask({ search: '', filter: 'all' })}>
                    {t('review.clear_filters')}
                </button>
            )}
        </li>
    );
}
