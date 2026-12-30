import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, TextField } from '../../components/Dialog';
import { TopbarSlot } from '../../components/PageHeading';
import { DataTable } from '../../components/table/DataTable';
import { FilterBar } from '../../components/table/FilterBar';
import { usePanels } from '../../components/table/open-panel';
import { RecordsFrame } from '../../components/table/RecordsFrame';
import type { Column } from '../../components/table/types';
import { useRecordTable, type RecordTable } from '../../components/table/useRecordTable';
import { useSelection, type Selection } from '../../components/table/useSelection';
import { ViewSettings } from '../../components/table/ViewSettings';
import { openForm } from '../../lib/record-form';
import { focusSoon, useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const isPhone = useIsPhone();
    const table = useRecordTable();
    const panels = usePanels();
    const [labelling, setLabelling] = useState<{ column: Column; returnTo: string } | null>(null);
    const { rules, deleted } = table.state;
    const selection = useSelection(table.page.rows?.data.map((row) => row.id) ?? [], JSON.stringify([rules.map(({ field, condition, value }) => [field, condition, value]), deleted]));
    const onLabel = (column: Column, returnTo: string) => setLabelling({ column, returnTo });

    return (
        <RecordsFrame
            table={table}
            panels={panels}
            bar={isPhone && selection.isSelecting ? <SelectingBar selection={selection} /> : undefined}
            settings={
                <ViewSettings
                    table={table}
                    isOpen={panels.isOpen('settings')}
                    onOpen={() => panels.show('settings')}
                    onClose={() => panels.close('settings')}
                    onBack={panels.backToTools}
                    onLabel={onLabel}
                />
            }
            onCreate={() => openForm({ entity: table.page.entity })}
        >
            <DataTable
                table={table}
                selection={selection}
                toolbar={<FilterBar table={table} panels={panels} onSelect={table.page.bulk.length > 0 ? selection.startOnPhone : undefined} />}
                onLabel={onLabel}
            />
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
        </RecordsFrame>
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
