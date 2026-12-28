import { ArrowDownWideNarrow, ArrowLeft, ArrowRight, ArrowUpNarrowWide, Check, EyeOff, Pencil, Pin, PinOff, Settings, Sparkles, Tag, type LucideIcon } from 'lucide-react';
import { swallowDoubleClickTail } from '../../lib/clicks';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import { MenuItem } from '../ui';
import type { moveTargets } from './columns';
import type { Column, Direction } from './types';

const DIRECTIONS: [Direction, LucideIcon, string][] = [
    ['asc', ArrowUpNarrowWide, 'column_menu.sort_ascending'],
    ['desc', ArrowDownWideNarrow, 'column_menu.sort_descending'],
];

type Props = {
    column: Column;
    header: HTMLElement;
    targets: ReturnType<typeof moveTargets>;
    isPinned: boolean;
    direction: Direction | null;
    onSort: (direction: Direction) => void;
    onMove: (before: string | null) => void;
    onPin: () => void;
    onUnpin: () => void;
    onHide: (neighbour: string | null) => void;
    onLabel: () => void;
    onSettings: () => void;
    onRun: () => void;
    editUrl: string | null;
    onClose: () => void;
};

export function ColumnMenu({ column, header, targets, isPinned, direction, onSort, onMove, onPin, onUnpin, onHide, onLabel, onSettings, onRun, editUrl, onClose }: Props) {
    const t = useStrings();
    const { left, right } = targets;

    const choose = (run: () => void) => () => {
        onClose();
        run();
        swallowDoubleClickTail();
    };

    return (
        <Popover title={column.label} label={t('column_menu.options')} role="menu" anchor={header} gap={4} detached className="fi-dropdown-panel fi-ta-column-menu" onClose={onClose}>
            {column.sortable && (
                <div className="fi-dropdown-list">
                    {DIRECTIONS.map(([value, icon, label]) => (
                        <MenuItem key={value} icon={icon} role="menuitemradio" aria-checked={direction === value} onClick={choose(() => onSort(value))}>
                            {t(label)}
                            {direction === value && <Check className="fi-menu-check fi-icon fi-size-md" />}
                        </MenuItem>
                    ))}
                </div>
            )}
            {targets.isMovable && (
                <div className="fi-dropdown-list">
                    <MenuItem icon={ArrowLeft} disabled={!left} onClick={left ? choose(() => onMove(left.before)) : undefined}>
                        {t('column_menu.move_left')}
                    </MenuItem>
                    <MenuItem icon={ArrowRight} disabled={!right} onClick={right ? choose(() => onMove(right.before)) : undefined}>
                        {t('column_menu.move_right')}
                    </MenuItem>
                </div>
            )}
            {(column.settings || column.run) && (
                <div className="fi-dropdown-list">
                    {column.settings && (
                        <MenuItem icon={Settings} onClick={choose(onSettings)}>
                            {column.settings.label}
                        </MenuItem>
                    )}
                    {column.run && (
                        <MenuItem icon={Sparkles} onClick={choose(onRun)}>
                            {column.run.label}
                        </MenuItem>
                    )}
                </div>
            )}
            <div className="fi-dropdown-list">
                <MenuItem icon={isPinned ? PinOff : Pin} onClick={choose(isPinned ? onUnpin : onPin)}>
                    {t(isPinned ? 'column_menu.unpin' : 'column_menu.pin')}
                </MenuItem>
            </div>
            <div className="fi-dropdown-list">
                <MenuItem icon={Tag} onClick={choose(onLabel)}>
                    {t('column_menu.edit_label')}
                </MenuItem>
                {column.hideable && (
                    <MenuItem icon={EyeOff} onClick={choose(() => onHide(targets.neighbour))}>
                        {t('column_menu.hide')}
                    </MenuItem>
                )}
            </div>
            {editUrl && (
                <div className="fi-dropdown-list">
                    <MenuItem icon={Pencil} onClick={() => window.location.assign(editUrl)}>
                        {t('column_menu.edit_attribute')}
                    </MenuItem>
                </div>
            )}
        </Popover>
    );
}
