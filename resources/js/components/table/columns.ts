import type { Column, TableState } from './types';

type Arrangement = Pick<TableState, 'columns' | 'pinned'>;

export const MIN_WIDTH = 120;
export const MAX_WIDTH = 1000;
export const LABEL_MAX_LENGTH = 60;

export const columnId = (name: string) =>
    name
        .replace(/([a-z])([A-Z])/g, '$1-$2')
        .replace(/_/g, '-')
        .toLowerCase();

export const headerSelector = (name: string) => `th[data-resizable-column-id="${CSS.escape(columnId(name))}"] [data-column-menu-trigger]`;

const pinnedFirst = ({ columns, pinned }: Arrangement): Arrangement => {
    const isPinned = (column: Column) => column.shown && pinned.includes(column.name);

    return { columns: [...columns.filter(isPinned), ...columns.filter((column) => !isPinned(column))], pinned: pinned.filter((name) => columns.some((column) => column.name === name && column.shown)) };
};

/** Puts a column before another one, or after the last shown column when there is none. */
export const moveColumn = ({ columns, pinned }: Arrangement, name: string, before: string | null): Arrangement => {
    const moved = columns.find((column) => column.name === name);
    const others = columns.filter((column) => column.name !== name);

    if (!moved || pinned.includes(name)) {
        return { columns, pinned };
    }

    const at = before === null ? others.findLastIndex((column) => column.shown) + 1 : others.findIndex((column) => column.name === before);

    return pinnedFirst({ columns: [...others.slice(0, at), moved, ...others.slice(at)], pinned });
};

export const pinColumn = ({ columns, pinned }: Arrangement, name: string): Arrangement => pinnedFirst({ columns, pinned: [...pinned, name] });

export const unpinColumn = ({ columns, pinned }: Arrangement, name: string): Arrangement => pinnedFirst({ columns, pinned: pinned.filter((other) => other !== name) });

export const hideColumn = ({ columns, pinned }: Arrangement, name: string): Arrangement =>
    pinnedFirst({ columns: columns.map((column) => (column.name === name ? { ...column, shown: false } : column)), pinned: pinned.filter((other) => other !== name) });

export const showColumn = ({ columns, pinned }: Arrangement, name: string): Arrangement => ({
    columns: [...columns.filter((column) => column.name !== name), ...columns.filter((column) => column.name === name).map((column) => ({ ...column, shown: true }))],
    pinned,
});

export const labelColumn = ({ columns, labels }: Pick<TableState, 'columns' | 'labels'>, name: string, label: string): Pick<TableState, 'columns' | 'labels'> => {
    const { [name]: _dropped, ...others } = labels;
    const original = columns.find((column) => column.name === name)?.original ?? '';
    const next = label.trim() === '' || label.trim() === original ? original : label.trim();

    return {
        columns: columns.map((column) => (column.name === name ? { ...column, label: next } : column)),
        labels: next === original ? others : { ...others, [name]: next },
    };
};

/** Where a column can go. The pinned ones keep their places. */
export const moveTargets = (shown: Column[], pinned: string[], name: string) => {
    const at = shown.findIndex((column) => column.name === name);
    const left = shown[at - 1];
    const right = shown[at + 1];
    const isFree = (column?: Column) => column !== undefined && !pinned.includes(column.name);

    return {
        isMovable: isFree(shown[at]),
        left: isFree(shown[at]) && isFree(left) && left ? { before: left.name } : null,
        right: isFree(shown[at]) && isFree(right) ? { before: shown[at + 2]?.name ?? null } : null,
        neighbour: (left ?? right)?.name ?? null,
    };
};
