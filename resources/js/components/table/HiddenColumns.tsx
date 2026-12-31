import { Check, ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';
import { PanelItem, PanelNote, PanelSearch } from '../Panel';
import { PathIcon } from '../PathIcon';
import type { Column } from './types';

type Props = { columns: Column[]; itemLabel: string; onPick: (column: Column) => void; onBack?: () => void; onCreate?: () => void; createsInSteps?: boolean };

export const panelFooter = '-mx-1 mt-1 shrink-0 border-t border-(--border-subtle) px-1 pt-1';

export function BackButton({ onBack }: { onBack: () => void }) {
    const t = useStrings();

    return (
        <Button variant="ghost" size="icon" aria-label={t('views.back')} title={t('views.back')} onClick={onBack}>
            <ChevronLeft className="text-muted-foreground" />
        </Button>
    );
}

export function HiddenColumns({ columns, itemLabel, onPick, onBack, onCreate, createsInSteps = false }: Props) {
    const t = useStrings();
    const [query, setQuery] = useState('');
    const matching = columns.filter((column) => column.label.toLowerCase().includes(query.trim().toLowerCase()));

    return (
        <>
            <PanelSearch
                label={t('views.search_attributes', { entity: t('resource.label') })}
                value={query}
                before={onBack ? <BackButton onBack={onBack} /> : <></>}
                className={onBack ? 'gap-0 pl-1' : undefined}
                onSearch={setQuery}
                onEnter={() => matching[0] && onPick(matching[0])}
            />
            <div className="min-h-0 flex-1 overflow-y-auto">
                {matching.map((column) => (
                    <PanelItem key={column.name} aria-label={t(itemLabel, { column: column.label })} onClick={() => onPick(column)}>
                        <PathIcon d={column.icon} />
                        <span className="truncate">{column.label}</span>
                    </PanelItem>
                ))}
                {matching.length === 0 && (
                    <PanelNote className="flex items-center gap-2">
                        {columns.length === 0 && <Check className="size-menu-icon" />}
                        {t(columns.length === 0 ? 'views.all_attributes_in_view' : 'views.no_attribute_matches')}
                    </PanelNote>
                )}
            </div>
            {onCreate && (
                <div className={panelFooter}>
                    <PanelItem onClick={onCreate}>
                        <Plus />
                        {t('views.create_attribute')}
                        {createsInSteps && <ChevronRight className="ml-auto" />}
                    </PanelItem>
                </div>
            )}
        </>
    );
}
