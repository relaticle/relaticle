import { Sparkles, Zap } from 'lucide-react';
import type { CSSProperties, KeyboardEvent, MouseEvent } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { startColumnDrag } from './column-drag';
import { contentWidth, startColumnResize } from './column-resize';
import { columnId } from './columns';
import type { CompaniesPage, Column, Direction } from './types';

export function ColumnLabel({ column }: { column: Column }) {
    const t = useStrings();

    return (
        <span className="fi-ta-header-cell-field inline-flex max-w-full min-w-0 items-center gap-1.5 align-middle">
            {column.kind !== 'title' && <PathIcon d={column.icon} className="lucide fi-icon fi-size-sm" />}
            {column.autofill && (
                <span
                    data-ai-badge
                    data-label={t('ui.ai_badge')}
                    aria-hidden="true"
                    className="shrink-0 rounded-sm bg-(--enriched) px-1 text-[10px] leading-4 font-semibold text-primary-700 before:content-[attr(data-label)] dark:text-primary-300"
                />
            )}
            <span className="truncate">{column.label}</span>
            {(column.enriched || column.autofill) && (
                <span className="fi-ta-source-marks">
                    {column.enriched && (
                        <span title={column.enriched} className="inline-flex shrink-0 text-gray-400 dark:text-gray-500">
                            <Zap className="fi-icon fi-size-sm" />
                        </span>
                    )}
                    {column.autofill && (
                        <span title={column.autofill} className="inline-flex shrink-0 text-gray-400 dark:text-gray-500">
                            <Sparkles className="fi-icon fi-size-sm" />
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
    bounds: CompaniesPage['limits']['width'];
    sorted: Direction | null;
    isPinned: boolean;
    isLastPin: boolean;
    isMenuOpen: boolean;
    onMenu: (header: HTMLElement) => void;
    onMenuClose: () => void;
    onMove: (step: 'left' | 'right') => void;
    onDrop: (before: number | null) => void;
    onResizing: (width: number) => void;
    onResize: (width: number) => void;
};

export function HeaderCell({ column, style, bounds, sorted, isPinned, isLastPin, isMenuOpen, onMenu, onMenuClose, onMove, onDrop, onResizing, onResize }: Props) {
    const t = useStrings();
    const id = columnId(column.name);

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
        if (!(event.target instanceof Element && event.target.closest('.column-resize-handle-bar'))) {
            onMenu(event.currentTarget);
        }
    };

    return (
        <th
            scope="col"
            aria-sort={sorted ? (sorted === 'asc' ? 'ascending' : 'descending') : 'none'}
            className={`fi-ta-resizable-header fi-ta-header-cell fi-ta-header-cell-${id}`}
            data-resizable-width=""
            data-resizable-column-id={id}
            data-column-pinned={isPinned ? '1' : '0'}
            data-column-pinned-last={isLastPin || undefined}
            data-column-title={column.kind === 'title' ? '1' : undefined}
            style={style}
            onClick={openMenu}
            onPointerDown={(event) => {
                if (event.button === 0 && event.pointerType !== 'touch' && !isPinned) {
                    startColumnDrag(event.nativeEvent, event.currentTarget, { onStart: onMenuClose, onDrop });
                }
            }}
        >
            <span className="fi-ta-resizable-label">
                <span role="button" tabIndex={0} data-pop-trigger data-column-menu-trigger aria-haspopup="menu" aria-expanded={isMenuOpen} className="fi-ta-header-cell-sort-btn" onKeyDown={press}>
                    <ColumnLabel column={column} />
                </span>
            </span>
            <button
                type="button"
                tabIndex={-1}
                aria-hidden="true"
                title={t('resize_column_hint')}
                aria-label={t('resize_column')}
                className="column-resize-handle-bar"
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
