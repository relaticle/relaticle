import { ArrowDownWideNarrow, ArrowUpNarrowWide, ChevronDown, CircleHelp, GripVertical, Plus, X } from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { itemLook, Panel, PanelRule, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { SearchList } from './FieldPicker';
import type { Column, Sort } from './types';

type Props = {
    columns: Column[];
    sorts: Sort[];
    helpUrl: string;
    isOpen: boolean;
    onOpen: () => void;
    onClose: () => void;
    onBack?: () => void;
    onChange: (sorts: Sort[]) => void;
};

const control = (column: string, name: string) => `[data-sort-row="${CSS.escape(column)}"] [data-sort-${name}]`;

export function SortControl({ columns, sorts, helpUrl, isOpen, onOpen, onClose, onBack, onChange }: Props) {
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

    const step = isPicking ? 'pick' : 'list';

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen, onClose, onBack: back })}>
            <PopoverTrigger
                className={cn(ghostLook, first && setLook)}
                aria-label={first ? t(sorts.length > 1 ? 'filters.sort_set_more' : 'filters.sort_set', { column: labelOf(first.column), direction: directionOf(first), count: sorts.length - 1 }) : t('filters.sort')}
            >
                <DirectionIcon direction={first?.direction ?? 'desc'} />
                {first ? (
                    <span className="inline-flex min-w-0 gap-1">
                        <span className="font-normal text-muted-foreground">{t('filters.sorted_by')}</span>
                        <span className="truncate">{labelOf(first.column)}</span>
                        {sorts.length > 1 && <span className="font-normal text-muted-foreground">{t('filters.sort_more', { count: sorts.length - 1 })}</span>}
                    </span>
                ) : (
                    t('filters.sort')
                )}
            </PopoverTrigger>
            <Panel step={step} title={t('filters.sort_by')} role="dialog" sideOffset={6} className={cn('overflow-hidden', isPicking ? 'min-w-70' : 'w-104')} onClose={onClose} onBack={back}>
                <div data-sort-pop="" className="flex min-h-0 flex-col overflow-y-auto">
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
                            <div className="flex flex-col gap-1 p-1">
                                {order.flatMap((name) => sorts.find((sort) => sort.column === name) ?? []).map((sort) => (
                                    <div key={sort.column} className="flex items-center gap-1.5 bg-popover" data-drag-key={sort.column} data-sort-row={sort.column}>
                                        <button
                                            type="button"
                                            tabIndex={0}
                                            className={cn(squareLook, 'cursor-grab touch-none')}
                                            data-panel-item=""
                                            data-sort-grip=""
                                            aria-label={t('filters.sort_move', { column: labelOf(sort.column) })}
                                            onPointerDown={start(sort.column)}
                                            onKeyDown={(event) => move(event, sort)}
                                        >
                                            <GripVertical className="size-menu-icon" />
                                        </button>
                                        <Button variant="outline" className={cn(selectLook, 'flex-1')} data-panel-item="" data-sort-field="" aria-label={t('filters.sort_field', { column: labelOf(sort.column) })} onClick={() => setPicking({ replaces: sort.column })}>
                                            <PathIcon d={columns.find((column) => column.name === sort.column)?.icon ?? ''} />
                                            <span className="truncate">{labelOf(sort.column)}</span>
                                            <ChevronDown className="ml-auto max-sm:hidden" />
                                        </Button>
                                        <Button
                                            variant="outline"
                                            className={cn(selectLook, 'w-36 shrink-0 max-sm:w-auto')}
                                            data-panel-item=""
                                            aria-label={t('filters.sort_direction', { column: labelOf(sort.column), direction: directionOf(sort) })}
                                            onClick={() => onChange(sorts.map((other) => (other === sort ? { ...sort, direction: sort.direction === 'asc' ? 'desc' : 'asc' } : other)))}
                                        >
                                            <DirectionIcon direction={sort.direction} />
                                            <span className="max-sm:hidden">{t(sort.direction === 'asc' ? 'filters.sort_ascending_label' : 'filters.sort_descending_label')}</span>
                                        </Button>
                                        <button type="button" tabIndex={0} className={squareLook} data-panel-item="" data-sort-remove="" aria-label={t('filters.sort_remove', { column: labelOf(sort.column) })} onClick={() => remove(sort)}>
                                            <X className="size-menu-icon" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                            {sorts.length < columns.length && (
                                <Button variant="outline" className={cn(selectLook, 'mx-1 mb-1 gap-1.5 self-start')} data-panel-item="" onClick={() => setPicking({ replaces: null })}>
                                    <Plus />
                                    {t('filters.sort_add')}
                                </Button>
                            )}
                            <PanelRule />
                            <ButtonLink variant="ghost" href={helpUrl} target="_blank" rel="noopener" data-panel-item="" className={cn(itemLook, 'text-muted-foreground')}>
                                <CircleHelp />
                                {t('filters.sort_learn')}
                            </ButtonLink>
                        </>
                    )}
                </div>
            </Panel>
        </Popover>
    );
}

// The dashed buttons of the filter bar. A phone has them in its own menu.
export const ghostLook =
    'inline-flex h-7 tablet:h-11 tablet:min-w-11 tablet:justify-center shrink-0 items-center gap-1.5 rounded-lg border border-dashed border-gray-300 px-2 text-sm font-medium whitespace-nowrap text-muted-foreground outline-none hover:bg-muted hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-muted aria-expanded:text-gray-700 max-sm:hidden dark:border-white/15 dark:hover:text-gray-200 dark:aria-expanded:text-gray-200 [&_svg]:size-4 [&_svg]:shrink-0';

// The same button once it holds a choice.
export const setLook = 'border-transparent bg-background text-gray-700 ring-1 ring-gray-950/10 dark:border-transparent dark:bg-gray-900 dark:text-gray-200 dark:ring-white/15';

const squareLook = 'flex size-menu-row shrink-0 items-center justify-center rounded-menu-item text-gray-400 outline-none hover:bg-muted hover:text-gray-700 focus-visible:bg-muted max-sm:h-10 dark:text-gray-500 dark:hover:text-gray-200';
const selectLook = 'h-menu-row min-w-0 justify-start gap-2 font-normal max-sm:h-10 max-sm:text-base';

const DirectionIcon = ({ direction }: { direction: Sort['direction'] }) => (direction === 'asc' ? <ArrowUpNarrowWide /> : <ArrowDownWideNarrow />);
