import type { BoardCards, Lane, Move } from './types';

const changed = (counts: Record<string, number>, column: string, by: number) => ({ ...counts, [column]: (counts[column] ?? 0) + by });

const take = (lane: Lane, column: string, card: string): Lane => ({
    ...lane,
    cards: { ...lane.cards, [column]: (lane.cards[column] ?? []).filter((id) => id !== card) },
    counts: changed(lane.counts, column, -1),
});

// A person's lane can hold the card already, because a task may have several people.
const put = (lane: Lane, column: string, card: string, after: string | null): Lane => {
    const held = lane.cards[column] ?? [];
    const ids = held.filter((id) => id !== card);
    const at = after === null ? 0 : ids.indexOf(after) + 1;

    return { ...lane, cards: { ...lane.cards, [column]: [...ids.slice(0, at), card, ...ids.slice(at)] }, counts: changed(lane.counts, column, held.length === ids.length ? 1 : 0) };
};

// The cards as they stand once the server has accepted the move. Its answer arrives before the move is
// taken off the screen, so a card that has left its place already stays where the answer puts it.
export const withMove = (cards: BoardCards, { card, from, to, after }: Move): BoardCards => {
    if (!cards.lanes.some((lane) => lane.id === from.lane && lane.cards[from.column]?.includes(card))) {
        return cards;
    }

    return {
        ...cards,
        counts: changed(changed(cards.counts, from.column, -1), to.column, 1),
        lanes: cards.lanes.map((lane) => {
            const left = lane.id === from.lane ? take(lane, from.column, card) : lane;

            return lane.id === to.lane ? put(left, to.column, card, after) : left;
        }),
    };
};
