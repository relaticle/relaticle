import { Lock, Sparkles, Zap } from 'lucide-react';
import type { CSSProperties, KeyboardEvent, MouseEvent } from 'react';
import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { startColumnDrag } from './column-drag';
import { contentWidth, startColumnResize } from './column-resize';
import type { Column, Direction, RecordListPage } from './types';

export const headLook = 'group/head h-10.25 tablet:h-11 border-b border-gray-200/60 bg-(--surface-table-head-bg) px-3 py-2 text-left text-sm font-medium text-gray-700 dark:border-white/10 dark:text-gray-200';

export const pinnedLook = 'sticky data-pinned-last:group-data-scrolled/table:shadow-[6px_0_8px_-4px] data-pinned-last:group-data-scrolled/table:shadow-black/12 data-pinned-last:dark:group-data-scrolled/table:shadow-black/50';

const isMarked = (column: Column) => Boolean(column.enriched ?? column.autofill);

function ColumnLabel({ column }: { column: Column }) {
    const t = useStrings();

    return (
        <span className="inline-flex max-w-full min-w-0 items-center gap-1.5 align-middle">
            {column.kind !== 'title' && <PathIcon d={column.icon} className="size-4 shrink-0 text-gray-400 dark:text-gray-500" />}
            {column.autofill && (
                <span
                    data-label={t('ui.ai_badge')}
                    aria-hidden="true"
                    className="shrink-0 rounded-sm bg-(--enriched) px-1 text-[10px] leading-4 font-semibold text-primary-700 before:content-[attr(data-label)] dark:text-primary-300"
                />
            )}
            <span className="truncate">{column.label}</span>
            {isMarked(column) && (
                <span className="absolute top-1/2 right-3 inline-flex -translate-y-1/2 items-center gap-1 text-gray-400 dark:text-gray-500">
                    {column.enriched && (
                        <span title={column.enriched}>
                            <Zap className="size-4" />
                        </span>
                    )}
                    {column.autofill && (
                        <span title={column.autofill}>
                            <Sparkles className="size-4" />
                        </span>
                    )}
                </span>
            )}
        </span>
    );
}

type Props = {
    column: Column;
    style: CSSProperties;
    bounds: RecordListPage['limits']['width'];
    sorted: Direction | null;
    isPinned: boolean;
    isSticky: boolean;
    isLastPin: boolean;
    isMenuOpen: boolean;
    onMenu: (header: HTMLElement) => void;
    onMenuClose: () => void;
    onMove: (step: 'left' | 'right') => void;
    onDrop: (before: number | null) => void;
    onResizing: (width: number) => void;
    onResize: (width: number) => void;
};

export function HeaderCell({ column, style, bounds, sorted, isPinned, isSticky, isLastPin, isMenuOpen, onMenu, onMenuClose, onMove, onDrop, onResizing, onResize }: Props) {
    const t = useStrings();

    const press = (event: KeyboardEvent<HTMLElement>) => {
        const header = event.currentTarget.closest('th');

        if (header && ['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            onMenu(header);
        }

        if (['ArrowLeft', 'ArrowRight'].includes(event.key)) {
            event.preventDefault();
            onMove(event.key === 'ArrowLeft' ? 'left' : 'right');
        }
    };

    const openMenu = (event: MouseEvent<HTMLElement>) => {
        if (!(event.target instanceof Element && event.target.closest('[data-column-resize]'))) {
            onMenu(event.currentTarget);
        }
    };

    return (
        <th
            scope="col"
            aria-sort={sorted ? (sorted === 'asc' ? 'ascending' : 'descending') : 'none'}
            data-column={column.name}
            data-pinned={isPinned || undefined}
            data-pinned-last={isLastPin || undefined}
            className={cn(
                headLook,
                'relative border-r dark:border-r-gray-800 data-dragged:bg-gray-100 data-dragged:*:invisible dark:data-dragged:bg-gray-800 group-data-reordering/table:transition-transform group-data-reordering/table:duration-150',
                isMarked(column) && 'pr-9',
                !isPinned && 'cursor-move select-none data-dragged:cursor-grabbing',
                isSticky && [pinnedLook, 'z-12'],
            )}
            style={style}
            onClick={openMenu}
            onPointerDown={(event) => {
                if (event.button === 0 && event.pointerType !== 'touch' && !isPinned) {
                    startColumnDrag(event.nativeEvent, event.currentTarget, { onStart: onMenuClose, onDrop });
                }
            }}
        >
            <span data-column-label="" className="flex max-w-full items-center gap-1.5 overflow-hidden">
                <span
                    role="button"
                    tabIndex={0}
                    data-column-menu-trigger=""
                    aria-haspopup="menu"
                    aria-expanded={isMenuOpen}
                    className="inline-flex max-w-full min-w-0 cursor-pointer rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                    onKeyDown={press}
                >
                    <ColumnLabel column={column} />
                </span>
                {isPinned && <Lock className="size-3.5 shrink-0 text-gray-400" />}
            </span>
            <button
                type="button"
                tabIndex={-1}
                aria-hidden="true"
                title={t('resize_column_hint')}
                aria-label={t('resize_column')}
                data-column-resize=""
                className="absolute top-0 -right-2 z-10 h-full w-4 cursor-col-resize touch-none select-none before:pointer-events-none before:absolute before:inset-y-0 before:left-1/2 before:w-0 before:translate-x-[calc(-50%+0.5px)] before:bg-gray-400 before:transition-[width,background-color] before:duration-120 group-hover/head:before:w-0.5 group-has-aria-expanded/head:before:w-0.5 hover:before:bg-primary-500 data-resizing:before:w-0.75 data-resizing:before:bg-primary-500 pointer-coarse:before:w-0.5 pointer-coarse:before:bg-gray-400/50"
                onPointerDown={(event) => {
                    const header = event.currentTarget.closest('th');

                    event.stopPropagation();
                    onMenuClose();

                    if (header) {
                        startColumnResize(event.nativeEvent, header, { bounds, onMove: onResizing, onDone: onResize });
                    }
                }}
                onDoubleClick={(event) => {
                    const header = event.currentTarget.closest('th');

                    event.preventDefault();
                    event.stopPropagation();

                    if (header) {
                        onResize(contentWidth(header, bounds));
                    }
                }}
            />
        </th>
    );
}
