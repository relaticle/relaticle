import { ArrowDownWideNarrow, ArrowLeft, ArrowRight, ArrowUpNarrowWide, EyeOff, Pencil, Pin, PinOff, Settings, Sparkles, Tag, type LucideIcon } from 'lucide-react';
import { useEffect, useEffectEvent } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { swallowDoubleClickTail } from '../../lib/clicks';
import { isDrawn } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { SheetBar } from '../SheetBar';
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
    const trigger = () => header.querySelector<HTMLElement>('[data-column-menu-trigger]');

    const leave = useEffectEvent(onClose);

    // The header slides away under its menu once the table scrolls sideways.
    useEffect(() => {
        const box = header.closest('[data-table-box]');
        const from = box?.scrollLeft;
        const look = () => box?.scrollLeft !== from && leave();

        box?.addEventListener('scroll', look);

        return () => box?.removeEventListener('scroll', look);
    }, [header]);

    const choose = (run: () => void) => () => {
        onClose();
        run();
        swallowDoubleClickTail();
    };

    return (
        <DropdownMenu open modal={false} onOpenChange={(_isOpen, { reason }) => reason !== 'item-press' && onClose()}>
            <DropdownMenuContent
                anchor={header}
                aria-label={t('column_menu.options')}
                className="w-56"
                finalFocus={trigger}
                // The menu opens without a trigger of its own, so it takes the focus from the header and hands it back itself.
                onFocus={({ target, currentTarget, relatedTarget }) => {
                    if (target === currentTarget && header.contains(relatedTarget) && target.matches(':focus-visible')) {
                        [...target.querySelectorAll<HTMLElement>('[role^=menuitem]')].find(isDrawn)?.focus();
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Tab') {
                        trigger()?.focus();
                        onClose();
                    }
                }}
                heading={<SheetBar title={column.label} onClose={onClose} />}
            >
                {column.sortable && (
                    <>
                        <DropdownMenuRadioGroup value={direction}>
                            {DIRECTIONS.map(([value, Icon, label]) => (
                                <DropdownMenuRadioItem key={value} value={value} closeOnClick onClick={choose(() => onSort(value))}>
                                    <Icon />
                                    {t(label)}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                        <DropdownMenuSeparator />
                    </>
                )}
                {targets.isMovable && (
                    <>
                        <DropdownMenuItem disabled={!left} onClick={left ? choose(() => onMove(left.before)) : undefined}>
                            <ArrowLeft />
                            {t('column_menu.move_left')}
                        </DropdownMenuItem>
                        <DropdownMenuItem disabled={!right} onClick={right ? choose(() => onMove(right.before)) : undefined}>
                            <ArrowRight />
                            {t('column_menu.move_right')}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                    </>
                )}
                {column.settings && (
                    <DropdownMenuItem onClick={choose(onSettings)}>
                        <Settings />
                        {column.settings}
                    </DropdownMenuItem>
                )}
                {column.run && (
                    <DropdownMenuItem onClick={choose(onRun)}>
                        <Sparkles />
                        {column.run}
                    </DropdownMenuItem>
                )}
                {(column.settings || column.run) && <DropdownMenuSeparator />}
                <DropdownMenuItem onClick={choose(isPinned ? onUnpin : onPin)}>
                    {isPinned ? <PinOff /> : <Pin />}
                    {t(isPinned ? 'column_menu.unpin' : 'column_menu.pin')}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onClick={choose(onLabel)}>
                    <Tag />
                    {t('column_menu.edit_label')}
                </DropdownMenuItem>
                {column.hideable && (
                    <DropdownMenuItem onClick={choose(() => onHide(targets.neighbour))}>
                        <EyeOff />
                        {t('column_menu.hide')}
                    </DropdownMenuItem>
                )}
                {editUrl && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem render={<a href={editUrl} />}>
                            <Pencil />
                            {t('column_menu.edit_attribute')}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
