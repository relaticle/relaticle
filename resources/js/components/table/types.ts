import type { Change } from '../../lib/ask';
import type { FormEntity } from '../../lib/record-form';

export type Direction = 'asc' | 'desc';
export type Sort = { column: string; direction: Direction };

export type Column = {
    name: string;
    label: string;
    original: string;
    icon: string;
    kind: 'title' | 'member' | 'text' | 'amount' | 'date' | 'date_time' | 'ago' | 'checkbox' | 'badges' | 'links' | 'rich_text' | 'color' | 'records' | 'linked' | 'progress';
    sortable: boolean;
    hideable: boolean;
    shown: boolean;
    width: number;
    attribute: string | null;
    enriched: string | null;
    autofill: string | null;
    settings: string | null;
    run: string | null;
};

export type Option = { id: string; label: string; color?: string | null; image?: string | null; icon?: string | null; circular?: boolean };
export type Condition = { value: string; label: string; takesValue: boolean; shape: 'none' | 'text' | 'list' | 'period' | 'unit' };
export type Field = { key: string; label: string; icon: string; kind: string; options: Option[]; conditions: Condition[] };
export type Period = { amount?: number | string; unit: string };
export type RuleValue = string | number | string[] | Period | null;
export type Rule = { field: string; condition: string; value?: RuleValue; display?: string; labels?: Option[] };
export type PeriodUnit = { value: string; label: string; singular: string; thisPeriod: string; max: number };
export type DeletedMode = 'included' | 'only' | null;

export type TableState = {
    columns: Column[];
    sort: string | null;
    rules: Rule[];
    deleted: DeletedMode;
    // A group and its direction, like `status_group:desc`.
    grouping: string | null;
    perPage: number;
    widths: Record<string, number>;
    labels: Record<string, string>;
    pinned: string[];
};

export type LinkValue = { href: string; label: string; title: string; copy: string; external: boolean };
export type RecordValue = { id: string; name: string; avatarUrl: string | null; avatarShape: string; icon: string | null; url: string | null; provenance: string | null };

export type Cell = {
    text?: string;
    title?: string;
    image?: string;
    checked?: boolean;
    badges?: { label: string; color: string | null }[];
    links?: LinkValue[];
    records?: RecordValue[];
    more?: number;
    color?: string;
    steps?: { id: string; label: string; color: string | null; current: boolean }[];
    phone?: string;
    marks?: Record<string, string>;
    pending?: string;
};

export const textOf = (cell: Cell = {}) => cell.text ?? cell.badges?.map((badge) => badge.label).join(', ') ?? cell.records?.[0]?.name ?? cell.links?.[0]?.label;

export type Row = { id: string; url: string; deleted: boolean; cells: Record<string, Cell> };
export type Palettes = Record<string, Record<string, string>>;
// `groups` names the group of every row, and `ticks` the tasks that are done or late.
export type Rows = { data: Row[]; groups: string[] | null; ticks: { done: string[]; late: string[] } | null; palettes: Palettes; total: number; results: string; overview: string; page: number; lastPage: number; pages: string[] };
export type BulkAction = { name: 'massSend' | 'autofillSelected' | 'export' | Change; label: string; question?: { title: string; submit: string } };
export type AttributeType = { type: string; label: string; icon: string; hasOptions: boolean; isLink: boolean };
export type Layout = 'list' | 'board' | 'cards';
// `created` is null for the views every member has.
export type ViewEntry = { key: string; label: string; created: string | null; layout: Layout; url: string };

export type Group = { key: string; label: string; icon: string };

export type RecordListPage = {
    entity: FormEntity;
    // Whether a row opens the form of its record. Every other record has a page of its own.
    opensInForm: boolean;
    table: TableState;
    fields: Field[];
    groups: Group[];
    views: { active: string; hasBoard: boolean; entries: ViewEntry[] };
    // A board and the cards of the notes have none.
    rows?: Rows;
    limits: { width: { min: number; max: number }; label: number; perPage: number[]; attributeName: number; attributeOptions: number };
    periodUnits: PeriodUnit[];
    icon: string;
    // Null when a record shows no picture beside its name.
    shape: string | null;
    viewerId: string;
    can: { create: boolean; update: boolean; import: boolean; export: boolean; manageAttributes: boolean };
    bulk: BulkAction[];
    attributeTypes: AttributeType[];
    attributeTargets: Record<string, string>;
    urls: { list: string; import: string; editAttribute: string; sortHelp: string; back: string | null };
    // What an export holds. Without it the export follows the address of the page.
    exportQuery?: string;
};

export const parseSorts = (sort: string | null): Sort[] =>
    (sort ?? '')
        .split(',')
        .filter(Boolean)
        .map((part) => {
            const at = part.lastIndexOf(':');

            return { column: part.slice(0, at), direction: part.slice(at + 1) as Direction };
        });

export const formatSorts = (sorts: Sort[]): string | null => sorts.map((sort) => `${sort.column}:${sort.direction}`).join(',') || null;
