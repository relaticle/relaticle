import { ArrowDownWideNarrow, ArrowUpDown, ChevronRight, CircleCheck, ListFilter, Rows3, type LucideIcon } from 'lucide-react';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import type { PanelId, Panels } from './open-panel';
import type { CompaniesTable } from './useCompaniesTable';

type Props = { table: CompaniesTable; panels: Panels; filterCount: number; onSelect?: () => void };

/** Everything a list can do besides its records, one line each. A line swaps this sheet for the next one. */
export function PhoneTools({ table, panels, filterCount, onSelect }: Props) {
    const t = useStrings();
    const { shown, sorts, page } = table;
    const sort = sorts[0];

    if (!panels.isOpen('tools')) {
        return null;
    }

    const lines: { icon: LucideIcon; label: string; value?: string | number; opens?: PanelId; run?: () => void }[] = [
        { opens: 'add', icon: ListFilter, label: t('filters.add'), value: filterCount || '' },
        {
            opens: 'sort',
            icon: ArrowDownWideNarrow,
            label: t('filters.sort'),
            value: sort && `${shown.find((column) => column.name === sort.column)?.label}, ${t(sort.direction === 'asc' ? 'filters.sort_ascending' : 'filters.sort_descending')}`,
        },
        { opens: 'settings', icon: Rows3, label: t('phone.fields') },
        ...(onSelect ? [{ icon: CircleCheck, label: t('ui.select'), run: onSelect }] : []),
        ...(page.can.import || page.can.export ? [{ opens: 'transfer' as const, icon: ArrowUpDown, label: t('company.pages.list.actions.import_export.label') }] : []),
    ];

    const pick = ({ opens, run }: (typeof lines)[number]) => {
        if (opens) {
            panels.show(opens);
        } else {
            panels.close('tools');
            run?.();
        }
    };

    return (
        <div className="fi-filter-part sm:hidden">
            <Popover title={t('phone.tools')} label={t('phone.tools')} role="dialog" className="fi-filter-pop" onClose={() => panels.close('tools')}>
                {lines.map((line) => (
                    <button key={line.label} type="button" className="fi-filter-item" data-pop-item onClick={() => pick(line)}>
                        <line.icon className="fi-icon fi-size-md" />
                        <span>{line.label}</span>
                        {line.value !== undefined && <span className="fi-filter-item-value">{line.value}</span>}
                        {line.opens && <ChevronRight className={`fi-icon fi-size-md ${line.value === undefined ? 'ms-auto' : ''}`} />}
                    </button>
                ))}
            </Popover>
        </div>
    );
}
