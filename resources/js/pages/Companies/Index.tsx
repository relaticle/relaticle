import { Head, router } from '@inertiajs/react';
import { ArrowUpDown, Download, Plus, SlidersHorizontal, Upload } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AutofillDialog } from '../../components/autofill/AutofillDialog';
import { Dialog, TextField } from '../../components/Dialog';
import { RecordForm } from '../../components/form/RecordForm';
import { Questions } from '../../components/Questions';
import { PageHeading } from '../../components/PageHeading';
import { Popover } from '../../components/Popover';
import { DataTable } from '../../components/table/DataTable';
import { ExportDialog } from '../../components/table/ExportDialog';
import { FilterBar } from '../../components/table/FilterBar';
import { NewAttribute } from '../../components/table/NewAttribute';
import { usePanels } from '../../components/table/open-panel';
import type { Column } from '../../components/table/types';
import { useCompaniesTable, type CompaniesTable } from '../../components/table/useCompaniesTable';
import { ViewSettings } from '../../components/table/ViewSettings';
import { useSelection } from '../../components/table/useSelection';
import { BUILT_IN, ViewSwitcher } from '../../components/table/ViewSwitcher';
import { Button, MenuButton, MenuItem } from '../../components/ui';
import { openExport } from '../../lib/export';
import { openForm } from '../../lib/record-form';
import { tellRelatedChanged } from '../../lib/related';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const t = useStrings();
    const table = useCompaniesTable();
    const panels = usePanels();
    const [labelling, setLabelling] = useState<{ column: Column; returnTo: string } | null>(null);
    const { can, urls } = table.page;
    const heading = t('company.navigation_label');
    const { rules, deleted } = table.state;
    const selection = useSelection(table.page.rows?.data.map((row) => row.id) ?? [], JSON.stringify([rules.map(({ field, condition, value }) => [field, condition, value]), deleted]));
    const view = table.page.views.entries.find((entry) => entry.key === (table.page.views.active ?? BUILT_IN));
    const create = () => openForm({ entity: 'company' });
    const readAll = () => {
        table.read();
        tellRelatedChanged();
    };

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
        <div className="fi-page fi-resource-list-records-page fi-resource-companies">
            <Head title={heading} />
            <PageHeading
                icon={table.page.icon}
                backUrl={urls.back}
                view={{ name: view?.label ?? '', label: t('views.switch', { name: view?.label ?? '' }), onOpen: () => panels.show('views') }}
                end={<PhoneActions onTools={panels.openTools} onCreate={can.create ? create : undefined} />}
                selection={
                    <>
                        <button type="button" className="fi-phone-text-btn" onClick={selection.stopOnPhone}>
                            {t('phone.cancel')}
                        </button>
                        <span aria-live="polite">{t('ui.select')}</span>
                        <button type="button" className="fi-phone-text-btn" onClick={selection.togglePage}>
                            {t('phone.select_page')}
                        </button>
                    </>
                }
            >
                {heading}
            </PageHeading>
            <span className="fi-ta-fill-screen" />
            <div className="fi-page-header-main-ctn">
                <header className="fi-header">
                    <div>
                        <div className="fi-view-controls">
                            <ViewSwitcher table={table} isOpen={panels.isOpen('views')} onToggle={() => panels.toggle('views')} onClose={() => panels.close('views')} />
                            <ViewSettings
                                table={table}
                                isOpen={panels.isOpen('settings')}
                                onToggle={() => panels.toggle('settings')}
                                onClose={() => panels.close('settings')}
                                onBack={panels.backToTools}
                                onLabel={onLabel}
                            />
                        </div>
                    </div>
                    <div className="fi-header-actions-ctn">
                        <div className="fi-ac fi-align-start">
                            {(can.import || can.export) && (
                                <div>
                                    <MenuButton icon={ArrowUpDown} isOpen={panels.isOpen('transfer')} aria-label={t('company.pages.list.actions.import_export.label')} onClick={() => panels.toggle('transfer')}>
                                        {t('company.pages.list.actions.import_export.label')}
                                    </MenuButton>
                                    {panels.isOpen('transfer') && (
                                        <Popover title={t('company.pages.list.actions.import_export.label')} role="menu" gap={8} align="end" className="fi-dropdown-panel" onClose={() => panels.close('transfer')} onBack={panels.backToTools}>
                                            <div className="fi-dropdown-list">
                                                {can.import && (
                                                    <MenuItem icon={Upload} onClick={() => window.location.assign(urls.import)}>
                                                        {t('company.pages.list.actions.import.label')}
                                                    </MenuItem>
                                                )}
                                                {can.export && (
                                                    <MenuItem
                                                        icon={Download}
                                                        onClick={() => {
                                                            panels.close('transfer');
                                                            openExport();
                                                        }}
                                                    >
                                                        {t('company.pages.list.actions.export.label')}
                                                    </MenuItem>
                                                )}
                                            </div>
                                        </Popover>
                                    )}
                                </div>
                            )}
                            {can.create && (
                                <Button tone="primary" icon={Plus} onClick={create}>
                                    {t('ui.create')}
                                </Button>
                            )}
                        </div>
                    </div>
                </header>
                <div className="fi-page-main">
                    <div className="fi-page-content">
                        <DataTable
                            table={table}
                            selection={selection}
                            toolbar={<FilterBar table={table} panels={panels} onSelect={table.page.bulk.length > 0 ? selection.startOnPhone : undefined} />}
                            onLabel={onLabel}
                        />
                    </div>
                </div>
            </div>
            <Questions />
            {table.page.attributeTypes.length > 0 && <NewAttribute table={table} />}
            {can.export && <ExportDialog url={urls.list} />}
            <AutofillDialog url={urls.list} onStarted={readAll} />
            <RecordForm url={urls.list} onSaved={readAll} />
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

function LabelDialog({ table, column, onClose }: { table: CompaniesTable; column: Column; onClose: () => void }) {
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

function PhoneActions({ onTools, onCreate }: { onTools: () => void; onCreate?: () => void }) {
    const t = useStrings();

    return (
        <>
            <button type="button" data-phone-tools aria-haspopup="dialog" aria-label={t('phone.tools')} className="fi-phone-bar-btn" onClick={onTools}>
                <SlidersHorizontal className="fi-icon fi-size-md" />
            </button>
            {onCreate && (
                <button type="button" aria-label={t('ui.create')} className="fi-phone-bar-btn" onClick={onCreate}>
                    <Plus className="fi-icon fi-size-md" />
                </button>
            )}
        </>
    );
}
