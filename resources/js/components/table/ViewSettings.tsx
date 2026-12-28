import { ChevronDown, ChevronRight, EllipsisVertical, EyeOff, GripVertical, Pin, Plus, SlidersHorizontal, Tag } from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { openDialog } from '../../lib/dialogs';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import { IconButton, MenuButton, MenuItem } from '../ui';
import { HiddenColumns } from './HiddenColumns';
import type { Column } from './types';
import type { CompaniesTable } from './useCompaniesTable';

const TRIGGER = '.fi-view-settings-trigger';
const optionsOf = (name: string) => `[data-drag-key="${CSS.escape(name)}"] [data-row-menu]`;

type Props = { table: CompaniesTable; isOpen: boolean; onToggle: () => void; onClose: () => void; onBack?: () => void; onLabel: (column: Column, returnTo: string) => void };

export function ViewSettings({ table, isOpen, onToggle, onClose, onBack, onLabel }: Props) {
    const t = useStrings();
    const [isAdding, setIsAdding] = useState(false);

    const close = () => {
        setIsAdding(false);
        onClose();
    };

    const create = () => {
        close();
        openDialog('createTableAttribute');
    };

    const leaveAdding = () => {
        setIsAdding(false);
        focusSoon('[data-view-settings-add]');
    };

    return (
        <div className="fi-view-settings">
            <MenuButton isOpen={isOpen} opens="dialog" aria-label={t('views.settings')} className="fi-view-settings-trigger" onClick={isOpen ? close : onToggle}>
                <SlidersHorizontal className="fi-icon fi-view-settings-icon" />
                <span className="fi-view-settings-text">{t('views.settings')}</span>
                <ChevronDown className="fi-icon fi-view-switcher-chevron" />
            </MenuButton>
            {isOpen && (
                <Popover key={isAdding ? 'add' : 'list'} title={t('phone.fields')} className="fi-dropdown-panel fi-width-xs" gap={8} onClose={close} onBack={isAdding ? leaveAdding : onBack}>
                    <div role="group" aria-label={t('views.view_settings_panel')} className="fi-view-settings-panel">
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
                    </div>
                </Popover>
            )}
        </div>
    );
}

function ShownColumns({ table, onAdd, onLabel }: { table: CompaniesTable; onAdd: () => void; onLabel: (column: Column) => void }) {
    const t = useStrings();
    const { shown, state, columns } = table;
    const [menu, setMenu] = useState<{ column: Column; trigger: HTMLElement } | null>(null);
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

        setMenu(null);
        columns.hide(column.name);

        if (neighbour) {
            focusSoon(optionsOf(neighbour.name));
        }
    };

    const leaveOnTab = (event: KeyboardEvent) => {
        if (event.key === 'Tab') {
            event.preventDefault();
            menu?.trigger.focus();
            setMenu(null);
        }
    };

    return (
        <div className="fi-view-settings-view">
            <p className="fi-phone-hint sm:hidden">{t('phone.fields_hint')}</p>
            <div className="fi-view-settings-scroll">
                <div className="fi-view-settings-list">
                    {[...pins, ...order].flatMap((name) => shown.find((column) => column.name === name) ?? []).map((column) => {
                        const isPinned = pins.includes(column.name);

                        return (
                            <div key={column.name} className="fi-view-settings-row" {...{ [isPinned ? 'data-column-pinned' : 'data-drag-key']: column.name }}>
                                {isPinned ? (
                                    <span className="fi-view-settings-handle fi-view-settings-pin" title={t('views.pinned_column')}>
                                        <Pin className="fi-icon" />
                                        <span className="sr-only">{t('views.pinned_column')}</span>
                                    </span>
                                ) : (
                                    <button type="button" tabIndex={-1} aria-hidden="true" className="fi-view-settings-handle fi-view-settings-grip touch-none" onPointerDown={start(column.name)}>
                                        <GripVertical className="fi-icon" />
                                    </button>
                                )}
                                <span className="fi-view-settings-label">{column.label}</span>
                                <IconButton
                                    icon={EllipsisVertical}
                                    tabIndex={0}
                                    label={t('views.column_options', { column: column.label })}
                                    aria-haspopup="menu"
                                    aria-expanded={menu?.column.name === column.name}
                                    data-pop-item
                                    data-row-menu
                                    className="fi-view-settings-row-menu-trigger"
                                    onClick={(event) => setMenu(menu?.column.name === column.name ? null : { column, trigger: event.currentTarget })}
                                />
                            </div>
                        );
                    })}
                </div>
            </div>
            <div className="fi-dropdown-list fi-view-settings-footer">
                <MenuItem icon={Plus} role="button" tabIndex={0} data-view-settings-add onClick={onAdd}>
                    <span className="fi-view-settings-add">
                        {t('views.add_attribute')}
                        <ChevronRight className="fi-icon fi-view-settings-add-chevron" />
                    </span>
                </MenuItem>
            </div>
            {menu &&
                createPortal(
                    <div onKeyDown={leaveOnTab} className="contents">
                        <Popover title={menu.column.label} label={t('column_menu.options')} role="menu" anchor={menu.trigger} gap={4} detached className="fi-dropdown-panel fi-view-settings-row-menu" onClose={() => setMenu(null)}>
                            <div className="fi-dropdown-list">
                                <MenuItem icon={Tag} onClick={() => onLabel(menu.column)}>
                                    {t('column_menu.edit_label')}
                                </MenuItem>
                            </div>
                            {menu.column.hideable && (
                                <div className="fi-dropdown-list">
                                    <MenuItem icon={EyeOff} onClick={() => hide(menu.column)}>
                                        {t('column_menu.hide')}
                                    </MenuItem>
                                </div>
                            )}
                        </Popover>
                    </div>,
                    document.body,
                )}
        </div>
    );
}
