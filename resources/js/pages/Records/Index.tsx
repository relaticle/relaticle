import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Dialog, TextField } from '../../components/Dialog';
import { DataTable } from '../../components/table/DataTable';
import { FilterBar } from '../../components/table/FilterBar';
import { usePanels } from '../../components/table/open-panel';
import { RecordsFrame } from '../../components/table/RecordsFrame';
import { SelectingBar } from '../../components/table/SelectingBar';
import type { Column, Rows } from '../../components/table/types';
import { useRecordTable, type RecordTable } from '../../components/table/useRecordTable';
import { useSelection } from '../../components/table/useSelection';
import { ViewSettings } from '../../components/table/ViewSettings';
import { openForm } from '../../lib/record-form';
import { focusSoon, useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { rows } = usePage<{ rows: Rows }>().props;
    const table = useRecordTable();
    const panels = usePanels();
    const [labelling, setLabelling] = useState<{ column: Column; returnTo: string } | null>(null);
    const { rules, deleted } = table.state;
    const selection = useSelection(rows.data.map((row) => row.id), JSON.stringify([rules.map(({ field, condition, value }) => [field, condition, value]), deleted]));
    const onLabel = (column: Column, returnTo: string) => setLabelling({ column, returnTo });

    return (
        <RecordsFrame
            table={table}
            panels={panels}
            bar={isPhone && selection.isSelecting ? <SelectingBar selection={selection} title={t('ui.select')} /> : undefined}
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
                rows={rows}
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
