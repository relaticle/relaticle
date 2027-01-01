import { ArrowDownWideNarrow, ArrowUpNarrowWide, Layers, X } from 'lucide-react';
import { cn } from 'cn';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, PanelRule, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { groupOf } from './groups';
import { ghostLook, setLook } from './SortControl';
import type { RecordTable } from './useRecordTable';

type Props = { table: RecordTable; isOpen: boolean; onOpen: () => void; onClose: () => void; onBack?: () => void };

export function GroupControl({ table, isOpen, onOpen, onClose, onBack }: Props) {
    const t = useStrings();
    const { groups } = table.page;
    const chosen = groupOf(table.state);
    const label = groups.find((group) => group.key === chosen?.key)?.label;
    const isAscending = chosen?.direction !== 'desc';
    const group = (key: string, direction: 'asc' | 'desc') => table.change({ grouping: `${key}:${direction}` });

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen, onClose, onBack })}>
            <PopoverTrigger
                data-filter-group=""
                aria-haspopup="menu"
                className={cn(ghostLook, chosen && setLook)}
                aria-label={chosen ? t('filters.group_set', { group: label ?? '', direction: t(isAscending ? 'filters.sort_ascending' : 'filters.sort_descending') }) : t('filters.group')}
            >
                {!chosen && <Layers />}
                {chosen && (isAscending ? <ArrowUpNarrowWide /> : <ArrowDownWideNarrow />)}
                {label ?? t('filters.group')}
            </PopoverTrigger>
            <Panel title={t('filters.group_by')} role="menu" sideOffset={6} onClose={onClose} onBack={onBack}>
                {groups.map(({ key, label, icon }) => (
                    <PanelItem key={key} role="menuitemradio" aria-checked={key === chosen?.key} isChosen={key === chosen?.key} onClick={() => group(key, key === chosen?.key && isAscending ? 'desc' : 'asc')}>
                        <PathIcon d={icon} />
                        {label}
                    </PanelItem>
                ))}
                {chosen && (
                    <>
                        <PanelRule />
                        <PanelItem role="menuitem" onClick={() => group(chosen.key, isAscending ? 'desc' : 'asc')}>
                            {isAscending ? <ArrowDownWideNarrow /> : <ArrowUpNarrowWide />}
                            {t(isAscending ? 'filters.sort_flip_to_descending' : 'filters.sort_flip_to_ascending')}
                        </PanelItem>
                        <PanelItem
                            role="menuitem"
                            className="text-destructive hover:text-destructive [&_svg]:text-destructive!"
                            onClick={() => {
                                onClose();
                                table.change({ grouping: null });
                            }}
                        >
                            <X />
                            {t('filters.group_clear')}
                        </PanelItem>
                    </>
                )}
            </Panel>
        </Popover>
    );
}
