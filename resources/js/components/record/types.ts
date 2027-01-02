import type { Tone } from '../ToneBadge';
import type { FormRequest } from '../../lib/record-form';
import type { Cell, Column, Palettes, Row, Rows } from '../table/types';

export type DetailCell = Omit<Cell, 'badges'> & {
    html?: string;
    placeholder?: string;
    badges?: { label: string; color: string | null; tone?: Tone }[];
};

export type Detail = { name: string; label: string; icon: string; kind: Column['kind']; cell: DetailCell } & {
    // The field its editor changes. A detail without one is only read.
    field?: string;
    isLocked?: boolean;
    // What the member sees, for a value that is saved without an editor.
    seen?: string;
};
export type Due = { label: string; tone: string };
export type Person = { name: string; image: string | null };
export type NextTask = { id: string; title: string; due: Due | null; assignee: string | null; canTick: boolean };

export type RelatedItem = {
    title: string;
    snippet: string | null;
    icon: string;
    author: Person | null;
    assignee: Person | null;
    due: Due | null;
    time: string | null;
    url?: string;
    open: Required<Pick<FormRequest, 'entity' | 'record'>> | null;
};

export type RelatedSection = {
    label: string;
    count: string;
    class: string;
    items: RelatedItem[];
    empty?: string | null;
    emptyIcon: string | null;
    viewAll?: string | null;
    create: FormRequest['entity'] | null;
    createLabel?: string;
};

export type RelatedChange = 'attach' | 'detach' | 'delete';
export type RelatedColumn = Pick<Column, 'name' | 'label' | 'kind' | 'sortable'>;
export type RelatedTableInfo = {
    entity: Exclude<FormRequest['entity'], 'company' | 'opportunity'>;
    columns: RelatedColumn[];
    can: { create: boolean; attach: boolean; detach: boolean; detachSelected: boolean; deleteSelected: boolean };
    words: { create: string; attach: string; detachSelected: string; deleteSelected: string; empty: string; emptyHint: string };
};
export type RelatedRow = Row & { title: string; can: { update: boolean; delete: boolean } };
export type RelatedRows = Omit<Rows, 'data' | 'groups'> & { data: RelatedRow[] };

export type ActivityChange = { label: string; old: string; new: string; full: { old: string; new: string } | null };
export type ActivityEntry = {
    id: string;
    icon: string;
    title: string;
    text: string | null;
    changed: string | null;
    notes: string[];
    changes: ActivityChange[];
    badge: { text: string; tone: Tone } | null;
    isEvent: boolean;
    at: { iso: string; full: string; ago: string };
};

export type RecordTab = { key: string; name: string; label: string; icon: string; badge: string | null; table: RelatedTableInfo | null };

export type RecordPage = {
    record: { id: string; entity: FormRequest['entity']; name: string; kind: string; image: string | null; shape: string; deleted: boolean; url: string; phoneLine: string | null; call: string | null };
    can: { update: boolean; delete: boolean; restore: boolean; createNote: boolean; createTask: boolean; linkMeetings: boolean; autofill: boolean };
    // Why the member may only read this record.
    lock: string | null;
    compose: { settingsUrl: string | null } | null;
    favorite: { isStarred: boolean; folder: string | null; folders: { id: string; name: string }[] };
    details: { fields: Detail[]; palettes: Palettes };
    highlights: (string | Detail)[];
    recordInfo: Detail[];
    nextTask: NextTask | null;
    tabs: RecordTab[];
    lateBadges?: Record<string, string | null>;
    activity?: ActivityEntry[];
    related?: RelatedSection[];
    communication?: Detail[];
    hasEmail: boolean;
    assistant: string;
    icon: string;
    urls: { list: string };
};
