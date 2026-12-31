import type { RecordValue, Rows } from '../table/types';

export type NoteCard = {
    id: string;
    url: string;
    title: string | null;
    text: string;
    deleted: boolean;
    record: RecordValue | null;
    // How many linked records the card does not name.
    more: number;
    creator: { name: string; image: string | null };
    created: { at: string | null; text: string; phone: string };
    period: string;
};

// `counts` says how many notes each period holds on every page together.
export type NotePage = Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: NoteCard[]; counts: Record<string, number> };
