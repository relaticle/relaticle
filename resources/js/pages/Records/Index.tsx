import { Head, router } from '@inertiajs/react';
import { ArrowUpDown, Download, Plus, SlidersHorizontal, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { AutofillDialog } from '../../components/autofill/AutofillDialog';
import { Dialog, TextField } from '../../components/Dialog';
import { RecordForm } from '../../components/form/RecordForm';
import { Questions } from '../../components/Questions';
import { barButton, PageHeading, TopbarSlot } from '../../components/PageHeading';
import { whenChanged } from '../../components/Panel';
import { SheetBar } from '../../components/SheetBar';
import { DataTable } from '../../components/table/DataTable';
import { ExportDialog } from '../../components/table/ExportDialog';
import { FilterBar } from '../../components/table/FilterBar';
import { NewAttribute } from '../../components/table/NewAttribute';
import { usePanels, type Panels } from '../../components/table/open-panel';
import type { Column } from '../../components/table/types';
import { useRecordTable, type RecordTable } from '../../components/table/useRecordTable';
import { ViewSettings } from '../../components/table/ViewSettings';
import { useSelection, type Selection } from '../../components/table/useSelection';
import { BUILT_IN, ViewSwitcher } from '../../components/table/ViewSwitcher';
import { openExport } from '../../lib/export';
import { useFormInAddress } from '../../lib/form-address';
import { openForm } from '../../lib/record-form';
import { tellRelatedChanged } from '../../lib/related';
import { focusSoon, useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const t = useStrings();
    const isPhone = useIsPhone();
    const table = useRecordTable();
    const panels = usePanels();
    const [labelling, setLabelling] = useState<{ column: Column; returnTo: string } | null>(null);
    const { can, urls } = table.page;
    const heading = t('resource.navigation_label');
    const { rules, deleted } = table.state;
    const selection = useSelection(table.page.rows?.data.map((row) => row.id) ?? [], JSON.stringify([rules.map(({ field, condition, value }) => [field, condition, value]), deleted]));
    const view = table.page.views.entries.find((entry) => entry.key === (table.page.views.active ?? BUILT_IN));
    const isFiltered = rules.length > 0 || deleted !== null;
    const create = () => openForm({ entity: table.page.entity });
    const forgetForm = useFormInAddress(table.page.entity, table.page.opensInForm);

    // The "+" of the phone's tab bar links here with `?action=create`.
    useEffect(() => {
        const address = new URL(window.location.href);

        if (address.searchParams.get('action') === 'create') {
            address.searchParams.delete('action');
            router.replace({ url: address.pathname + address.search, preserveState: true, preserveScroll: true });
            create();
        }
    }, []);

    const onLabel = (column: Column, returnTo: string) => setLabelling({ column, returnTo });

    return (
        <div data-slot="records" className="flex flex-col sm:h-full">
            <Head title={heading} />
            {isPhone && selection.isSelecting ? (
                <SelectingBar selection={selection} />
            ) : (
                <PageHeading
                    icon={table.page.icon}
                    backUrl={urls.back}
                    view={{ name: view?.label ?? '', label: t('views.switch', { name: view?.label ?? '' }), onOpen: () => panels.show('views') }}
                    end={<PhoneActions isFiltered={isFiltered} onTools={panels.openTools} onCreate={can.create ? create : undefined} />}
                >
                    {heading}
                </PageHeading>
            )}
            <header className="flex shrink-0 items-center justify-between gap-3 px-4 max-sm:contents sm:border-b sm:border-gray-200/60 sm:py-3 lg:px-6 sm:dark:border-white/10">
                <div className="flex items-center gap-2 max-sm:contents">
                    <ViewSwitcher table={table} isOpen={panels.isOpen('views')} onOpen={() => panels.show('views')} onClose={() => panels.close('views')} />
                    <ViewSettings
                        table={table}
                        isOpen={panels.isOpen('settings')}
                        onOpen={() => panels.show('settings')}
                        onClose={() => panels.close('settings')}
                        onBack={panels.backToTools}
                        onLabel={onLabel}
                    />
                </div>
                <div className="flex items-center gap-3 max-sm:contents">
                    {(can.import || can.export) && <TransferMenu table={table} panels={panels} />}
                    {can.create && (
                        <Button className="gap-1 max-sm:hidden" onClick={create}>
                            <Plus />
                            {t('ui.create')}
                        </Button>
                    )}
                </div>
            </header>
            <DataTable
                table={table}
                selection={selection}
                toolbar={<FilterBar table={table} panels={panels} onSelect={table.page.bulk.length > 0 ? selection.startOnPhone : undefined} />}
                onLabel={onLabel}
            />
            <Questions />
            {table.page.attributeTypes.length > 0 && <NewAttribute table={table} />}
            {can.export && <ExportDialog url={urls.list} />}
            <AutofillDialog url={urls.list} onStarted={tellRelatedChanged} />
            <RecordForm url={urls.list} onSaved={tellRelatedChanged} onClose={forgetForm} />
            {labelling && (
                <LabelDialog
                    table={table}
                    column={labelling.column}
                    onClose={() => {
                        setLabelling(null);
                        focusSoon(labelling.returnTo);
                    }}
                />
            )}
        </div>
    );
}

function LabelDialog({ table, column, onClose }: { table: RecordTable; column: Column; onClose: () => void }) {
    const t = useStrings();
    const [label, setLabel] = useState(column.label);

    return (
        <Dialog
            heading={t('column_menu.edit_label')}
            submit={t('column_menu.save_label')}
            onSubmit={() => {
                table.columns.label(column.name, label);
                onClose();
            }}
            onClose={onClose}
        >
            <TextField label={t('column_menu.label')} hint={t('column_menu.label_hint')} value={label} onChange={setLabel} maxLength={table.page.limits.label} />
        </Dialog>
    );
}

function TransferMenu({ table, panels }: { table: RecordTable; panels: Panels }) {
    const t = useStrings();
    const { can, urls } = table.page;
    const label = t('resource.pages.list.actions.import_export.label');
    const close = () => panels.close('transfer');

    return (
        <DropdownMenu modal={false} open={panels.isOpen('transfer')} onOpenChange={whenChanged({ onOpen: () => panels.show('transfer'), onClose: close, onBack: panels.backToTools })}>
            <DropdownMenuTrigger render={<Button variant="outline" className="gap-1 max-sm:hidden" />}>
                <ArrowUpDown />
                {label}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" sideOffset={8} aria-label={label} heading={<SheetBar title={label} onClose={close} onBack={panels.backToTools} />}>
                {can.import && (
                    <DropdownMenuItem onClick={() => window.location.assign(urls.import)}>
                        <Upload />
                        {t('resource.pages.list.actions.import.label')}
                    </DropdownMenuItem>
                )}
                {can.export && (
                    <DropdownMenuItem onClick={() => openExport()}>
                        <Download />
                        {t('resource.pages.list.actions.export.label')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function SelectingBar({ selection }: { selection: Selection }) {
    const t = useStrings();
    const look = 'h-11 px-2 text-base text-primary-600 hover:bg-transparent hover:text-primary-600 dark:text-primary-400';

    return (
        <TopbarSlot>
            <div className="-mx-2 flex w-[calc(100%+1rem)] items-center justify-between gap-2">
                <Button variant="ghost" className={look} onClick={selection.stopOnPhone}>
                    {t('phone.cancel')}
                </Button>
                <span aria-live="polite">{t('ui.select')}</span>
                <Button variant="ghost" className={look} onClick={selection.togglePage}>
                    {t('phone.select_page')}
                </Button>
            </div>
        </TopbarSlot>
    );
}

function PhoneActions({ isFiltered, onTools, onCreate }: { isFiltered: boolean; onTools: () => void; onCreate?: () => void }) {
    const t = useStrings();

    return (
        <>
            <Button variant="ghost" data-phone-tools="" aria-haspopup="dialog" aria-label={t('phone.tools')} className={barButton} onClick={onTools}>
                <SlidersHorizontal />
                {isFiltered && <span className="absolute top-2 right-2 size-2 rounded-full bg-primary-600 ring-2 ring-background dark:bg-primary-400" />}
            </Button>
            {onCreate && (
                <Button variant="ghost" aria-label={t('ui.create')} className={barButton} onClick={onCreate}>
                    <Plus />
                </Button>
            )}
        </>
    );
}
