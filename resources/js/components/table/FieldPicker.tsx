import { Check, ChevronRight, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, PanelNote, PanelRule, PanelSearch } from '../Panel';
import { PathIcon } from '../PathIcon';

const MAX_RESULTS = 200;

export type Choice = { key: string; label: string; icon: string };

type SearchListProps<Item extends Choice> = {
    items: Item[];
    label: string;
    placeholder: string;
    chosen?: string | null;
    marksChosen?: boolean;
    extra?: { label: string; onPick: () => void };
    onPick: (item: Item) => void;
};

export function SearchList<Item extends Choice>({ items, label, placeholder, chosen = null, marksChosen = true, extra, onPick }: SearchListProps<Item>) {
    const t = useStrings();
    const [find, setFind] = useState('');
    const matches = (text: string) => text.toLowerCase().includes(find.trim().toLowerCase());
    const matching = items.filter((item) => matches(item.label)).slice(0, MAX_RESULTS);
    const showsExtra = extra !== undefined && matches(extra.label);

    return (
        <>
            <PanelSearch label={placeholder} value={find} onSearch={setFind} onEnter={() => (matching[0] ? onPick(matching[0]) : showsExtra && extra.onPick())} />
            <div role="listbox" aria-label={label} className="min-h-0 overflow-y-auto overscroll-contain">
                {matching.map((item) => (
                    <PanelItem key={item.key} role="option" aria-selected={marksChosen ? item.key === chosen : undefined} isChosen={marksChosen && item.key === chosen} onClick={() => onPick(item)}>
                        <PathIcon d={item.icon} />
                        <span className="truncate">{item.label}</span>
                    </PanelItem>
                ))}
                {showsExtra && (
                    <>
                        <PanelRule />
                        <PanelItem role="option" onClick={extra.onPick}>
                            <Trash2 />
                            {extra.label}
                        </PanelItem>
                    </>
                )}
                {matching.length === 0 && !showsExtra && <PanelNote>{t('filters.no_field')}</PanelNote>}
            </div>
        </>
    );
}

type PickerProps = SearchListProps<Choice> & { active?: { id: number; label: string }[]; onOpenChip?: (id: number) => void; onClose: () => void; onBack?: () => void };

export function FieldPicker({ active = [], onOpenChip, onClose, onBack, ...list }: PickerProps) {
    const t = useStrings();

    return (
        <Panel title={t('filters.add')} label={list.label} sideOffset={6} className="min-w-70 overflow-hidden" onClose={onClose} onBack={onBack}>
            {active.length > 0 && (
                <div role="group" aria-label={t('phone.filters_on')} className="shrink-0 sm:hidden">
                    {active.map((chip) => (
                        <PanelItem key={chip.id} onClick={() => onOpenChip?.(chip.id)}>
                            <Check />
                            <span className="truncate">{chip.label}</span>
                            <ChevronRight className="ml-auto" />
                        </PanelItem>
                    ))}
                    <PanelRule />
                </div>
            )}
            <SearchList {...list} />
        </Panel>
    );
}
