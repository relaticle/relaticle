import { ArrowDownWideNarrow, ArrowUpDown, ChevronRight, CircleCheck, Layers, ListFilter, Rows3, type LucideIcon } from 'lucide-react';
import { Popover } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { Panel, PanelItem, whenChanged } from '../Panel';
import { groupOf } from './groups';
import type { PanelId, Panels } from './open-panel';
import type { RecordTable } from './useRecordTable';

export type Tool = { icon: LucideIcon; label: string; value?: string | number; opens?: PanelId; run?: () => void };

// `tools` are what only this page can do, after the lines every list has.
type Props = { table: RecordTable; panels: Panels; filterCount: number; tools?: Tool[]; onSelect?: () => void };

export function PhoneTools({ table, panels, filterCount, tools = [], onSelect }: Props) {
    const t = useStrings();
    const { shown, sorts, page } = table;
    const sort = sorts[0];

    const lines: Tool[] = [
        { opens: 'add', icon: ListFilter, label: t('filters.add'), value: filterCount || '' },
        {
            opens: 'sort',
            icon: ArrowDownWideNarrow,
            label: t('filters.sort'),
            value: sort && `${shown.find((column) => column.name === sort.column)?.label}, ${t(sort.direction === 'asc' ? 'filters.sort_ascending' : 'filters.sort_descending')}`,
        },
        ...(page.groups.length > 0 ? [{ opens: 'group' as const, icon: Layers, label: t('filters.group'), value: page.groups.find((group) => group.key === groupOf(table.state)?.key)?.label ?? '' }] : []),
        { opens: 'settings', icon: Rows3, label: t(table.isBoard ? 'views.settings' : 'phone.fields') },
        ...tools,
        ...(onSelect ? [{ icon: CircleCheck, label: t('ui.select'), run: onSelect }] : []),
        ...(page.can.import || page.can.export ? [{ opens: 'transfer' as const, icon: ArrowUpDown, label: t('resource.pages.list.actions.import_export.label') }] : []),
    ];

    const pick = ({ opens, run }: Tool) => {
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
                {page.views.hasBoard && (
                    <div role="group" aria-label={t('phone.layout')} className="mx-2 mb-2 grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-gray-100 p-1 dark:bg-white/5">
                        {page.views.entries
                            .filter((view) => view.created === null)
                            .sort((one, other) => Number(one.isBoard) - Number(other.isBoard))
                            .map((view) => (
                                <ButtonLink
                                    key={view.key}
                                    variant="ghost"
                                    href={view.url}
                                    data-panel-item=""
                                    aria-current={view.isBoard === table.isBoard ? 'page' : undefined}
                                    className="h-11 min-w-0 truncate rounded-lg px-2 text-gray-600 aria-[current]:bg-white aria-[current]:text-gray-950 aria-[current]:shadow-sm dark:text-gray-300 dark:aria-[current]:bg-gray-700 dark:aria-[current]:text-white"
                                >
                                    {view.label}
                                </ButtonLink>
                            ))}
                    </div>
                )}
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
