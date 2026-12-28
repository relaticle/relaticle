import { Check, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { useStrings } from '../../lib/strings';
import { IconButton, MenuItem } from '../ui';
import type { Column } from './types';

type Props = { columns: Column[]; itemLabel: string; onPick: (column: Column) => void; onBack?: () => void; onCreate?: () => void; createsInSteps?: boolean };

/** A search box over the columns the table does not show. */
export function HiddenColumns({ columns, itemLabel, onPick, onBack, onCreate, createsInSteps = false }: Props) {
    const t = useStrings();
    const [query, setQuery] = useState('');
    const matching = columns.filter((column) => column.label.toLowerCase().includes(query.trim().toLowerCase()));
    const search = t('views.search_attributes', { entity: t('company.label') });

    return (
        <div className="fi-view-settings-view">
            <div className="fi-view-settings-search">
                {onBack && <IconButton icon={ChevronLeft} label={t('views.back')} onClick={onBack} />}
                <input
                    type="search"
                    value={query}
                    autoComplete="off"
                    placeholder={search}
                    aria-label={search}
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();

                            if (matching[0]) {
                                onPick(matching[0]);
                            }
                        }
                    }}
                />
            </div>
            <div className="fi-view-settings-scroll">
                <div className="fi-dropdown-list">
                    {matching.map((column) => (
                        <MenuItem key={column.name} role="button" aria-label={t(itemLabel, { column: column.label })} onClick={() => onPick(column)}>
                            <span className="fi-view-settings-label">{column.label}</span>
                        </MenuItem>
                    ))}
                </div>
                {matching.length === 0 && (
                    <p className="fi-menu-empty fi-view-settings-note">
                        {columns.length === 0 && <Check className="fi-icon fi-size-md" />}
                        {t(columns.length === 0 ? 'views.all_attributes_in_view' : 'views.no_attribute_matches')}
                    </p>
                )}
            </div>
            {onCreate && (
                <div className="fi-dropdown-list fi-view-settings-footer">
                    <MenuItem icon={Plus} role="button" tabIndex={0} onClick={onCreate}>
                        <span className="fi-view-settings-add">
                            {t('views.create_attribute')}
                            {createsInSteps && <ChevronRight className="fi-icon fi-view-settings-add-chevron" />}
                        </span>
                    </MenuItem>
                </div>
            )}
        </div>
    );
}
