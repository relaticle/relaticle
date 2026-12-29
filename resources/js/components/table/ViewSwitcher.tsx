import { router } from '@inertiajs/react';
import { cn } from 'cn';
import { ArrowDown, ArrowUp, ChevronDown, Copy, EllipsisVertical, Pencil, Plus, Table2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Dialog, TextField } from '../Dialog';
import { actionText, Panel, PanelItem, PanelNote, PanelSearch, whenChanged } from '../Panel';
import { SheetBar } from '../SheetBar';
import { panelFooter } from './HiddenColumns';
import type { ViewEntry } from './types';
import type { CompaniesTable } from './useCompaniesTable';

type Step = { kind: 'create' } | { kind: 'rename' | 'delete'; view: ViewEntry };
type Props = { table: CompaniesTable; isOpen: boolean; onOpen: () => void; onClose: () => void };

export const BUILT_IN = 'list';
const actionsOf = (key: string) => `[data-drag-key="${CSS.escape(key)}"] [data-view-actions]`;

export function ViewSwitcher({ table, isOpen, onOpen, onClose }: Props) {
    const t = useStrings();
    const [step, setStep] = useState<Step | null>(null);
    const { entries, active } = table.page.views;
    const current = entries.find((entry) => entry.key === (active ?? BUILT_IN));

    const begin = (next: Step) => {
        onClose();
        setStep(next);
    };

    return (
        <>
            <Popover open={isOpen} onOpenChange={whenChanged({ onOpen, onClose })}>
                <PopoverTrigger aria-haspopup="menu" aria-label={t('views.switch', { name: current?.label ?? '' })} title={current?.label} render={<Button variant="outline" className="gap-1 max-sm:hidden" />}>
                    <Tile />
                    <span className="max-w-56 truncate">{current?.label}</span>
                    <ChevronDown className="-mr-0.5" />
                </PopoverTrigger>
                <Panel title={t('phone.views')} role="menu" className="w-80 overflow-hidden has-[[data-view-actions][aria-expanded=true]]:max-sm:invisible" onClose={onClose}>
                    <Views table={table} current={current} onClose={onClose} onStep={begin} />
                </Panel>
            </Popover>
            {step && <ViewDialog table={table} step={step} onClose={() => setStep(null)} />}
        </>
    );
}

const Tile = () => (
    <span className="flex size-5 shrink-0 items-center justify-center rounded-md bg-success-500 text-white dark:bg-success-600">
        <Table2 className="size-3.5 text-white" />
    </span>
);

type ViewsProps = { table: CompaniesTable; current?: ViewEntry; onClose: () => void; onStep: (step: Step) => void };

function Views({ table, current, onClose, onStep }: ViewsProps) {
    const t = useStrings();
    const [query, setQuery] = useState('');
    const [moved, setMoved] = useState<string[] | null>(null);
    const { views, urls } = table.page;
    const keys = moved ?? views.entries.map((entry) => entry.key);

    const reorder = (next: string[]) => {
        setMoved(next);
        table.write((visit) =>
            router.put(
                `${urls.list}/views/order`,
                { order: next },
                {
                    ...visit,
                    onFinish: () => {
                        visit.onFinish();
                        setMoved((latest) => (latest === next ? null : latest));
                    },
                },
            ),
        );
    };

    const { order, start } = useDragOrder(keys, reorder);
    const isSearching = query !== '';
    const matching = order.flatMap((key) => views.entries.find((entry) => entry.key === key && entry.label.toLowerCase().includes(query.toLowerCase())) ?? []);

    const move = (key: string, by: number) => {
        const next = keys.filter((other) => other !== key);

        next.splice(keys.indexOf(key) + by, 0, key);
        reorder(next);
        focusSoon(actionsOf(key));
    };

    const copy = (view: ViewEntry) => {
        onClose();
        table.write((visit) => router.post(`${urls.list}/views/${view.key}/copy`, {}, visit));
    };

    return (
        <>
            <PanelSearch label={t('views.search')} value={query} onSearch={setQuery} />
            <div className="min-h-0 flex-1 overflow-y-auto">
                {matching.map((view) => (
                    <div key={view.key} data-drag-key={view.key} className="group/view flex items-center rounded-menu-item pr-1 hover:bg-muted has-focus-visible:bg-muted has-aria-expanded:bg-muted">
                        <PanelItem
                            role="menuitem"
                            aria-current={view === current || undefined}
                            isChosen={view === current}
                            className={cn('min-w-0 flex-1 bg-transparent!', actionText, !isSearching && 'cursor-grab')}
                            onPointerDown={isSearching ? undefined : start(view.key)}
                            onClick={() => {
                                onClose();
                                table.openView(view.key);
                            }}
                        >
                            <Tile />
                            <span className="min-w-0 truncate" title={view.label}>
                                {view.label}
                            </span>
                        </PanelItem>
                        <ViewActions
                            view={view}
                            canMoveUp={!isSearching && keys[0] !== view.key}
                            canMoveDown={!isSearching && keys.at(-1) !== view.key}
                            onMove={(by) => move(view.key, by)}
                            onCopy={() => copy(view)}
                            onStep={(kind) => onStep({ kind, view })}
                        />
                    </div>
                ))}
                {isSearching && matching.length === 0 && <PanelNote>{t('views.no_match')}</PanelNote>}
            </div>
            <div className={panelFooter}>
                <PanelItem role="menuitem" className={actionText} onClick={() => onStep({ kind: 'create' })}>
                    <Plus />
                    {t('views.save_current')}
                </PanelItem>
            </div>
        </>
    );
}

