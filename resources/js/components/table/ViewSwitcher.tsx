import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, ChevronDown, Copy, EllipsisVertical, Pencil, Plus, Search, Table2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { createPortal } from 'react-dom';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Dialog, TextField } from '../Dialog';
import { Popover } from '../Popover';
import { IconButton, MenuButton, MenuItem } from '../ui';
import type { ViewEntry } from './types';
import type { CompaniesTable } from './useCompaniesTable';

type Step = { kind: 'create' } | { kind: 'rename' | 'delete'; view: ViewEntry };
type Props = { table: CompaniesTable; isOpen: boolean; onToggle: () => void; onClose: () => void };

export const BUILT_IN = 'list';
const actionsOf = (key: string) => `[data-drag-key="${CSS.escape(key)}"] [data-view-actions]`;

export function ViewSwitcher({ table, isOpen, onToggle, onClose }: Props) {
    const t = useStrings();
    const [step, setStep] = useState<Step | null>(null);
    const { entries, active } = table.page.views;
    const current = entries.find((entry) => entry.key === (active ?? BUILT_IN));

    const begin = (next: Step) => {
        onClose();
        setStep(next);
    };

    return (
        <div className="fi-view-switcher">
            <MenuButton isOpen={isOpen} aria-label={t('views.switch', { name: current?.label ?? '' })} title={current?.label} className="fi-view-switcher-trigger" onClick={onToggle}>
                <Tile />
                <span className="fi-view-switcher-label">{current?.label}</span>
                <ChevronDown className="fi-icon fi-view-switcher-chevron" />
            </MenuButton>
            {isOpen && <ViewsPanel table={table} current={current} onClose={onClose} onStep={begin} />}
            {step && <ViewDialog table={table} step={step} onClose={() => setStep(null)} />}
        </div>
    );
}

const Tile = () => (
    <span className="fi-view-tile fi-view-tile-success">
        <Table2 className="fi-icon" />
    </span>
);

function ViewsPanel({ table, current, onClose, onStep }: { table: CompaniesTable; current?: ViewEntry; onClose: () => void; onStep: (step: Step) => void }) {
    const t = useStrings();
    const [query, setQuery] = useState('');
    const [menu, setMenu] = useState<{ view: ViewEntry; trigger: HTMLElement } | null>(null);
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
    const at = menu ? keys.indexOf(menu.view.key) : -1;

    const move = (by: number) => {
        if (menu) {
            const next = keys.filter((key) => key !== menu.view.key);

            next.splice(at + by, 0, menu.view.key);
            setMenu(null);
            reorder(next);
            focusSoon(actionsOf(menu.view.key));
        }
    };

    return (
        <Popover title={t('phone.views')} role="menu" className="fi-dropdown-panel fi-width-xs" gap={8} onClose={onClose}>
            <div className="fi-ta-views-panel">
                <label className="fi-ta-views-search">
                    <Search className="fi-icon" />
                    <input type="search" value={query} placeholder={t('views.search')} aria-label={t('views.search')} onChange={(event) => setQuery(event.target.value)} />
                </label>
                <div className="fi-ta-views-scroll">
                    <div className="fi-ta-views-list">
                        {matching.map((entry) => (
                            <div key={entry.key} data-drag-key={entry.key} className={`fi-ta-views-row ${isSearching ? '' : 'fi-ta-views-draggable'}`}>
                                <MenuItem
                                    aria-current={entry === current || undefined}
                                    className="min-w-0 flex-1"
                                    onPointerDown={isSearching ? undefined : start(entry.key)}
                                    onClick={() => {
                                        onClose();
                                        table.openView(entry.key);
                                    }}
                                >
                                    <span className="flex min-w-0 items-center gap-2">
                                        <Tile />
                                        <span className="min-w-0 truncate" title={entry.label}>
                                            {entry.label}
                                        </span>
                                        {entry === current && <Check className="fi-menu-check fi-icon fi-size-md" />}
                                    </span>
                                </MenuItem>
                                <div className="fi-ta-views-row-actions">
                                    <IconButton
                                        icon={EllipsisVertical}
                                        label={t('views.actions', { name: entry.label })}
                                        data-view-actions
                                        aria-haspopup="menu"
                                        aria-expanded={menu?.view.key === entry.key}
                                        onClick={(event) => setMenu(menu?.view.key === entry.key ? null : { view: entry, trigger: event.currentTarget })}
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                    {isSearching && matching.length === 0 && <p className="fi-menu-empty">{t('views.no_match')}</p>}
                </div>
                <div className="fi-dropdown-list">
                    <MenuItem icon={Plus} className="fi-ta-views-save-current" onClick={() => onStep({ kind: 'create' })}>
                        {t('views.save_current')}
                    </MenuItem>
                </div>
            </div>
            {menu &&
                createPortal(
                    <Popover title={menu.view.label} role="menu" align="side" gap={16} anchor={menu.trigger} className="fi-dropdown-panel fi-ta-views-row-menu" onClose={() => setMenu(null)}>
                        <div className="fi-dropdown-list">
                            <MenuItem icon={ArrowUp} disabled={isSearching || at === 0} onClick={() => move(-1)}>
                                {t('views.move_up')}
                            </MenuItem>
                            <MenuItem icon={ArrowDown} disabled={isSearching || at === keys.length - 1} onClick={() => move(1)}>
                                {t('views.move_down')}
                            </MenuItem>
                        </div>
                        {menu.view.key !== BUILT_IN && (
                            <>
                                <div className="fi-dropdown-list">
                                    <MenuItem icon={Pencil} onClick={() => onStep({ kind: 'rename', view: menu.view })}>
                                        {t('views.rename')}
                                    </MenuItem>
                                    <MenuItem
                                        icon={Copy}
                                        onClick={() => {
                                            onClose();
                                            table.write((visit) => router.post(`${urls.list}/views/${menu.view.key}/copy`, {}, visit));
                                        }}
                                    >
                                        {t('views.duplicate')}
                                    </MenuItem>
                                </div>
                                <div className="fi-dropdown-list">
                                    <MenuItem icon={Trash2} danger onClick={() => onStep({ kind: 'delete', view: menu.view })}>
                                        {t('views.delete')}
                                    </MenuItem>
                                </div>
                                <p className="fi-ta-views-row-created">{menu.view.created}</p>
                            </>
                        )}
                    </Popover>,
                    document.body,
                )}
        </Popover>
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
