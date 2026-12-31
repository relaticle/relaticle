import { ChevronDown, ChevronRight, EllipsisVertical, EyeOff, GripVertical, Pin, Plus, SlidersHorizontal, Tag } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { openNewAttribute } from '../../lib/new-attribute';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { actionText, Panel, PanelItem, stepOverMenu, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { HiddenColumns, panelFooter } from './HiddenColumns';
import type { Column } from './types';
import type { RecordTable } from './useRecordTable';

const TRIGGER = '[data-view-settings]';
const optionsOf = (name: string) => `[data-drag-key="${CSS.escape(name)}"] [data-row-menu]`;

type Props = { table: RecordTable; isOpen: boolean; onOpen: () => void; onClose: () => void; onBack?: () => void; onLabel: (column: Column, returnTo: string) => void };

export function ViewSettings({ table, isOpen, onOpen, onClose, onBack, onLabel }: Props) {
    const t = useStrings();
    const [isAdding, setIsAdding] = useState(false);

    const close = () => {
        setIsAdding(false);
        onClose();
    };

    const create = () => {
        close();
        openNewAttribute();
    };

    const leaveAdding = () => {
        setIsAdding(false);
        focusSoon('[data-view-settings-add]');
    };

    const back = isAdding ? leaveAdding : onBack;

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen, onClose: close, onBack: back })}>
            <PopoverTrigger data-view-settings="" aria-label={t('views.settings')} render={<Button variant="outline" className="gap-1 max-sm:hidden" />}>
                <SlidersHorizontal className="text-muted-foreground" />
                {t('views.settings')}
                <ChevronDown className="-mr-0.5" />
            </PopoverTrigger>
            <Panel step={isAdding ? 'add' : 'list'} title={t('phone.fields')} label={t('views.view_settings_panel')} role="group" className="w-80 overflow-hidden" onClose={close} onBack={back}>
                {isAdding ? (
                    <HiddenColumns columns={table.state.columns.filter((column) => !column.shown)} itemLabel="views.show_column" onPick={(column) => table.columns.show(column.name)} onBack={leaveAdding} onCreate={table.page.attributeTypes.length > 0 ? create : undefined} />
                ) : (
                    <ShownColumns
                        table={table}
                        onAdd={() => setIsAdding(true)}
                        onLabel={(column) => {
                            close();
                            onLabel(column, TRIGGER);
                        }}
                    />
                )}
            </Panel>
        </Popover>
    );
}

function ShownColumns({ table, onAdd, onLabel }: { table: RecordTable; onAdd: () => void; onLabel: (column: Column) => void }) {
    const t = useStrings();
    const { shown, state, columns } = table;
    const pins = shown.filter((column) => state.pinned.includes(column.name)).map((column) => column.name);
    const free = shown.filter((column) => !state.pinned.includes(column.name)).map((column) => column.name);
    const { order, start } = useDragOrder(free, (next) => {
        const moved = next.find((name, index) => name !== free[index] && next.filter((other) => other !== name).join() === free.filter((other) => other !== name).join());

        if (moved) {
            columns.move(moved, next[next.indexOf(moved) + 1] ?? null);
        }
    });

    const hide = (column: Column) => {
        const at = shown.indexOf(column);
        const neighbour = shown[at + 1] ?? shown[at - 1];

        columns.hide(column.name);

        if (neighbour) {
            focusSoon(optionsOf(neighbour.name));
        }
    };

    return (
        <>
            <p className="px-3 pb-2 text-sm text-muted-foreground sm:hidden">{t('phone.fields_hint')}</p>
            <div className="min-h-0 flex-1 overflow-y-auto">
                {[...pins, ...order].flatMap((name) => shown.find((column) => column.name === name) ?? []).map((column) => {
                    const isPinned = pins.includes(column.name);

                    return (
                        <div
                            key={column.name}
                            className="group/column flex h-menu-row items-center gap-1 rounded-menu-item pr-1 pl-0.5 text-sm hover:bg-muted has-focus-visible:bg-muted has-aria-expanded:bg-muted max-sm:h-12 max-sm:text-base"
                            {...{ [isPinned ? 'data-column-pinned' : 'data-drag-key']: column.name }}
                        >
                            {isPinned ? (
                                <span className={handle} title={t('views.pinned_column')}>
                                    <Pin className="size-menu-icon" />
                                    <span className="sr-only">{t('views.pinned_column')}</span>
                                </span>
                            ) : (
                                <button type="button" tabIndex={-1} aria-hidden="true" className={`${handle} cursor-grab touch-none`} onPointerDown={start(column.name)}>
                                    <GripVertical className="size-menu-icon" />
                                </button>
                            )}
                            <PathIcon d={column.icon} className="size-menu-icon shrink-0" />
                            <span className="ml-1 min-w-0 flex-1 truncate">{column.label}</span>
                            <ColumnOptions column={column} onLabel={() => onLabel(column)} onHide={() => hide(column)} />
                        </div>
                    );
                })}
            </div>
            <div className={panelFooter}>
                <PanelItem data-view-settings-add="" className={actionText} onClick={onAdd}>
                    <Plus />
                    {t('views.add_attribute')}
                    <ChevronRight className="ml-auto" />
                </PanelItem>
            </div>
        </>
    );
}

const handle = 'flex size-6 shrink-0 items-center justify-center text-gray-400 max-sm:size-11 dark:text-gray-500';

function ColumnOptions({ column, onLabel, onHide }: { column: Column; onLabel: () => void; onHide: () => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu modal={false} open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger
                data-panel-item=""
                data-row-menu=""
                onKeyDown={stepOverMenu}
                aria-label={t('views.column_options', { column: column.label })}
                title={t('views.column_options', { column: column.label })}
                render={<Button variant="ghost" size="icon-xs" className="text-gray-400 group-hover/column:text-gray-700 focus-visible:text-gray-700 aria-expanded:text-gray-700 max-sm:size-11 dark:text-gray-500 dark:group-hover/column:text-gray-200 dark:focus-visible:text-gray-200" />}
            >
                <EllipsisVertical className="size-menu-icon" />
            </DropdownMenuTrigger>
            <DropdownMenuContent aria-label={t('column_menu.options')} className="w-56" heading={<SheetBar title={column.label} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuItem onClick={onLabel}>
                    <Tag />
                    {t('column_menu.edit_label')}
                </DropdownMenuItem>
                {column.hideable && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={onHide}>
                            <EyeOff />
                            {t('column_menu.hide')}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
