import { ChevronDown, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { cn } from 'cn';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, PanelNote, PanelSearch } from '../Panel';
import { itemsOf } from './items';
import { Warning } from './parts';
import { useDraft, type ValueProps } from './ReviewRow';

const SEARCH_FROM = 6;

// The options a value names. What names no option stands first in red, until it is unticked.
export function ChoiceValue({ row, column, onSave }: ValueProps) {
    const t = useStrings();
    const { value: chosen, setDraft, flush } = useDraft(itemsOf(row.value), (items) => onSave(items.join(', ')));
    const [isOpen, setIsOpen] = useState(false);
    const [find, setFind] = useState('');
    const labelOf = (value: string) => column.options.find((option) => option.value === value)?.label ?? value;
    const unknown = chosen.filter((value) => !column.options.some((option) => option.value === value)).map((value) => ({ value, label: value }));
    const matching = [...unknown, ...column.options].filter((option) => option.label.toLowerCase().includes(find.trim().toLowerCase()));

    const change = (open: boolean) => {
        setIsOpen(open);
        setFind('');

        if (!open) {
            flush();
        }
    };

    return (
        <>
            {row.hint && <Warning text={row.hint} className="ml-2" />}
            <Popover open={isOpen} onOpenChange={change}>
                <PopoverTrigger aria-haspopup="listbox" aria-label={[row.raw, ...chosen.map(labelOf)].join(', ')} className={triggerLook}>
                    <span className={cn('min-w-0 flex-1 truncate', chosen.length > 0 ? 'text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400')} title={chosen.map(labelOf).join(', ')}>
                        {chosen.map(labelOf).join(', ') || t(row.hint ? 'review.select_to_fix' : 'review.select')}
                    </span>
                    <ChevronDown className={cn('size-3.5 shrink-0 text-gray-400 transition-transform duration-150', isOpen && 'rotate-180')} />
                </PopoverTrigger>
                <Panel title={row.raw} role="dialog" sideOffset={4} className="w-(--anchor-width) overflow-hidden max-sm:w-auto" onClose={() => change(false)}>
                    {column.options.length + unknown.length >= SEARCH_FROM && <PanelSearch label={t('review.search')} aria-label={t('review.search_options')} value={find} onSearch={setFind} />}
                    <div role="listbox" aria-multiselectable="true" aria-label={row.raw} className="min-h-0 overflow-y-auto overscroll-contain">
                        {matching.map((option) => {
                            const isChosen = chosen.includes(option.value);

                            return (
                                <PanelItem key={option.value} role="option" aria-selected={isChosen} isChosen={isChosen} onClick={() => setDraft(isChosen ? chosen.filter((value) => value !== option.value) : [...chosen, option.value])}>
                                    {unknown.includes(option) ? (
                                        <span title={row.itemErrors[option.value]} className={cn(itemLook, wrongLook)}>
                                            <TriangleAlert className="size-3 text-current" />
                                            <span className="truncate">{option.label}</span>
                                        </span>
                                    ) : (
                                        <span className="truncate">{option.label}</span>
                                    )}
                                </PanelItem>
                            );
                        })}
                        {matching.length === 0 && <PanelNote>{t('review.no_options')}</PanelNote>}
                    </div>
                </Panel>
            </Popover>
        </>
    );
}

export const triggerLook = 'flex min-h-7 min-w-0 flex-1 items-center gap-2 rounded px-2 py-1 text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring tablet:min-h-11 max-sm:min-h-12 max-sm:text-base';
export const itemLook = 'inline-flex max-w-full min-w-0 items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium';
export const wrongLook = 'bg-danger-50 text-danger-700 dark:bg-danger-950/50 dark:text-danger-400';
