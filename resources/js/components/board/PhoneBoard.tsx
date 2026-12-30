import { cn } from 'cn';
import { Check, ChevronDown, Ellipsis, EllipsisVertical, Plus, SquarePen, Trash } from 'lucide-react';
import { useEffect, useId, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuGroup, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { openForm, type FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { Face } from '../meetings/Faces';
import { Dot } from '../MoveTo';
import { LoadingList } from '../record/listing';
import { SheetBar } from '../SheetBar';
import { RowLink } from '../table/RowLink';
import { useDeleteCard } from './CardMenu';
import { ColumnMenu } from './ColumnMenu';
import type { useFolds } from './folds';
import { NAME_LIMIT } from './NewColumn';
import type { BoardColumn, Card, Lane, Spot } from './types';
import type { BoardState } from './useBoard';
import { createIn } from './WideBoard';

const ROWS_AT_FIRST = 5;
const CUT_FROM = 6;

type Row = { card: Card; column: BoardColumn; spot: Spot };
type Part = { key: string; name: string; column?: BoardColumn; lane?: Lane; total: number; sum?: string; rows: Row[]; startsFolded: boolean; unloaded: string[]; short: { spot: Spot; shown: number }[] };

const count = (values: Record<string, number>) => Object.values(values).reduce((sum, each) => sum + each, 0);

// The parts of the list: one for every column, or one for every lane when the board has lanes.
export const partsOf = ({ board, cards }: BoardState): Part[] => {
    if (!cards) {
        return [];
    }

    const columns = board.columns.filter(({ shown }) => shown);
    const unloaded = (lane: Lane) => columns.filter(({ id }) => (lane.counts[id] ?? 0) > 0 && lane.cards[id] === undefined).map(({ id }) => id);
    const rows = (lane: Lane, column: BoardColumn): Row[] => (lane.cards[column.id] ?? []).flatMap((id) => (cards.cards[id] ? [{ card: cards.cards[id], column, spot: { lane: lane.id, column: column.id } }] : []));
    const short = (lane: Lane, column: BoardColumn) => {
        const shown = lane.cards[column.id]?.length;

        return shown !== undefined && shown < (lane.counts[column.id] ?? 0) ? [{ spot: { lane: lane.id, column: column.id }, shown }] : [];
    };

    if (board.grouping) {
        const empty = board.groupings.find(({ key }) => key === board.grouping)?.empty ?? '';

        return cards.lanes.map((lane) => ({
            key: `lane:${lane.id}`,
            name: lane.name || empty,
            lane,
            total: count(lane.counts),
            rows: columns.flatMap((column) => rows(lane, column)),
            startsFolded: false,
            unloaded: unloaded(lane),
            short: columns.flatMap((column) => short(lane, column)),
        }));
    }

    const [lane] = cards.lanes;

    return lane
        ? columns.map((column) => ({
              key: column.id,
              name: column.name,
              column,
              total: cards.counts[column.id] ?? 0,
              sum: cards.sums[column.id],
              rows: rows(lane, column),
              startsFolded: column.finished || column.collapsed,
              unloaded: unloaded(lane).filter((id) => id === column.id),
              short: short(lane, column),
          }))
        : [];
};

type Props = { state: BoardState; folds: ReturnType<typeof useFolds> };

// The board on a phone: every stage in one list, under a heading that stays while its rows scroll by.
export function PhoneBoard({ state, folds }: Props) {
    const t = useStrings();
    const { board, cards, table } = state;
    const [shownWhole, setShownWhole] = useState<string[]>([]);
    const [menu, setMenu] = useState<{ id: string; heading: HTMLElement } | null>(null);
    const parts = partsOf(state);
    const opened = board.columns.find(({ id }) => id === menu?.id);
    const load = (columns: string[]) => columns.forEach(state.unfold);
    const isLoaded = cards !== undefined;

    // A stage this phone keeps open can arrive without its cards.
    useEffect(() => {
        load(parts.filter(({ key, startsFolded, column }) => column && folds.isOpen(key, startsFolded)).flatMap(({ unloaded }) => unloaded));
    }, [isLoaded]);

    if (!cards) {
        return table.failed ? null : <LoadingList rows={12} />;
    }

    const move = ({ card, spot }: Row, column: BoardColumn) => {
        folds.set([column.id], true);
        state.unfold(column.id);
        state.sendTo(card.id, spot, column);
    };

    return (
        <div className={cn('pb-4 transition-opacity duration-150', table.busy && 'opacity-50 delay-300')}>
            {parts.map((part) => {
                const isOpen = folds.isOpen(part.key, part.startsFolded);
                const isWhole = shownWhole.includes(part.key);
                const isCut = part.total > CUT_FROM && !isWhole;

                return (
                    <section key={part.key} aria-label={part.name}>
                        <PartHeading
                            part={part}
                            isOpen={isOpen}
                            onToggle={() => {
                                folds.set([part.key], !isOpen);

                                if (!isOpen && part.column) {
                                    load(part.unloaded);
                                }
                            }}
                            onMenu={(heading) => part.column && setMenu({ id: part.column.id, heading })}
                        />
                        {isOpen && part.total > 0 && (
                            <>
                                <ul>
                                    {(isCut ? part.rows.slice(0, ROWS_AT_FIRST) : part.rows).map((row) => (
                                        <CardRow
                                            key={`${row.spot.column}-${row.card.id}`}
                                            row={row}
                                            entity={table.page.entity}
                                            listUrl={table.page.urls.list}
                                            isCompact={board.cardSize === 'compact'}
                                            namesColumn={part.lane !== undefined}
                                            columns={board.columns.filter(({ shown }) => shown)}
                                            onMove={(column) => move(row, column)}
                                        />
                                    ))}
                                </ul>
                                {!isWhole && (isCut || part.unloaded.length > 0) && (
                                    <More
                                        label={t('boards.phone.show_all', { count: part.total.toLocaleString() })}
                                        onClick={() => {
                                            setShownWhole([...shownWhole, part.key]);
                                            load(part.unloaded);
                                        }}
                                    />
                                )}
                                {!isCut && part.short.length > 0 && <More label={t('boards.phone.more')} onClick={() => part.short.forEach(({ spot, shown }) => state.seeMoreCards(spot, shown))} />}
                            </>
                        )}
                    </section>
                );
            })}
            {cards.lanes.length < cards.laneTotal && <More label={t('boards.phone.more_lanes')} onClick={() => state.seeMoreLanes(cards.lanes.length)} />}
            {!board.grouping && board.canEditColumns && <NewStage state={state} />}
            {menu && opened && <ColumnMenu key={opened.id} state={state} column={opened} heading={menu.heading} onAdd={table.page.can.create ? () => createIn(state, opened) : undefined} onClose={() => setMenu(null)} />}
        </div>
    );
}

const More = ({ label, onClick }: { label: string; onClick: () => void }) => (
    <button type="button" className="flex h-12 w-full items-center border-b border-(--border-subtle) px-4 text-sm font-medium text-primary-600 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-muted dark:text-primary-400" onClick={onClick}>
        {label}
    </button>
);

// One row under the list, with its button there once it has a name.
function NewStage({ state }: { state: BoardState }) {
    const t = useStrings();
    const id = useId();
    const { noun, newColor } = state.board;
    const [name, setName] = useState('');
    const [error, setError] = useState<string | null>(null);

    const add = (event: FormEvent) => {
        event.preventDefault();
        state.send('post', 'columns', { name, color: newColor }, { onDone: () => setName(''), onRefused: setError });
    };

    return (
        <>
            <form className="flex h-12 items-center gap-2 pr-2 pl-4 text-gray-500 dark:text-gray-400" onSubmit={add}>
                <Plus className="size-5 shrink-0" />
                <input
                    value={name}
                    required
                    maxLength={NAME_LIMIT}
                    autoComplete="off"
                    enterKeyHint="done"
                    placeholder={t('boards.stage_menu.add', { noun })}
                    aria-label={t('boards.stage_menu.add_placeholder', { noun })}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? id : undefined}
                    className="h-11 min-w-0 flex-1 bg-transparent text-base text-foreground outline-none placeholder:text-gray-500 dark:placeholder:text-gray-400"
                    onChange={(event) => {
                        setName(event.target.value);
                        setError(null);
                    }}
                />
                {name.trim() !== '' && (
                    <Button type="submit" variant="ghost" className="h-11 text-base text-primary-600 dark:text-primary-400">
                        {t('boards.phone.add')}
                    </Button>
                )}
            </form>
            {error && (
                <p id={id} role="alert" className="px-4 text-sm text-destructive">
                    {error}
                </p>
            )}
        </>
    );
}

function PartHeading({ part: { name, column, lane, total, sum }, isOpen, onToggle, onMenu }: { part: Part; isOpen: boolean; onToggle: () => void; onMenu: (heading: HTMLElement) => void }) {
    const t = useStrings();

    return (
        <div className="phone-under-bar z-2 flex h-[calc(2.75rem+1px)] items-center border-b border-(--border-subtle) bg-gray-50 pr-1 dark:bg-gray-900">
            <h2 className="h-full min-w-0 flex-1">
                <button type="button" aria-expanded={isOpen} disabled={total === 0} className="flex size-full items-center gap-2 pl-4 text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset" onClick={onToggle}>
                    {column && <Dot color={column.color} />}
                    {lane?.isPerson && lane.image && <Face src={lane.image} className="size-5" />}
                    <span className="min-w-0 truncate font-semibold">{name}</span>
                    <span className="shrink-0 text-gray-500 tabular-nums dark:text-gray-400">{total.toLocaleString()}</span>
                    {total > 0 && <ChevronDown className={cn('size-4 shrink-0 text-gray-400 transition-transform motion-reduce:transition-none dark:text-gray-500', !isOpen && '-rotate-90')} />}
                    {sum && <span className={cn('ml-auto shrink-0 px-2 text-gray-600 tabular-nums dark:text-gray-300', !column && 'pr-3')}>{sum}</span>}
                </button>
            </h2>
            {column && (
                <Button variant="ghost" aria-haspopup="dialog" aria-label={t('boards.view_settings.stage_actions', { stage: name })} className={moreLook} onClick={(event) => onMenu(event.currentTarget)}>
                    <Ellipsis className="size-5" />
                </Button>
            )}
        </div>
    );
}

const moreLook = 'size-11 shrink-0 text-gray-500 dark:text-gray-400';
const lateLook = 'text-danger-600 dark:text-danger-400';

type RowProps = { row: Row; entity: FormEntity; listUrl: string; isCompact: boolean; namesColumn: boolean; columns: BoardColumn[]; onMove: (column: BoardColumn) => void };

function CardRow({ row: { card, column }, entity, listUrl, isCompact, namesColumn, columns, onMove }: RowProps) {
    const { details, end } = card.phone;

    return (
        <li className={cn("relative flex items-center pr-1 after:absolute after:right-0 after:bottom-0 after:left-4 after:h-px after:bg-(--border-subtle) after:content-['']", isCompact ? 'min-h-12' : 'min-h-16')}>
            <RowLink
                row={card}
                form={entity === 'task' ? entity : undefined}
                className={cn('grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] content-center items-center gap-x-3 py-2.5 pr-2 pl-4 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-muted', isCompact ? 'min-h-12' : 'min-h-16')}
            >
                <span className="col-start-1 truncate text-base/6 font-medium">{card.title}</span>
                {(namesColumn || details.length > 0) && (
                    <span className="col-start-1 truncate text-sm/5 text-muted-foreground [&>span+span]:before:mx-1.5 [&>span+span]:before:content-['·']">
                        {namesColumn && (
                            <span>
                                <Dot color={column.color} className="mr-1.5 inline-block align-middle" />
                                {column.name}
                            </span>
                        )}
                        {details.map(({ text, late }) => (
                            <span key={text} className={late ? lateLook : undefined}>
                                {text}
                            </span>
                        ))}
                    </span>
                )}
                {end && (
                    <span className={cn('col-start-2 row-span-2 row-start-1 text-sm text-gray-600 tabular-nums dark:text-gray-300', end.late && lateLook)}>
                        {end.label && <span className="sr-only">{end.label}</span>}
                        <span aria-hidden={end.label ? true : undefined}>{end.text}</span>
                    </span>
                )}
            </RowLink>
            {(card.canUpdate || card.canDelete) && <RowSheet card={card} column={column} entity={entity} listUrl={listUrl} columns={columns} onMove={onMove} />}
        </li>
    );
}

function RowSheet({ card, column, entity, listUrl, columns, onMove }: { card: Card; column: BoardColumn } & Pick<RowProps, 'entity' | 'listUrl' | 'columns' | 'onMove'>) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const deleteCard = useDeleteCard(listUrl);
    const label = t('boards.phone.row_actions', { name: card.title });

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" aria-label={label} className={moreLook} />}>
                <EllipsisVertical className="size-5" />
            </DropdownMenuTrigger>
            <DropdownMenuContent aria-label={label} heading={<SheetBar title={card.title} onClose={() => setIsOpen(false)} />}>
                {card.canUpdate && (
                    <>
                        <DropdownMenuGroup>
                            <DropdownMenuLabel className="px-3 text-sm font-normal">{t('move_to.label')}</DropdownMenuLabel>
                            {columns.map((place) => (
                                <DropdownMenuItem key={place.id} disabled={place.id === column.id} className="data-disabled:opacity-100" onClick={() => onMove(place)}>
                                    <Dot color={place.color} className="mr-1" />
                                    <span className="min-w-0 truncate">{place.name}</span>
                                    {place.id === column.id && <Check className="ml-auto text-primary-600! dark:text-primary-400!" />}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => openForm({ entity, record: card.id })}>
                            <SquarePen />
                            {t('card.edit')}
                        </DropdownMenuItem>
                    </>
                )}
                {card.canDelete && (
                    <DropdownMenuItem variant="destructive" onClick={() => deleteCard(card)}>
                        <Trash />
                        {t('ui.delete')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
