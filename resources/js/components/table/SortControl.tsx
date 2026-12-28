import { ArrowDownWideNarrow, ArrowUpNarrowWide, ChevronDown, CircleHelp, GripVertical, Plus, X } from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Popover } from '../Popover';
import { SearchList } from './FieldPicker';
import type { Column, Sort } from './types';

type Props = {
    columns: Column[];
    sorts: Sort[];
    helpUrl: string;
    isOpen: boolean;
    onToggle: () => void;
    onClose: () => void;
    onBack?: () => void;
    onChange: (sorts: Sort[]) => void;
};

const control = (column: string, name: string) => `[data-sort-row="${CSS.escape(column)}"] [data-sort-${name}]`;

export function SortControl({ columns, sorts, helpUrl, isOpen, onToggle, onClose, onBack, onChange }: Props) {
    const t = useStrings();
    const [picking, setPicking] = useState<{ replaces: string | null } | null>(null);
    const [wasOpen, setWasOpen] = useState(isOpen);
    const labelOf = (name: string) => columns.find((column) => column.name === name)?.label ?? name;
    const directionOf = (sort: Sort) => t(sort.direction === 'asc' ? 'filters.sort_ascending' : 'filters.sort_descending');
    const first = sorts[0];
    const { order, start } = useDragOrder(
        sorts.map((sort) => sort.column),
        (keys) => onChange(keys.flatMap((key) => sorts.find((sort) => sort.column === key) ?? [])),
    );

    if (wasOpen !== isOpen) {
        setWasOpen(isOpen);
        setPicking(null);
    }

    const replaced = picking?.replaces ?? null;
    const isPicking = picking !== null || sorts.length === 0;
    const free = columns.filter((column) => column.name === replaced || !sorts.some((sort) => sort.column === column.name));

    const pick = (name: string) => {
        onChange(replaced === null ? [...sorts, { column: name, direction: 'asc' }] : sorts.map((sort) => (sort.column === replaced ? { ...sort, column: name } : sort)));
        setPicking(null);
        focusSoon(control(name, 'field'));
    };

    const move = (event: KeyboardEvent, sort: Sort) => {
        const step = { ArrowUp: -1, ArrowDown: 1 }[event.key];
        const to = sorts.indexOf(sort) + (step ?? 0);

        if (step === undefined) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (to >= 0 && to < sorts.length) {
            const next = sorts.filter((other) => other !== sort);

            next.splice(to, 0, sort);
            onChange(next);
            focusSoon(control(sort.column, 'grip'));
        }
    };

    const remove = (sort: Sort) => {
        const next = sorts.filter((other) => other !== sort);
        const neighbour = next[Math.min(sorts.indexOf(sort), next.length - 1)];

        onChange(next);
        focusSoon(neighbour ? control(neighbour.column, 'remove') : '[data-sort-pop] input');
    };

    const back = picking !== null && sorts.length > 0 ? () => { setPicking(null); focusSoon(control(replaced ?? first?.column ?? '', 'field')); } : onBack;

    return (
        <div className="fi-filter-part">
            <button
                type="button"
                tabIndex={0}
                data-pop-trigger
                aria-haspopup="dialog"
                aria-expanded={isOpen}
                aria-label={first ? t(sorts.length > 1 ? 'filters.sort_set_more' : 'filters.sort_set', { column: labelOf(first.column), direction: directionOf(first), count: sorts.length - 1 }) : t('filters.sort')}
                className={`fi-filter-ghost ${first ? 'fi-set' : ''} ${isOpen ? 'fi-open' : ''}`}
                onClick={onToggle}
            >
                {first?.direction === 'asc' ? <ArrowUpNarrowWide className="fi-icon fi-size-md" /> : <ArrowDownWideNarrow className="fi-icon fi-size-md" />}
                {first ? (
                    <span className="inline-flex min-w-0 gap-1 max-sm:hidden">
                        <span className="fi-filter-muted">{t('filters.sorted_by')}</span>
                        <span className="fi-filter-sorted-column">{labelOf(first.column)}</span>
                        {sorts.length > 1 && <span className="fi-filter-muted">{t('filters.sort_more', { count: sorts.length - 1 })}</span>}
                    </span>
                ) : (
                    <span className="max-sm:hidden">{t('filters.sort')}</span>
                )}
            </button>

            {isOpen && (
                <Popover key={isPicking ? 'pick' : 'list'} title={t('filters.sort_by')} role="dialog" label={t('filters.sort_by')} className={`fi-filter-pop ${isPicking ? 'fi-filter-pop-picker' : ''}`} onClose={onClose} onBack={back}>
                    <div data-sort-pop className={isPicking ? 'fi-filter-searchable' : 'fi-filter-sorts'}>
                        {isPicking ? (
                            <SearchList
                                items={free.map((column) => ({ key: column.name, label: column.label, icon: column.icon }))}
                                chosen={replaced}
                                label={t('filters.sort_by')}
                                placeholder={t('filters.find_sort')}
                                onPick={(item) => pick(item.key)}
                            />
                        ) : (
                            <>
                                <div className="fi-filter-sort-list">
                                    {order.flatMap((name) => sorts.find((sort) => sort.column === name) ?? []).map((sort) => (
                                        <div key={sort.column} className="fi-filter-sort-row" data-drag-key={sort.column} data-sort-row={sort.column}>
                                            <button
                                                type="button"
                                                tabIndex={0}
                                                className="fi-filter-sort-grip touch-none"
                                                data-pop-item
                                                data-sort-grip
                                                aria-label={t('filters.sort_move', { column: labelOf(sort.column) })}
                                                onPointerDown={start(sort.column)}
                                                onKeyDown={(event) => move(event, sort)}
                                            >
                                                <GripVertical className="fi-icon fi-size-md" />
                                            </button>
                                            <button
                                                type="button"
                                                tabIndex={0}
                                                className="fi-filter-sort-select fi-filter-sort-field"
                                                data-pop-item
                                                data-sort-field
                                                aria-label={t('filters.sort_field', { column: labelOf(sort.column) })}
                                                onClick={() => setPicking({ replaces: sort.column })}
                                            >
                                                <PathIcon d={columns.find((column) => column.name === sort.column)?.icon ?? ''} />
                                                <span className="fi-filter-label">{labelOf(sort.column)}</span>
                                                <ChevronDown className="fi-filter-sort-chevron fi-icon fi-size-md" />
                                            </button>
                                            <button
                                                type="button"
                                                tabIndex={0}
                                                className="fi-filter-sort-select fi-filter-sort-direction"
                                                data-pop-item
                                                aria-label={t('filters.sort_direction', { column: labelOf(sort.column), direction: directionOf(sort) })}
                                                onClick={() => onChange(sorts.map((other) => (other === sort ? { ...sort, direction: sort.direction === 'asc' ? 'desc' : 'asc' } : other)))}
                                            >
                                                {sort.direction === 'asc' ? <ArrowUpNarrowWide className="fi-icon fi-size-md" /> : <ArrowDownWideNarrow className="fi-icon fi-size-md" />}
                                                <span>{t(sort.direction === 'asc' ? 'filters.sort_ascending_label' : 'filters.sort_descending_label')}</span>
                                            </button>
                                            <button type="button" tabIndex={0} className="fi-filter-sort-remove" data-pop-item data-sort-remove aria-label={t('filters.sort_remove', { column: labelOf(sort.column) })} onClick={() => remove(sort)}>
                                                <X className="fi-icon fi-size-md" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                                {sorts.length < columns.length && (
                                    <button type="button" tabIndex={0} className="fi-filter-sort-add" data-pop-item onClick={() => setPicking({ replaces: null })}>
                                        <Plus className="fi-icon fi-size-md" />
                                        {t('filters.sort_add')}
                                    </button>
                                )}
                                <div className="fi-filter-rule" aria-hidden="true" />
                                <a href={helpUrl} target="_blank" rel="noopener" className="fi-filter-item fi-filter-sort-learn" data-pop-item>
                                    <CircleHelp className="fi-icon fi-size-md" />
                                    <span>{t('filters.sort_learn')}</span>
                                </a>
                            </>
                        )}
                    </div>
                </Popover>
            )}
        </div>
    );
}
