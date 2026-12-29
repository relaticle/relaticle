import { Building2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { openAutofill } from '../../lib/autofill';
import { focusSoon, useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { AutofillSettings } from '../autofill/AutofillSettings';
import { LoadFailed, Message } from '../record/Message';
import { RecordPreview, type Previewed } from '../record/RecordPreview';
import { BulkBar } from './BulkBar';
import { ColumnMenu } from './ColumnMenu';
import { headerSelector, moveTargets } from './columns';
import { CompanyList } from './CompanyList';
import { Grid } from './Grid';
import { Pagination } from './Pagination';
import type { Column } from './types';
import type { CompaniesTable } from './useCompaniesTable';
import type { Selection } from './useSelection';

type OpenColumn = { name: string; header: HTMLElement };
type Props = { table: CompaniesTable; selection: Selection; toolbar: ReactNode; onLabel: (column: Column, returnTo: string) => void };

const messageLook = 'min-h-0 flex-1 justify-center';

export function DataTable({ table, selection, toolbar, onLabel }: Props) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const [menu, setMenu] = useState<OpenColumn | null>(null);
    const [settings, setSettings] = useState<OpenColumn | null>(null);
    const [previewed, setPreviewed] = useState<Previewed | null>(null);
    const { state, shown, sorts, columns } = table;
    const { rows, icon, urls, can, bulk, limits } = table.page;

    const closePreview = (isLeaving: boolean) => {
        const opener = document.querySelector<HTMLElement>('[data-previewed] [data-preview-trigger]');

        setPreviewed(null);
        table.read();

        if (!isLeaving) {
            requestAnimationFrame(() => opener?.focus());
        }
    };

    const change = (run: () => void, focus: string | null) => {
        run();

        if (focus) {
            focusSoon(headerSelector(focus));
        }
    };

    const step = (name: string, direction: 'left' | 'right') => {
        const target = moveTargets(shown, state.pinned, name)[direction];

        if (target) {
            change(() => columns.move(name, target.before), name);
        }
    };

    const isEmpty = rows !== undefined && rows.data.length === 0 && !table.failed;
    const menuColumn = shown.find((column) => column.name === menu?.name);
    const settingsColumn = shown.find((column) => column.name === settings?.name);
    const pagination = rows && rows.total > 0 && (
        <Pagination
            className="lg:px-6"
            rows={rows}
            sizes={limits.perPage}
            perPage={state.perPage}
            onPage={(next) => {
                table.read({ page: next });

                if (isPhone) {
                    window.scrollTo({ top: 0 });
                }
            }}
            onPerPage={(perPage) => table.change({ perPage })}
        />
    );

    return (
        <div className="relative flex min-h-0 flex-1 flex-col" aria-busy={table.busy || undefined}>
            {toolbar}
            {isPhone ? (
                <>
                    <CompanyList table={table} selection={selection} />
                    {pagination}
                </>
            ) : (
                <Grid
                    table={table}
                    selection={selection}
                    openMenu={menu?.name ?? null}
                    onMenu={(name, header) => setMenu(menu?.name === name ? null : { name, header })}
                    onMenuClose={() => setMenu(null)}
                    onStep={step}
                    previewed={previewed}
                    onPreview={setPreviewed}
                    pagination={pagination}
                />
            )}
            {table.failed && !rows && <LoadFailed className={messageLook} onRetry={() => table.read()} />}
            {isEmpty && <NoCompanies table={table} />}
            <BulkBar actions={bulk} selection={selection} deleted={state.deleted} url={urls.list} onChanged={() => table.read()} />
            {menu && menuColumn && (
                <ColumnMenu
                    column={menuColumn}
                    header={menu.header}
                    targets={moveTargets(shown, state.pinned, menuColumn.name)}
                    isPinned={state.pinned.includes(menuColumn.name)}
                    direction={sorts.find((sort) => sort.column === menuColumn.name)?.direction ?? null}
                    onSort={(direction) => {
                        const name = menuColumn.name;
                        const isSorted = sorts.some((sort) => sort.column === name);

                        change(() => table.sortBy(isSorted ? sorts.map((sort) => (sort.column === name ? { column: name, direction } : sort)) : [{ column: name, direction }, ...sorts]), name);
                    }}
                    onMove={(before) => change(() => columns.move(menuColumn.name, before), menuColumn.name)}
                    onPin={() => change(() => columns.pin(menuColumn.name), menuColumn.name)}
                    onUnpin={() => change(() => columns.unpin(menuColumn.name), menuColumn.name)}
                    onHide={(neighbour) => change(() => columns.hide(menuColumn.name), neighbour)}
                    onLabel={() => onLabel(menuColumn, headerSelector(menuColumn.name))}
                    onSettings={() => setSettings(menu)}
                    onRun={() => menuColumn.attribute && openAutofill({ attribute: menuColumn.attribute })}
                    editUrl={menuColumn.attribute && can.manageAttributes ? `${urls.editAttribute}&${new URLSearchParams({ 'actionArguments[fieldId]': menuColumn.attribute })}` : null}
                    onClose={() => setMenu(null)}
                />
            )}
            {previewed && <RecordPreview shown={previewed} listUrl={urls.list} icon={icon} onMove={setPreviewed} onClose={closePreview} />}
            {settings && settingsColumn?.attribute && (
                <AutofillSettings
                    url={`${urls.list}/autofill/${settingsColumn.attribute}/settings`}
                    header={settings.header}
                    onSaved={() => table.read()}
                    onBack={() => {
                        setSettings(null);
                        setMenu(settings);
                    }}
                    onClose={() => setSettings(null)}
                />
            )}
        </div>
    );
}

function NoCompanies({ table }: { table: CompaniesTable }) {
    const t = useStrings();
    const records = t('company.plural_label');
    const icon = <Building2 className="size-5" />;

    if (table.state.rules.length === 0 && table.state.deleted === null) {
        return <Message className={messageLook} icon={icon} heading={t('ui.empty', { model: records })} text={t('company.empty_state.description')} />;
    }

    return (
        <Message className={messageLook} icon={icon} heading={t('filters.empty_heading', { records })} text={t('filters.empty_description')}>
            <Button variant="outline" className="max-sm:h-11" onClick={() => table.change({ rules: [], deleted: null })}>
                {t('filters.clear')}
            </Button>
        </Message>
    );
}
