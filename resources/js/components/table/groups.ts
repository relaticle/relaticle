import type { Direction, Rows, TableState } from './types';

export const groupOf = ({ grouping }: Pick<TableState, 'grouping'>): { key: string; direction: Direction } | null => {
    const [key, direction] = (grouping ?? '').split(':');

    return key ? { key, direction: direction === 'desc' ? 'desc' : 'asc' } : null;
};

// The rows of the same group. They stand together, so its name is enough to find them.
export const rowsOf = ({ data, groups }: Pick<Rows, 'data' | 'groups'>, heading: string) => data.filter((_, index) => groups?.[index] === heading).map((row) => row.id);

// The heading that stands above a row, when the row starts a group.
export const headingOf = ({ groups }: Pick<Rows, 'groups'>, index: number) => (groups && groups[index] !== groups[index - 1] ? groups[index] : undefined);
