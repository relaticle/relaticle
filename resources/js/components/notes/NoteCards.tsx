import { cn } from 'cn';
import { useEffect, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { LoadingList } from '../record/listing';
import { LoadFailed, Message } from '../record/Message';
import { Pagination } from '../table/Pagination';
import { RecordChip } from '../table/RecordChip';
import { RowLink } from '../table/RowLink';
import type { NoteCard } from './types';
import type { Notes } from './useNotes';

// The notes in the order they came, cut where a new period begins.
const byPeriod = (cards: NoteCard[]) => [...new Set(cards.map((card) => card.period))].map((period) => ({ period, group: cards.filter((card) => card.period === period) }));

export function NoteCards({ notes }: { notes: Notes }) {
    const t = useStrings();
    const scroller = useRef<HTMLDivElement>(null);
    const { table, cards, sizes, ask } = notes;
    const page = cards?.page;

    useEffect(() => {
        scroller.current?.scrollTo({ top: 0 });

        if (isPhone()) {
            window.scrollTo({ top: 0 });
        }
    }, [page]);

    if (table.failed) {
        return <LoadFailed onRetry={() => ask({ page: notes.asked.page })} />;
    }

    if (!cards) {
        return <LoadingCards />;
    }

    if (cards.data.length === 0) {
        return <NoNotes notes={notes} />;
    }

    return (
        <div ref={scroller} scroll-region="" className={cn('min-h-0 flex-1 transition-opacity duration-150 sm:overflow-y-auto', table.busy && 'opacity-50 delay-100')}>
            {byPeriod(cards.data).map(({ period, group }) => {
                const label = t(`resource.created_periods.${period}`);

                return (
                    <section key={period} aria-label={label} className="mt-10 first:mt-4 max-sm:mt-0!">
                        <h2 className="flex items-center gap-2 px-5 text-sm text-muted-foreground max-sm:h-9 max-sm:border-b max-sm:bg-gray-50 max-sm:px-4 lg:px-7 max-sm:dark:bg-gray-900 phone-under-bar z-2">
                            {label}
                            <span className="rounded-md bg-gray-100 px-1.5 text-xs/5 font-medium text-gray-600 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">{cards.counts[period]}</span>
                        </h2>
                        <ul className={gridLook}>
                            {group.map((card) => (
                                <Card key={card.id} card={card} />
                            ))}
                        </ul>
                    </section>
                );
            })}
            <Pagination
                className="mt-8 border-t max-sm:mt-0 max-sm:border-t-0 lg:px-6"
                rows={cards}
                sizes={sizes}
                perPage={table.state.perPage}
                onPage={(next) => ask({ page: next })}
                onPerPage={(perPage) => ask({}, perPage)}
            />
        </div>
    );
}

// On a phone a card is a row: the title and the date, two lines of the text, then the record and who wrote it.
function Card({ card }: { card: NoteCard }) {
    const t = useStrings();
    const title = card.title || t('resource.cards.untitled');

    return (
        <li data-note={card.id} className={cn(cardLook, 'hover:ring-gray-300 max-sm:active:bg-muted dark:hover:ring-white/20')}>
            {(card.record || card.deleted) && (
                <div className="mb-3 flex min-w-0 items-center gap-2 text-sm font-medium max-sm:col-start-1 max-sm:row-start-3 max-sm:mb-0 max-sm:font-normal max-sm:text-muted-foreground max-sm:[&_[data-record-icon]]:hidden max-sm:[&_img]:hidden">
                    {card.record && <RecordChip name={card.record.name} image={card.record.avatarUrl} icon={card.record.icon} shape={card.record.avatarShape} />}
                    {card.more > 0 && <span className="shrink-0 rounded-md bg-gray-100 px-1.5 text-xs/5 font-medium text-gray-600 dark:bg-white/5 dark:text-gray-300">+{card.more}</span>}
                    {card.deleted && (
                        <span className="ml-auto shrink-0 rounded-md bg-danger-50 px-1.5 text-xs/5 font-medium text-danger-700 ring-1 ring-danger-600/10 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/20">
                            {t('resource.cards.deleted')}
                        </span>
                    )}
                </div>
            )}
            <h3 className={cn('truncate text-base/6 font-medium max-sm:col-start-1 max-sm:row-start-1', card.deleted && 'opacity-60')}>
                <RowLink row={card} form="note" title={title} className="outline-none after:absolute after:inset-0 after:rounded-[inherit] focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset">
                    {title}
                </RowLink>
            </h3>
            <p
                className={cn(
                    'mt-1 line-clamp-4 min-h-0 flex-1 text-sm/6 wrap-anywhere text-gray-600 max-sm:col-span-2 max-sm:row-start-2 max-sm:mt-0 max-sm:line-clamp-2 max-sm:text-sm/5 dark:text-gray-300',
                    card.text ? 'sm:mask-b-from-[calc(100%-1.5rem)] sm:mask-b-to-100%' : 'text-gray-500 dark:text-gray-400',
                    card.deleted && 'opacity-60',
                )}
            >
                {card.text || t('resource.cards.no_content')}
            </p>
            <footer className="mt-3 flex items-center justify-between gap-3 border-t py-3 text-sm max-sm:contents">
                <span className="flex min-w-0 font-medium max-sm:col-start-2 max-sm:row-start-3 max-sm:justify-self-end max-sm:font-normal max-sm:text-muted-foreground max-sm:[&_img]:hidden">
                    <RecordChip name={card.creator.name} image={card.creator.image} />
                </span>
                <time dateTime={card.created.at ?? undefined} className="shrink-0 text-muted-foreground max-sm:col-start-2 max-sm:row-start-1 max-sm:justify-self-end max-sm:leading-6">
                    <span className="max-sm:hidden">{card.created.text}</span>
                    <span className="sm:hidden">{card.created.phone}</span>
                </time>
            </footer>
        </li>
    );
}

function NoNotes({ notes }: { notes: Notes }) {
    const t = useStrings();

    return (
        <Message
            className="border-b"
            icon={<PathIcon d={notes.table.page.icon} className="size-5" />}
            heading={t('ui.empty', { model: t('resource.plural_label') })}
            text={notes.isFiltered ? undefined : t('resource.empty_state.description')}
        >
            {notes.asked.search !== '' && (
                <Button variant="outline" className="max-sm:h-11 lg:hidden" onClick={() => notes.clearSearch()}>
                    {t('phone.clear')}
                </Button>
            )}
        </Message>
    );
}

const SHAPES = [
    { title: 60, lines: [95, 85, 50] },
    { title: 45, lines: [90, 70] },
    { title: 70, lines: [100, 95, 65] },
];

function LoadingCards() {
    return (
        <div aria-hidden="true" className="min-h-0 flex-1 overflow-hidden">
            <div className="sm:hidden">
                <LoadingList rows={12} />
            </div>
            <div className="max-sm:hidden">
                <Skeleton className="mx-5 mt-5 h-3 w-36 lg:mx-7" />
                <ul className={gridLook}>
                    {[...SHAPES, ...SHAPES].map(({ title, lines }, index) => (
                        <li key={index} className={cardLook}>
                            <Skeleton className="mb-3 h-5 w-24" />
                            <Skeleton className="my-1.5 h-3" style={{ width: `${title}%` }} />
                            <div className="mt-1 flex-1">
                                {lines.map((width) => (
                                    <Skeleton key={width} className="my-3 h-3" style={{ width: `${width}%` }} />
                                ))}
                            </div>
                            <div className="mt-3 flex justify-between border-t py-4">
                                <Skeleton className="h-3 w-24" />
                                <Skeleton className="h-3 w-20" />
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
}

const gridLook = 'mt-5 grid grid-cols-[repeat(auto-fill,minmax(min(22rem,100%),1fr))] gap-5 px-4 max-sm:mt-0 max-sm:grid-cols-1 max-sm:gap-0 max-sm:px-0 lg:px-6 xl:grid-cols-[repeat(auto-fill,minmax(22rem,30rem))]';

const cardLook =
    'relative flex h-56 min-w-0 flex-col rounded-2xl bg-background px-9 pt-5 ring-1 ring-gray-200 max-sm:grid max-sm:h-auto max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:gap-x-3 max-sm:rounded-none max-sm:border-b max-sm:px-4 max-sm:py-1.5 max-sm:ring-0 dark:bg-white/5 dark:ring-white/10';
