import { cn } from 'cn';
import { ChevronDown, ChevronRight, Plus } from 'lucide-react';
import { Fragment, useEffect, useEffectEvent, useRef, useState, type MouseEvent, type PointerEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { swallowDoubleClickTail } from '../../lib/clicks';
import { formatNumber } from '../../lib/number';
import { openForm } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { Face } from '../meetings/Faces';
import { Dot } from '../MoveTo';
import type { Previewed } from '../record/RecordPreview';
import { Card } from './Card';
import { CardMenu } from './CardMenu';
import { ColumnMenu } from './ColumnMenu';
import { NewColumn } from './NewColumn';
import { addLabel, isSameSpot, type BoardColumn, type Card as CardData, type Lane, type Spot } from './types';
import type { BoardState } from './useBoard';
import { useCardDrag, type CardDrag } from './useCardDrag';
import { useColumnDrag } from './useColumnDrag';

const MORE_CARDS = 20;

type Props = { state: BoardState; previewed: string | null; onPreview?: (shown: Previewed) => void; onMove: (card: CardData, from: Spot) => void };

// The columns side by side, each with its cards. With lanes, one row of columns for every company or person.
export function WideBoard({ state, previewed, onPreview, onMove }: Props) {
    const t = useStrings();
    const { board, cards, table } = state;
    const { can } = table.page;
    const root = useRef<HTMLDivElement>(null);
    const [menu, setMenu] = useState<{ id: string; heading: HTMLElement } | null>(null);
    const { drag, start } = useCardDrag((move) => state.move(table.sorts.length > 0 && move.from.column !== move.to.column ? { ...move, after: null } : move));
    const columns = board.columns.filter(({ shown }) => shown);
    const movable = columns.filter(({ isNoValue }) => !isNoValue).map(({ id }) => id);
    const { dragged, order, start: startColumn } = useColumnDrag(movable, state.orderColumns);
    const opened = columns.find(({ id }) => id === menu?.id);

    // Safari stops a finger from scrolling during a drag only when the board already listens for it.
    useEffect(() => {
        const board = root.current;
        const listen = () => undefined;

        board?.addEventListener('touchmove', listen, { passive: false });

        return () => board?.removeEventListener('touchmove', listen);
    }, []);

    const stack = (lane: Lane, column: BoardColumn) => <CardStack state={state} lane={lane} column={column} drag={drag} previewed={previewed} onGrab={start} onPreview={onPreview} onMove={onMove} />;

    // A collapsed column opens while a card is over it.
    const isRail = (column: BoardColumn) => column.collapsed && drag?.to.column !== column.id;
    const isAimed = (lane: string | null, column: BoardColumn) => drag !== null && isSameSpot(drag.to, { lane, column: column.id });

    const placeOf = (column: BoardColumn) => ({
        style: dragged ? { order: order.indexOf(column.id) + 1 } : undefined,
        className: cn('shrink-0', isRail(column) ? 'w-12' : 'w-75', dragged === column.id && 'opacity-40'),
    });

    const collapseEmptyRoom = (column: BoardColumn) => (event: MouseEvent) => {
        if (event.target === event.currentTarget) {
            state.collapse(column.id, true);
        }
    };

    const grab = (column: BoardColumn) => (column.isNoValue ? undefined : startColumn(column.id));

    const heading = (column: BoardColumn) => (
        <ColumnHeading
            state={state}
            column={column}
            isMenuOpen={menu?.id === column.id}
            onMenu={(heading) => setMenu({ id: column.id, heading })}
            onGrab={grab(column)}
        />
    );

    return (
        <div ref={root} data-board="" data-drag-scroll="" scroll-region="" className={cn('min-h-0 flex-1 overflow-auto', !board.grouping && 'overflow-y-hidden')}>
            {board.grouping ? (
                <div className="min-w-max pb-4">
                    <div className="sticky top-0 z-3 flex h-11 items-start gap-3 bg-background px-4 pt-2 lg:px-6">
                        {columns.map((column) => (
                            <div key={column.id} data-column={column.id} {...placeOf(column)}>
                                {isRail(column) ? <Rail state={state} column={column} onGrab={grab(column)} isShort /> : heading(column)}
                            </div>
                        ))}
                        {board.canEditColumns && <NewColumn state={state} isShort />}
                    </div>
                    {cards.lanes.map((lane) => (
                        <LaneRow key={lane.id} lane={lane} emptyName={board.groupings.find(({ key }) => key === board.grouping)?.empty ?? ''}>
                            {columns.map((column) => {
                                const { style, className } = placeOf(column);

                                return (
                                    <div
                                        key={column.id}
                                        data-cell={column.id}
                                        data-lane={lane.id ?? undefined}
                                        style={style}
                                        className={cn(trayLook, 'flex min-h-14 flex-col gap-2.5 rounded-2xl', !isRail(column) && 'p-3', isAimed(lane.id, column) && aimedLook, className)}
                                        onDoubleClick={isRail(column) ? undefined : collapseEmptyRoom(column)}
                                    >
                                        {isRail(column) ? <span className="py-2 text-center text-xs text-muted-foreground tabular-nums">{lane.counts[column.id] || ''}</span> : stack(lane, column)}
                                    </div>
                                );
                            })}
                        </LaneRow>
                    ))}
                    {cards.lanes.length < cards.laneTotal && (
                        <Button variant="outline" className="sticky left-4 mt-4 ml-4 lg:left-6 lg:ml-6" onClick={() => state.seeMoreLanes(cards.lanes.length)}>
                            {t('flowforge.show_more_lanes')}
                        </Button>
                    )}
                </div>
            ) : (
                <div className="flex h-full min-w-max gap-3 px-4 pt-2 pb-4 lg:px-6">
                    {columns.map((column) => {
                        const { style, className } = placeOf(column);

                        return (
                            <section key={column.id} aria-label={column.name} data-column={column.id} data-cell={column.id} style={style} className={cn('flex flex-col', className)}>
                                {isRail(column) ? (
                                    <Rail state={state} column={column} onGrab={grab(column)} />
                                ) : (
                                    <>
                                        {heading(column)}
                                        <div
                                            data-drag-scroll=""
                                            scroll-region=""
                                            className={cn(trayLook, 'relative flex min-h-0 flex-1 flex-col gap-2.5 overflow-x-hidden overflow-y-auto rounded-2xl p-3 [scrollbar-width:thin]', isAimed(null, column) && aimedLook)}
                                            onPointerDown={grab(column)}
                                            onDoubleClick={collapseEmptyRoom(column)}
                                        >
                                            {cards.lanes[0] && stack(cards.lanes[0], column)}
                                            {can.create && <AddCard state={state} column={column} />}
                                        </div>
                                    </>
                                )}
                            </section>
                        );
                    })}
                    {board.canEditColumns && <NewColumn state={state} />}
                </div>
            )}
            {menu && opened && <ColumnMenu key={opened.id} state={state} column={opened} heading={menu.heading} onCollapse={() => state.collapse(opened.id, true)} onClose={() => setMenu(null)} />}
        </div>
    );
}

const trayLook = 'bg-gray-50 transition-colors dark:bg-gray-950/50';
const aimedLook = 'bg-primary-50 ring-1 ring-primary-500 ring-inset dark:bg-primary-500/10';

type HeadingProps = { state: BoardState; column: BoardColumn; isMenuOpen: boolean; onMenu: (heading: HTMLElement) => void; onGrab?: (event: PointerEvent<HTMLElement>) => void };

function ColumnHeading({ state, column, isMenuOpen, onMenu, onGrab }: HeadingProps) {
    const t = useStrings();
    const { table } = state;
    const heading = useRef<HTMLElement>(null);

    return (
        <header ref={heading} className={cn('flex h-9 shrink-0 items-center gap-2 px-3 tablet:h-11', onGrab && 'cursor-grab')} onPointerDown={onGrab}>
            <h2 className="flex min-w-0">
                <button
                    type="button"
                    data-column-handle=""
                    aria-haspopup="dialog"
                    aria-expanded={isMenuOpen}
                    title={column.name}
                    aria-label={t('boards.view_settings.stage_actions', { stage: column.name })}
                    className="-mx-1.5 flex min-w-0 items-center gap-2 rounded-md px-1.5 py-1 text-sm tablet:min-h-11 font-medium outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                    onClick={() => heading.current && onMenu(heading.current)}
                >
                    <Dot color={column.color} isHollow={column.isNoValue} />
                    <span className="truncate">{column.name}</span>
                </button>
            </h2>
            <Count state={state} column={column} />
            {table.page.can.create && (
                <Button
                    variant="ghost"
                    size="icon-sm"
                    aria-label={`${t(addLabel(table.page.entity))}: ${column.name}`}
                    title={t(addLabel(table.page.entity))}
                    className="-mr-1.5 ml-auto text-muted-foreground"
                    onClick={() => createIn(state, column)}
                >
                    <Plus />
                </Button>
            )}
        </header>
    );
}

const Count = ({ state: { cards }, column }: { state: BoardState; column: BoardColumn }) => <span className="shrink-0 text-sm text-gray-600 tabular-nums dark:text-gray-400">{formatNumber(cards.counts[column.id] ?? 0)}</span>;

export const createIn = ({ table, board }: BoardState, column: BoardColumn) =>
    openForm({ entity: table.page.entity, card: { view: table.payload().view, field: board.field, column: column.id, isFixed: true } });

// A collapsed column: its name stands upright, and a click opens it. Over lanes only the dot and the count fit.
function Rail({ state, column, onGrab, isShort = false }: { state: BoardState; column: BoardColumn; onGrab?: (event: PointerEvent<HTMLElement>) => void; isShort?: boolean }) {
    const t = useStrings();
    const label = t('flowforge.expand_column', { column: column.name });

    return (
        <button
            type="button"
            data-column-handle=""
            title={label}
            aria-label={label}
            className={cn(trayLook, 'flex w-full items-center gap-2 outline-none hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-ring dark:hover:bg-white/5', isShort ? 'h-9 justify-center rounded-lg tablet:h-11' : 'mt-2 min-h-0 flex-1 flex-col rounded-2xl py-3')}
            onClick={() => {
                state.collapse(column.id, false);
                swallowDoubleClickTail();
            }}
            onPointerDown={onGrab}
        >
            <Dot color={column.color} isHollow={column.isNoValue} />
            {!isShort && <span className="min-h-0 truncate text-sm font-medium [writing-mode:vertical-rl]">{column.name}</span>}
            <Count state={state} column={column} />
        </button>
    );
}

type StackProps = {
    state: BoardState;
    lane: Lane;
    column: BoardColumn;
    drag: CardDrag | null;
    previewed: string | null;
    onGrab: ReturnType<typeof useCardDrag>['start'];
    onPreview?: (shown: Previewed) => void;
    onMove: (card: CardData, from: Spot) => void;
};

function CardStack({ state, lane, column, drag, previewed, onGrab, onPreview, onMove }: StackProps) {
    const t = useStrings();
    const { board, cards, table } = state;
    const { entity, urls } = table.page;
    // A column that opens has no cards yet: the server sends none for a collapsed one.
    const loaded = lane.cards[column.id];
    const ids = loaded ?? [];
    const spot = { lane: lane.id, column: column.id };
    const left = (lane.counts[column.id] ?? 0) - ids.length;
    const landing = drag && isSameSpot(drag.to, spot) ? drag : null;
    const place = landing && <div aria-hidden="true" className="shrink-0 rounded-xl border-[1.5px] border-dashed border-primary-500 bg-primary-50/50 dark:bg-primary-500/5" style={{ height: landing.height }} />;
    const seeMore = () => state.seeMoreCards(spot, ids.length);

    return (
        <>
            {landing?.after === null && place}
            {ids.map((id, index) => {
                const card = cards.cards[id];

                return (
                    card && (
                        <Fragment key={id}>
                            <Card
                                card={card}
                                board={board}
                                entity={entity}
                                palettes={cards.palettes}
                                hidesAssignees={board.grouping === 'assignee' && !board.hasOwnAttributes && (card.cells.assignees?.records?.length ?? 0) <= 1}
                                isDragged={drag?.card === id && isSameSpot(drag.from, spot)}
                                isPreviewed={previewed === id}
                                menu={<CardMenu card={card} entity={entity} listUrl={urls.list} onMove={card.canUpdate ? () => onMove(card, spot) : undefined} />}
                                onGrab={card.canUpdate ? onGrab(id, spot, ids[index - 1] ?? null) : undefined}
                                onPreview={onPreview && (() => onPreview({ id, position: null }))}
                            />
                            {landing?.after === id && place}
                        </Fragment>
                    )
                );
            })}
            {left > 0 && !loaded && !drag && <LoadingCards />}
            {left > 0 &&
                loaded &&
                (board.grouping ? (
                    <Button variant="ghost" size="sm" className="text-muted-foreground" onClick={seeMore}>
                        {t('flowforge.show_more_cards', { count: Math.min(left, MORE_CARDS) })}
                    </Button>
                ) : (
                    <NearEnd key={ids.length} label={t('flowforge.loading_more_cards')} onReach={seeMore} />
                ))}
        </>
    );
}

// Asks for more once the reader comes close to it.
function NearEnd({ label, onReach }: { label: string; onReach: () => void }) {
    const mark = useRef<HTMLParagraphElement>(null);
    const reach = useEffectEvent(onReach);

    useEffect(() => {
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry?.isIntersecting) {
                    observer.disconnect();
                    reach();
                }
            },
            { root: mark.current?.closest('[data-drag-scroll]'), rootMargin: '400px' },
        );

        if (mark.current) {
            observer.observe(mark.current);
        }

        return () => observer.disconnect();
    }, []);

    return (
        <p ref={mark} className="shrink-0 py-2 text-center text-xs text-muted-foreground">
            {label}
        </p>
    );
}

