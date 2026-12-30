import type { Cell, Column, Palettes, RecordListPage } from '../table/types';

export const NO_VALUE = '__none__';

export type BoardColumn = {
    id: string;
    name: string;
    // The color the board draws, and the one that is stored.
    color: string | null;
    swatch: string | null;
    celebrates: boolean;
    shown: boolean;
    collapsed: boolean;
    // Its cards are done, so a phone starts with it folded.
    finished: boolean;
    isNoValue: boolean;
    canDelete: boolean;
};

export type CardAttribute = { key: string; label: string; icon: string; look: Column['kind'] | 'company' | 'contact' | 'assignees' | 'description' | 'checklist' | 'caption' | 'deadline' | 'flag' };
export type CardCell = Cell & { late?: boolean; done?: boolean };
export type PhoneDetail = { text: string; late: boolean };

export type Card = {
    id: string;
    title: string;
    url: string;
    cells: Record<string, CardCell>;
    phone: { details: PhoneDetail[]; end: (PhoneDetail & { label: string | null }) | null };
    canUpdate: boolean;
    canDelete: boolean;
};

export type Lane = { id: string | null; name: string; image: string | null; isPerson: boolean; counts: Record<string, number>; cards: Record<string, string[]> };

// `counts` and `sums` go by column.
export type BoardCards = { cards: Record<string, Card>; lanes: Lane[]; laneTotal: number; counts: Record<string, number>; sums: Record<string, string>; palettes: Palettes };

export type Board = {
    field: string;
    fields: { key: string; label: string; icon: string }[];
    noun: string;
    columns: BoardColumn[];
    canEditColumns: boolean;
    swatches: { value: string; label: string }[];
    newColor: string;
    grouping: string | null;
    groupings: { key: string; label: string; icon: string; empty: string }[];
    columnsCollapsed: boolean;
    cardSize: 'compact' | 'full';
    showLabels: boolean;
    hideEmpty: boolean;
    attributes: CardAttribute[];
    addable: CardAttribute[];
    // Whether the member chose the attributes, so there are defaults to go back to.
    hasOwnAttributes: boolean;
};

export type BoardPage = RecordListPage & { board: Board; cards?: BoardCards };

// Where a card stands. The lane is null on a board without lanes.
export type Spot = { lane: string | null; column: string };
// `after` is the card right above, or null for the top.
export type Move = { card: string; from: Spot; to: Spot; after: string | null };

export const isSameSpot = (one: Spot, other: Spot) => one.lane === other.lane && one.column === other.column;

// The words for a new card.
export const addLabel = (entity: string) => `boards.${entity === 'task' ? 'tasks' : 'opportunities'}.actions.add`;
