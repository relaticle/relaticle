import { ChevronDown, Send, Sparkles, Trash, Undo2, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ask, changeRecords, type Change } from '../../lib/ask';
import { openAutofill } from '../../lib/autofill';
import { openExport } from '../../lib/export';
import { openMassSend } from '../../lib/mass-send';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { SheetBar } from '../SheetBar';
import type { BulkAction, DeletedMode } from './types';
import type { Selection } from './useSelection';

const ICONS: Partial<Record<BulkAction['name'], LucideIcon>> = { massSend: Send, autofillSelected: Sparkles, restore: Undo2 };
const FILLED: BulkAction['name'][] = ['massSend', 'autofillSelected'];
const IN_MORE: BulkAction['name'][] = ['delete', 'force-delete'];
const FOR_DELETED: BulkAction['name'][] = ['restore', 'force-delete'];

type Props = { actions: BulkAction[]; selection: Selection; deleted: DeletedMode; url: string; onChanged: () => void };

export function BulkBar({ actions, selection, deleted, url, onChanged }: Props) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const { ids, clear } = selection;
    const count = t('bulk_bar.selected_count', { count: ids.length });
    const fitting = actions.filter(({ name }) => (FOR_DELETED.includes(name) ? deleted !== null : name !== 'delete' || deleted !== 'only'));
    const direct = fitting.filter(({ name }) => !IN_MORE.includes(name));
    const more = fitting.filter(({ name }) => IN_MORE.includes(name));

    const run = ({ name, question }: BulkAction) => {
        if (name === 'export') {
            openExport(ids);

            return;
        }

        if (name === 'massSend') {
            void openMassSend(url, ids);

            return;
        }

        if (!question) {
            openAutofill({ ids, onDone: clear });

            return;
        }

        ask({
            ...question,
            tone: IN_MORE.includes(name) ? 'danger' : undefined,
            run: async () => {
                await changeRecords(url, name as Change, ids);
                clear();
                onChanged();
            },
        });
    };

    if (ids.length === 0) {
        return null;
    }

    return (
        <div
            role="toolbar"
            aria-label={t('bulk_bar.label')}
            className="absolute inset-x-4 bottom-6 z-30 mx-auto flex w-fit max-w-[calc(100%-2rem)] items-center gap-1.5 rounded-xl p-1.5 popover-surface max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:min-h-[calc(var(--bottom-nav-height)+env(safe-area-inset-bottom))] max-sm:w-full max-sm:max-w-none max-sm:overflow-x-auto max-sm:rounded-none max-sm:rounded-t-2xl max-sm:px-3 max-sm:pt-2 max-sm:pb-[max(0.5rem,env(safe-area-inset-bottom))] max-sm:[scrollbar-width:none]"
        >
            <Button
                variant="ghost"
                className="border-dashed border-gray-300 pl-1.5 text-gray-600 max-sm:h-11 dark:border-white/20 dark:text-gray-300"
                aria-label={`${count}. ${t('bulk_bar.clear')}`}
                onClick={() => {
                    clear();
                    focusSoon('[data-page-checkbox]');
                }}
            >
                <span className="rounded-md bg-primary-600 px-1.5 text-xs/5 font-semibold text-white tabular-nums dark:bg-primary-500">{new Intl.NumberFormat(document.documentElement.lang || undefined).format(ids.length)}</span>
                {t('bulk_bar.selected')}
                <X className="text-gray-400 dark:text-gray-500" />
            </Button>
            <span className="sr-only" role="status" aria-live="polite">
                {count}
            </span>
            {fitting.length > 0 && (
                <div className="flex shrink-0 items-center gap-1.5 border-l pl-1.5 max-sm:border-l-0 max-sm:pl-0">
                    {direct.map((action) => {
                        const Icon = ICONS[action.name];

                        return (
                            <Button key={action.name} variant={FILLED.includes(action.name) ? 'default' : 'outline'} className="gap-1 max-sm:h-11" onClick={() => run(action)}>
                                {Icon && <Icon />}
                                {action.label}
                            </Button>
                        );
                    })}
                    {more.length > 0 && (
                        <DropdownMenu modal={false} open={isOpen} onOpenChange={setIsOpen}>
                            <DropdownMenuTrigger render={<Button variant="outline" className="gap-1 max-sm:h-11" />}>
                                {t('bulk_bar.more')}
                                <ChevronDown />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" sideOffset={8} aria-label={t('bulk_bar.more')} heading={<SheetBar title={t('bulk_bar.more')} onClose={() => setIsOpen(false)} />}>
                                {more.map((action) => (
                                    <DropdownMenuItem key={action.name} variant="destructive" onClick={() => run(action)}>
                                        <Trash />
                                        {action.label}
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>
            )}
        </div>
    );
}
