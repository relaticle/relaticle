import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useStrings } from '../../lib/strings';
import { showToast } from '../../lib/toast';
import { BOARD, useRecordTable } from '../table/useRecordTable';
import { celebrate } from './confetti';
import { withMove } from './moves';
import type { Board, BoardCards, BoardColumn, BoardPage, Move, Spot } from './types';

const MORE_CARDS = 20;
const MORE_LANES = 10;

type Shown = { board: Board; cards?: BoardCards };
// What a change makes of the board until the server has answered it.
type Pending = { id: number; change: (shown: Shown) => Shown };
type Options = { change?: Pending['change']; onDone?: () => void; onRefused?: (reason: string) => void };
type Method = 'post' | 'put' | 'delete';

export type BoardState = ReturnType<typeof useBoard>;

const setColumn =
    (id: string, patch: Partial<BoardColumn>): Pending['change'] =>
    ({ board, cards }) => ({ cards, board: { ...board, columns: board.columns.map((column) => (column.id === id ? { ...column, ...patch } : column)) } });

export function useBoard() {
    const t = useStrings();
    // How many cards and lanes the member has opened. The answer to every change holds as many.
    const reach = useRef({ cards: {} as Record<string, number>, lanes: MORE_LANES, unfolded: [] as string[] });
    const table = useRecordTable(BOARD, () => ({ 'X-Board-Reach': JSON.stringify(reach.current) }));
    const page = usePage<BoardPage>().props;
    const [pending, setPending] = useState<Pending[]>([]);
    const nextId = useRef(0);
    const { board, cards } = pending.reduce<Shown>((shown, { change }) => change(shown), { board: page.board, cards: page.cards });

    const refuse = (reason: string) => showToast({ status: 'danger', title: reason });

    const send = (method: Method, path: string, body: object, { change, onDone, onRefused = refuse }: Options = {}) => {
        const id = nextId.current++;

        if (change) {
            setPending((changes) => [...changes, { id, change }]);
        }

        table.write((visit) =>
            router.visit(`${page.urls.list}/board/${path}`, {
                ...visit,
                method,
                data: { ...table.payload(), ...body },
                onSuccess: onDone,
                onError: (errors) => onRefused(Object.values(errors)[0] ?? ''),
                onFinish: () => {
                    setPending((changes) => changes.filter((other) => other.id !== id));
                    visit.onFinish();
                },
            }),
        );
    };

    const move = (asked: Move, { onDone, isAtBottom = false }: { onDone?: () => void; isAtBottom?: boolean } = {}) => {
        const { card, from, to, after } = asked;
        const column = board.columns.find(({ id }) => id === to.column);

        send(
            'put',
            `cards/${card}`,
            { column: to.column, after, atBottom: isAtBottom, fromLane: from.lane, toLane: to.lane },
            {
                change: (shown) => (shown.cards ? { ...shown, cards: withMove(shown.cards, asked) } : shown),
                onDone: () => {
                    if (column?.celebrates && from.column !== to.column) {
                        celebrate(column.color);
                    }

                    onDone?.();
                },
            },
        );
    };

    // A card sent from a menu lands under the others, unless a sort says where it stands. Undo puts it back in its place.
    const sendTo = (card: string, from: Spot, column: BoardColumn) => {
        const to = { lane: from.lane, column: column.id };
        const isSorted = table.sorts.length > 0;
        const held = cards?.lanes.find(({ id }) => id === from.lane)?.cards ?? {};
        const left = held[from.column] ?? [];
        const above = isSorted ? null : (left[left.indexOf(card) - 1] ?? null);
        const last = isSorted ? null : (held[to.column]?.at(-1) ?? null);

        move(
            { card, from, to, after: last },
            {
                isAtBottom: !isSorted,
                onDone: () =>
                    showToast({
                        status: 'success',
                        title: t('move_to.moved', { column: column.name }),
                        action: { label: t('boards.view_settings.undo'), run: () => move({ card, from: to, to: from, after: above }) },
                    }),
            },
        );
    };

    const setAttributes = (keys: string[] | null, onDone?: () => void) =>
        send('put', 'attributes', { attributes: keys }, {
            change: ({ board: now, cards: same }) => {
                const known = [...now.attributes, ...now.addable];

                return {
                    cards: same,
                    board: keys === null ? now : { ...now, attributes: keys.flatMap((key) => known.find((one) => one.key === key) ?? []), addable: known.filter((one) => !keys.includes(one.key)) },
                };
            },
            onDone,
        });

    return {
        table,
        board,
        cards,
        send,
        move,
        sendTo,
        setAttributes,
        set: (settings: Partial<Pick<Board, 'cardSize' | 'showLabels' | 'hideEmpty'>>) => send('put', 'settings', settings, { change: ({ board: now, cards: same }) => ({ cards: same, board: { ...now, ...settings } }) }),
        setField: (field: string, onDone?: () => void) => send('put', 'field', { field }, { onDone }),
        collapseAll: (collapsed: boolean) =>
            send('put', 'collapsed', { collapsed }, {
                change: ({ board: now, cards: same }) => ({ cards: same, board: { ...now, columnsCollapsed: collapsed, columns: now.columns.map((column) => ({ ...column, collapsed })) } }),
            }),
        collapse: (id: string, collapsed: boolean) => send('put', `columns/${id}/collapsed`, { collapsed }, { change: setColumn(id, { collapsed }) }),
        show: (id: string, shown: boolean) => send('put', `columns/${id}/shown`, { shown }, { change: setColumn(id, { shown }) }),
        // Columns that are not named keep their place.
        orderColumns: (order: string[]) =>
            send('put', 'columns/order', { order }, {
                change: ({ board: now, cards: same }) => {
                    const left = order.flatMap((id) => now.columns.find((column) => column.id === id) ?? []);

                    return { cards: same, board: { ...now, columns: now.columns.map((column) => (order.includes(column.id) ? (left.shift() ?? column) : column)) } };
                },
                onRefused: () => refuse(t('boards.stage_order_failed')),
            }),
        changeColumn: (id: string, change: { name?: string; was?: string; color?: string; celebrate?: boolean }, onRefused?: (reason: string) => void) =>
            send('put', `columns/${id}`, change, {
                change: setColumn(id, { ...(change.name && { name: change.name }), ...(change.color && { color: change.color, swatch: change.color }), ...(change.celebrate !== undefined && { celebrates: change.celebrate }) }),
                onRefused,
            }),
        seeMoreCards: ({ lane, column }: Spot, shown: number) => {
            reach.current.cards[`${lane ?? ''}|${column}`] = shown + MORE_CARDS;
            table.read();
        },
        seeMoreLanes: (shown: number) => {
            reach.current.lanes = shown + MORE_LANES;
            table.read();
        },
        unfold: (column: string) => {
            if (!reach.current.unfolded.includes(column)) {
                reach.current.unfolded.push(column);
                table.read();
            }
        },
    };
}
