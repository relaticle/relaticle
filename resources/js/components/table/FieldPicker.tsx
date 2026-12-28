import { Check, ChevronRight, Search, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Popover } from '../Popover';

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
            <label className="fi-filter-find">
                <Search className="fi-icon fi-size-md" />
                <input
                    type="search"
                    value={find}
                    placeholder={placeholder}
                    aria-label={placeholder}
                    onChange={(event) => setFind(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (matching[0]) {
                                onPick(matching[0]);
                            }
                        }
                    }}
                />
            </label>
            <div role="listbox" aria-label={label} className="fi-filter-options">
                {matching.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        tabIndex={0}
                        role="option"
                        className="fi-filter-item"
                        data-pop-item
                        aria-selected={marksChosen ? item.key === chosen : undefined}
                        onClick={() => onPick(item)}
                    >
                        <PathIcon d={item.icon} />
                        <span className="fi-filter-label">{item.label}</span>
                        {marksChosen && item.key === chosen && <Check className="fi-menu-check fi-icon fi-size-md" />}
                    </button>
                ))}
                {showsExtra && (
                    <div>
                        <div className="fi-filter-rule" aria-hidden="true" />
                        <button type="button" tabIndex={0} role="option" className="fi-filter-item" data-pop-item onClick={extra.onPick}>
                            <Trash2 className="fi-icon fi-size-md" />
                            <span>{extra.label}</span>
                        </button>
                    </div>
                )}
                {matching.length === 0 && !showsExtra && <p className="fi-menu-empty">{t('filters.no_field')}</p>}
            </div>
        </>
    );
}

type PickerProps = SearchListProps<Choice> & { active?: { id: number; label: string }[]; onOpenChip?: (id: number) => void; onClose: () => void; onBack?: () => void };

export function FieldPicker({ active = [], onOpenChip, onClose, onBack, ...list }: PickerProps) {
    const t = useStrings();
    const inUse: ReactNode = active.length > 0 && (
        <div className="fi-phone-filters-on sm:hidden" role="group" aria-label={t('phone.filters_on')}>
            {active.map((chip) => (
                <button key={chip.id} type="button" tabIndex={0} className="fi-filter-item" onClick={() => onOpenChip?.(chip.id)}>
                    <Check className="fi-icon fi-size-md" />
                    <span className="truncate">{chip.label}</span>
                    <ChevronRight className="fi-icon fi-size-md ms-auto" />
                </button>
            ))}
            <div className="fi-filter-rule" aria-hidden="true" />
        </div>
    );

    return (
        <Popover title={t('filters.add')} className="fi-filter-pop fi-filter-pop-picker" onClose={onClose} onBack={onBack}>
            {inUse}
            <SearchList {...list} />
        </Popover>
    );
}
