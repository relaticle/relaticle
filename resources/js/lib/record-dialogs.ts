type RecordPage = {
    $set(name: string, value: unknown): Promise<unknown>;
    completeTask(id: string): Promise<unknown>;
};

// The hidden Livewire page that holds the open tab Filament still draws.
const page = () => window.Livewire?.find<RecordPage>(document.querySelector('[data-record-dialogs]')?.getAttribute('wire:id') ?? '');

export const completeTask = async (id: string) => page()?.completeTask(id);

export const showLivewireTab = async (key: string | null) => page()?.$set('activeRelationManager', key);
