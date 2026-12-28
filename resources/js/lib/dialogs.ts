type Dialogs = {
    mountedActions: { name: string }[];
    $set(name: string, value: unknown, live?: boolean): unknown;
    mountAction(name: string, args?: object, context?: object): Promise<unknown>;
    replaceMountedAction(name: string, args?: object, context?: object): Promise<unknown>;
    mountTableBulkAction(name: string, records: string[]): Promise<unknown>;
};

/** The hidden Livewire component that holds the forms and questions Filament still draws. */
const dialogs = () => {
    const wire = window.Livewire?.find<Dialogs>(document.querySelector('[data-company-dialogs]')?.getAttribute('wire:id') ?? '');

    wire?.$set('address', window.location.search, false);

    return wire;
};

export const openDialog = (name: string, args: object = {}) => void dialogs()?.mountAction(name, args);

export const openBulkDialog = (name: string, records: string[]) => void dialogs()?.mountTableBulkAction(name, records);

/** Another record takes the place of the one in an open preview. */
export const openPreview = (record: string, position: number) => {
    const wire = dialogs();
    const isOpen = wire?.mountedActions.at(-1)?.name === 'preview';

    void wire?.[isOpen ? 'replaceMountedAction' : 'mountAction']('preview', { position }, { table: true, recordKey: record });
};
