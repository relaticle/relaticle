import { Head, router } from '@inertiajs/react';
import { ArrowUpDown, Download, Ellipsis, Plus, SlidersHorizontal, Upload } from 'lucide-react';
import { useEffect, useEffectEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { openExport } from '../../lib/export';
import { useFormInAddress } from '../../lib/form-address';
import { useFrame } from '../../lib/frame';
import { tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { goTo } from '../../lib/visits';
import { AutofillDialog } from '../autofill/AutofillDialog';
import { RecordForm } from '../form/RecordForm';
import { barButton, PageHeading } from '../PageHeading';
import { whenChanged } from '../Panel';
import { Questions } from '../Questions';
import { SheetBar } from '../SheetBar';
import { ExportDialog } from './ExportDialog';
import { NewAttribute } from './NewAttribute';
import type { Panels } from './open-panel';
import type { RecordTable } from './useRecordTable';
import { ViewSwitcher } from './ViewSwitcher';

// `bar` takes the place of the heading on a phone.
type Props = { table: RecordTable; panels: Panels; settings?: ReactNode; bar?: ReactNode; onCreate: () => void; children: ReactNode };

// What a list, a board and cards of records share: the heading, the buttons above the records and the windows that open over them.
export function RecordsFrame({ table, panels, settings, bar, onCreate, children }: Props) {
    const t = useStrings();
    const { can, urls, views, entity, opensInForm, icon, attributeTypes, exportQuery } = table.page;
    const heading = t('resource.navigation_label');
    const view = views.entries.find((entry) => entry.key === views.active)?.label ?? '';
    const isFiltered = table.state.rules.length > 0 || table.state.deleted !== null;
    const hasTransfer = can.import || can.export;
    const forgetForm = useFormInAddress(entity, opensInForm);

    const act = useEffectEvent((action: 'create' | 'export') => (action === 'create' ? onCreate() : openExport()));

    // The "+" of the phone's tab bar links here with `?action=create`, and Rela with `?action=export`.
    useEffect(() => {
        const address = new URL(window.location.href);
        const action = address.searchParams.get('action');

        if (action === 'create' || action === 'export') {
            address.searchParams.delete('action');
            router.replace({ url: address.pathname + address.search, preserveState: true, preserveScroll: true });
            act(action);
        }
    }, []);

    return (
        <div data-slot="records" className="flex flex-col sm:h-full">
            <Head title={heading} />
            {bar ?? (
                <PageHeading
                    icon={icon}
                    backUrl={urls.back}
                    view={{ name: view, label: t('views.switch', { name: view }), onOpen: () => panels.show('views') }}
                    end={
                        <>
                            {table.layout !== 'cards' && <ToolsButton isFiltered={isFiltered} onClick={panels.openTools} />}
                            {table.layout === 'cards' && hasTransfer && (
                                <Button variant="ghost" aria-haspopup="menu" aria-label={t('resource.pages.list.actions.import_export.label')} className={barButton} onClick={() => panels.show('transfer')}>
                                    <Ellipsis />
                                </Button>
                            )}
                            {can.create && (
                                <Button variant="ghost" aria-label={t('ui.create')} className={barButton} onClick={onCreate}>
                                    <Plus />
                                </Button>
                            )}
                        </>
                    }
                >
                    {heading}
                </PageHeading>
            )}
            <header className="flex shrink-0 items-center justify-between gap-3 px-4 max-sm:contents sm:border-b sm:border-gray-200/60 sm:py-3 lg:px-6 sm:dark:border-white/10">
                <div className="flex items-center gap-2 max-sm:contents">
                    <ViewSwitcher table={table} isOpen={panels.isOpen('views')} onOpen={() => panels.show('views')} onClose={() => panels.close('views')} />
                    {settings}
                </div>
                <div className="flex items-center gap-3 max-sm:contents">
                    {hasTransfer && <TransferMenu table={table} panels={panels} />}
                    {can.create && (
                        <Button className="gap-1 max-sm:hidden" onClick={onCreate}>
                            <Plus />
                            {t('ui.create')}
                        </Button>
                    )}
                </div>
            </header>
            {children}
            <Questions />
            {attributeTypes.length > 0 && <NewAttribute table={table} />}
            {can.export && <ExportDialog url={urls.list} query={exportQuery} />}
            <AutofillDialog url={urls.list} onStarted={tellRelatedChanged} />
            <RecordForm url={urls.list} onSaved={tellRelatedChanged} onClose={forgetForm} />
        </div>
    );
}

function TransferMenu({ table, panels }: { table: RecordTable; panels: Panels }) {
    const t = useStrings();
    const { reactPages } = useFrame();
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
                    <DropdownMenuItem onClick={() => goTo(urls.import, reactPages)}>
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

function ToolsButton({ isFiltered, onClick }: { isFiltered: boolean; onClick: () => void }) {
    const t = useStrings();

    return (
        <Button variant="ghost" data-phone-tools="" aria-haspopup="dialog" aria-label={t('phone.tools')} className={barButton} onClick={onClick}>
            <SlidersHorizontal />
            {isFiltered && <span className="absolute top-2 right-2 size-2 rounded-full bg-primary-600 ring-2 ring-background dark:bg-primary-400" />}
        </Button>
    );
}