type ActionsProps = { view: ViewEntry; canMoveUp: boolean; canMoveDown: boolean; onMove: (by: number) => void; onCopy: () => void; onStep: (kind: 'rename' | 'delete') => void };

function ViewActions({ view, canMoveUp, canMoveDown, onMove, onCopy, onStep }: ActionsProps) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('views.actions', { name: view.label });

    return (
        <DropdownMenu modal={false} open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger
                data-view-actions=""
                aria-label={label}
                title={label}
                render={<Button variant="ghost" size="icon-xs" className="text-gray-400 group-hover/view:text-gray-700 focus-visible:text-gray-700 aria-expanded:text-gray-700 max-sm:size-11 dark:text-gray-500 dark:group-hover/view:text-gray-200 dark:focus-visible:text-gray-200" />}
            >
                <EllipsisVertical className="size-menu-icon" />
            </DropdownMenuTrigger>
            <DropdownMenuContent aria-label={label} side="inline-end" sideOffset={16} className="max-w-56" heading={<SheetBar title={view.label} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuItem disabled={!canMoveUp} onClick={() => onMove(-1)}>
                    <ArrowUp />
                    {t('views.move_up')}
                </DropdownMenuItem>
                <DropdownMenuItem disabled={!canMoveDown} onClick={() => onMove(1)}>
                    <ArrowDown />
                    {t('views.move_down')}
                </DropdownMenuItem>
                {view.key !== BUILT_IN && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => onStep('rename')}>
                            <Pencil />
                            {t('views.rename')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={onCopy}>
                            <Copy />
                            {t('views.duplicate')}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem variant="destructive" onClick={() => onStep('delete')}>
                            <Trash2 />
                            {t('views.delete')}
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <p className="px-2 py-1.5 text-xs text-muted-foreground">{view.created}</p>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function ViewDialog({ table, step, onClose }: { table: CompaniesTable; step: Step; onClose: () => void }) {
    const t = useStrings();
    const [name, setName] = useState(step.kind === 'rename' ? step.view.label : '');
    const [error, setError] = useState<string>();
    const url = `${table.page.urls.list}/views`;
    const answered = { onError: (errors: Record<string, string>) => setError(errors.name), onSuccess: onClose };

    if (step.kind === 'delete') {
        return (
            <Dialog
                heading={t('views.delete_heading', { name: step.view.label })}
                description={t('views.delete_description')}
                submit={t('ui.delete')}
                tone="danger"
                busy={table.busy}
                onSubmit={() => table.write((visit) => router.delete(`${url}/${step.view.key}`, { ...visit, ...answered, data: table.payload() }))}
                onClose={onClose}
            />
        );
    }

    const isNew = step.kind === 'create';

    return (
        <Dialog
            heading={t(isNew ? 'views.create_heading' : 'views.rename_heading')}
            submit={t(isNew ? 'views.create_submit' : 'views.save')}
            width={isNew ? '3xl' : 'md'}
            busy={table.busy}
            onSubmit={() => table.write((visit) => (isNew ? router.post(url, { ...table.payload(), name }, { ...visit, ...answered }) : router.put(`${url}/${step.view.key}`, { name }, { ...visit, ...answered })))}
            onClose={onClose}
        >
            <TextField label={t('views.name')} value={name} onChange={setName} error={error} placeholder={isNew ? t('views.name_placeholder') : undefined} required />
        </Dialog>
    );
}
