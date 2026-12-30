import { ArrowDownWideNarrow, ArrowUpDown, ChevronRight, CircleCheck, Layers, ListFilter, Rows3, type LucideIcon } from 'lucide-react';
import { Popover } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, whenChanged } from '../Panel';
import { groupOf } from './groups';
import type { PanelId, Panels } from './open-panel';
import type { RecordTable } from './useRecordTable';

type Props = { table: RecordTable; panels: Panels; filterCount: number; onSelect?: () => void };

export function PhoneTools({ table, panels, filterCount, onSelect }: Props) {
    const t = useStrings();
    const { shown, sorts, page } = table;
    const sort = sorts[0];

    const lines: { icon: LucideIcon; label: string; value?: string | number; opens?: PanelId; run?: () => void }[] = [
        { opens: 'add', icon: ListFilter, label: t('filters.add'), value: filterCount || '' },
        {
            opens: 'sort',
            icon: ArrowDownWideNarrow,
            label: t('filters.sort'),
            value: sort && `${shown.find((column) => column.name === sort.column)?.label}, ${t(sort.direction === 'asc' ? 'filters.sort_ascending' : 'filters.sort_descending')}`,
        },
        ...(page.groups.length > 0 ? [{ opens: 'group' as const, icon: Layers, label: t('filters.group'), value: page.groups.find((group) => group.key === groupOf(table.state)?.key)?.label ?? '' }] : []),
        { opens: 'settings', icon: Rows3, label: t('phone.fields') },
        ...(onSelect ? [{ icon: CircleCheck, label: t('ui.select'), run: onSelect }] : []),
        ...(page.can.import || page.can.export ? [{ opens: 'transfer' as const, icon: ArrowUpDown, label: t('resource.pages.list.actions.import_export.label') }] : []),
    ];

    const pick = ({ opens, run }: (typeof lines)[number]) => {
        if (opens) {
            panels.show(opens);
        } else {
            panels.close('tools');
            run?.();
        }
    };

    const close = () => panels.close('tools');

    return (
        <Popover open={panels.isOpen('tools')} onOpenChange={whenChanged({ onClose: close })}>
            <Panel title={t('phone.tools')} role="dialog" anchor={document.body} className="sm:hidden" onClose={close}>
                {lines.map((line) => (
                    <PanelItem key={line.label} onClick={() => pick(line)}>
                        <line.icon />
                        {line.label}
                        {line.value !== undefined && <span className="ml-auto min-w-0 truncate text-muted-foreground">{line.value}</span>}
                        {line.opens && <ChevronRight className={line.value === undefined ? 'ml-auto' : ''} />}
                    </PanelItem>
                ))}
            </Panel>
        </Popover>
    );
}
