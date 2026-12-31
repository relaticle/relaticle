export type Step = 'upload' | 'mapping' | 'review' | 'preview';

export type FoundFile = { id: string; name: string; kind: string; columnCount: number; rowCount: string; columns: string[]; more: string | null; url: string };

export type Matcher = { key: string; label: string; description: string; isCreate: boolean };
// What a column can fill. One with matchers is a link to another record, which a matcher finds.
export type Target = { key: string; label: string; icon: string; isRequired: boolean; matchers: Matcher[] | null };
export type ColumnMapping = { source: string; target: string; entityLink: string | null; dateFormat: string | null; numberFormat: string | null };
export type Mapping = { columns: { name: string; samples: string[] }[]; targets: Target[]; mapping: ColumnMapping[]; matchers: string[]; warning: string };

export type Pages = { total: number; page: number; lastPage: number; overview: string };

export type ReviewColumn = { source: string; label: string; matcher: string | null; icon: string; hasProblem: boolean };
export type FormatOption = { value: string; label: string; description?: string };
export type ReviewValue = {
    raw: string;
    rows: string;
    value: string;
    isBlank: boolean;
    isSkipped: boolean;
    isCorrected: boolean;
    error: string | null;
    itemErrors: Record<string, string>;
    // The value as its column reads it. The hint says why it does not.
    text: string;
    picker: string;
    hint: string | null;
};
export type SelectedColumn = {
    source: string;
    kind: 'text' | 'date' | 'number' | 'choice' | 'list';
    hasTime: boolean;
    format: { label: string; value: string; options: FormatOption[]; note: string | null } | null;
    options: { value: string; label: string }[];
    input: 'text' | 'email' | 'tel' | 'url';
};
export type ReviewAsked = { column: string; filter: string; search: string; sort: string; direction: string; page: number };
export type Review = {
    isRunning: boolean;
    canContinue: boolean;
    failure: string | null;
    columns: ReviewColumn[];
    selected: SelectedColumn;
    counts: Record<string, number> | null;
    rows: (Pages & { data: ReviewValue[]; unique: string }) | null;
    // What was asked for. The answer to a visit asks for the first column.
    asked?: ReviewAsked;
};
export type ReviewChoice = { value: string; label: string; icon: string | null };
export type ReviewChoices = { filters: ReviewChoice[]; sorts: ReviewChoice[]; directions: ReviewChoice[] };
export type ValueChange = { change: 'correct' | 'undo' | 'skip' | 'restore'; raw: string; value?: string };

export type Run = {
    status: 'importing' | 'completed' | 'failed';
    percent: number;
    progress: string;
    created: string;
    updated: string;
    failed: string;
    failedRowsUrl: string | null;
    continueUrl: string | null;
};
export type PreviewCell = { text: string; title: string; mark: 'link' | 'create' | 'problem' | null } | null;
export type PreviewRow = { number: number; action: 'create' | 'update' | 'skip' | null; cells: PreviewCell[] };
export type LinkedRecord = { action: 'link' | 'create'; name: string; text: string; count: number };
export type PreviewAsked = { link: string | null; page: number };
export type Preview = {
    run: Run | null;
    matching: 'running' | 'failed' | 'done';
    warnings: string[];
    question: string;
    tabs: { link: string | null; label: string; icon: string; count: string }[];
    columns: { source: string; label: string; icon: string }[];
    totals: { create: string; other: string };
    rows: PreviewRow[] | null;
    records: LinkedRecord[] | null;
    pages: Pages;
    asked?: PreviewAsked;
};

export type WizardPage = {
    title: string;
    subtitle: string;
    records: { label: string; icon: string; url: string };
    type: string;
    maxBytes: number;
    guideUrl: string;
    step: Step;
    importId: string | null;
    mapping?: Mapping;
    review?: Review;
    reviewChoices?: ReviewChoices;
    preview?: Preview;
};