function AddCard({ state, column }: { state: BoardState; column: BoardColumn }) {
    const t = useStrings();

    return (
        <button
            type="button"
            className="flex shrink-0 items-center justify-center gap-2 rounded-lg border border-dashed border-gray-200 bg-gray-100/70 px-3 py-1.5 tablet:min-h-11 text-sm text-gray-600 outline-none hover:bg-gray-100 focus-visible:ring-2 focus-visible:ring-ring dark:border-white/10 dark:bg-white/5 dark:text-gray-400 dark:hover:bg-white/10"
            onClick={() => createIn(state, column)}
        >
            <Plus className="size-4" />
            {t(addLabel(state.table.page.entity))}
        </button>
    );
}

function LaneRow({ lane, emptyName, children }: { lane: Lane; emptyName: string; children: ReactNode }) {
    const [isOpen, setIsOpen] = useState(true);
    const count = Object.values(lane.counts).reduce((sum, each) => sum + each, 0);
    const Chevron = isOpen ? ChevronDown : ChevronRight;

    return (
        <section aria-label={lane.name || emptyName}>
            <h2 className="sticky left-0 w-fit pt-3 pl-6 lg:pl-8">
                <button type="button" aria-expanded={isOpen} className="flex h-9 items-center gap-2 rounded-md pr-2 tablet:h-11 text-sm font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset" onClick={() => setIsOpen(!isOpen)}>
                    <Chevron className="mx-1 size-4 text-muted-foreground" />
                    {lane.isPerson && lane.image && <Face src={lane.image} className="size-5" />}
                    <span className="max-w-80 truncate">{lane.name || emptyName}</span>
                    <span className="font-normal text-gray-500 tabular-nums dark:text-gray-400">{formatNumber(count)}</span>
                </button>
            </h2>
            {isOpen && <div className="flex gap-3 px-4 lg:px-6">{children}</div>}
        </section>
    );
}

const block = 'h-24 shrink-0 animate-pulse rounded-xl bg-gray-100 dark:bg-white/5';

const LoadingCards = () => (
    <>
        <div className={block} />
        <div className={block} />
    </>
);
