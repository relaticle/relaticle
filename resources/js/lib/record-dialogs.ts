type RecordPage = {
    $set(name: string, value: unknown): Promise<unknown>;
    mountAction(name: string, args?: object, context?: object): Promise<unknown>;
    completeTask(id: string): Promise<unknown>;
};

/** The hidden Livewire page that holds the forms, the questions and the open tab Filament still draws. */
const page = () => window.Livewire?.find<RecordPage>(document.querySelector('[data-record-dialogs]')?.getAttribute('wire:id') ?? '');

export type RowAction = 'edit' | 'delete' | 'restore' | 'createNote' | 'createTask' | 'autofill';

/** The row of buttons the hidden page has each of these in. */
const ROWS: Record<RowAction, string> = {
    edit: 'recordActions',
    delete: 'recordActions',
    restore: 'deletedActions',
    createNote: 'quickActions',
    createTask: 'quickActions',
    autofill: 'quickActions',
};

export const openRowAction = (name: RowAction, recordKey?: string) => void page()?.mountAction(name, {}, { recordKey, schemaComponent: `infolist.${ROWS[name]}` });

export const openLinkedRecord = ([name, args]: [string, object]) => void page()?.mountAction(name, args);

export const completeTask = async (id: string) => page()?.completeTask(id);

export const showLivewireTab = async (key: string | null) => page()?.$set('activeRelationManager', key);
