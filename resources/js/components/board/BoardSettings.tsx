import { ArrowDown, ArrowUp, Ban, ChevronDown, ChevronRight, Columns3, EllipsisVertical, Eye, EyeOff, GripVertical, Plus, RotateCcw, Rows3, SlidersHorizontal, Tag, type LucideIcon } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import { useDragOrder } from '../../lib/drag-order';
import { openNewAttribute } from '../../lib/new-attribute';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast } from '../../lib/toast';
import { Dot } from '../MoveTo';
import { actionText, itemLook, Panel, PanelItem, PanelNote, PanelRule, PanelSearch, stepOverMenu, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { BackButton, panelFooter } from '../table/HiddenColumns';
import { NO_VALUE, type CardAttribute } from './types';
import type { BoardState } from './useBoard';

const UNDO_FOR = 10_000;

type Step = 'main' | 'field' | 'columns' | 'lanes' | 'add';
type Props = { state: BoardState; isOpen: boolean; onOpen: () => void; onClose: () => void; onBack?: () => void };

export function BoardSettings({ state, isOpen, onOpen, onClose, onBack }: Props) {
    const t = useStrings();
    const [step, setStep] = useState<Step>('main');
    const close = () => {
        setStep('main');
        onClose();
    };
    const back = () => {
        setStep('main');
        focusSoon(`[data-board-setting="${step}"]`);
    };
    const onStepBack = step === 'main' ? onBack : back;
    const titles: Record<Step, string> = {
        main: t('views.settings'),
        field: t('boards.view_settings.grouped_by'),
        columns: t('boards.view_settings.visible_columns'),
        lanes: t('boards.view_settings.lanes'),
        add: t('boards.view_settings.add_attribute'),
    };

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen, onClose: close, onBack: onStepBack })}>
            <PopoverTrigger data-view-settings="" aria-label={t('views.settings')} render={<Button variant="outline" className="gap-1 max-sm:hidden" />}>
                <SlidersHorizontal className="text-muted-foreground" />
                {t('views.settings')}
                <ChevronDown className="-mr-0.5" />
            </PopoverTrigger>
            <Panel step={step} title={titles[step]} label={t('boards.view_settings.panel')} role="group" className="w-80 overflow-hidden" onClose={close} onBack={onStepBack}>
                {step === 'main' && <Main state={state} onStep={setStep} />}
                {step === 'field' && (
                    <Chooser title={titles.field} onBack={back}>
                        {state.board.fields.map(({ key, label, icon }) => (
                            <PanelItem
                                key={key}
                                role="menuitemradio"
                                aria-checked={key === state.board.field}
                                isChosen={key === state.board.field}
                                onClick={() => {
                                    state.setField(key);
                                    back();
                                }}
                            >
                                <PathIcon d={icon} />
                                {label}
                            </PanelItem>
                        ))}
                        {state.table.page.attributeTypes.some(({ type }) => type === 'select') && <NewField state={state} onOpen={close} />}
                    </Chooser>
                )}
                {step === 'lanes' && (
                    <Chooser title={titles.lanes} onBack={back}>
                        {[{ key: null, label: t('boards.view_settings.no_lanes'), icon: null }, ...state.board.groupings].map(({ key, label, icon }) => (
                            <PanelItem
                                key={label}
                                role="menuitemradio"
                                aria-checked={key === state.board.grouping}
                                isChosen={key === state.board.grouping}
                                onClick={() => {
                                    state.table.change({ grouping: key });
                                    back();
                                }}
                            >
                                {icon ? <PathIcon d={icon} /> : <Ban />}
                                {label}
                            </PanelItem>
                        ))}
                    </Chooser>
                )}
                {step === 'columns' && (
                    <Chooser title={titles.columns} onBack={back}>
                        <VisibleColumns state={state} />
                    </Chooser>
                )}
                {step === 'add' && <AddAttribute state={state} onBack={back} onCreate={close} />}
            </Panel>
        </Popover>
    );
}

// On a phone the bar of the sheet carries the title and the way back.
function Chooser({ title, onBack, children }: { title: string; onBack: () => void; children: ReactNode }) {
    return (
        <>
            <div className="-mx-1 -mt-1 mb-1 flex h-10 shrink-0 items-center border-b border-(--border-subtle) pr-3 pl-1 text-sm max-sm:hidden">
                <BackButton onBack={onBack} />
                {title}
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto">{children}</div>
        </>
    );
}

function Main({ state, onStep }: { state: BoardState; onStep: (step: Step) => void }) {
    const t = useStrings();
    const { board, table } = state;

    const line = (step: Step, Icon: LucideIcon, label: string, value: string | number) => (
        <PanelItem data-board-setting={step} onClick={() => onStep(step)}>
            <Icon />
            {label}
            <span className="ml-auto min-w-0 truncate text-muted-foreground">{value}</span>
            <ChevronRight />
        </PanelItem>
    );

    return (
        <>
            <div className="shrink-0">
                {line('field', Columns3, t('boards.view_settings.grouped_by'), board.fields.find(({ key }) => key === board.field)?.label ?? '')}
                {line('columns', Eye, t('boards.view_settings.visible_columns'), board.columns.filter(({ shown }) => shown).length)}
                {board.groupings.length > 0 && line('lanes', Rows3, t('boards.view_settings.lanes'), board.groupings.find(({ key }) => key === board.grouping)?.label ?? t('boards.view_settings.no_lanes_short'))}
                <SwitchLine icon={Tag} label={t('boards.view_settings.show_labels')} isOn={board.showLabels} onChange={(showLabels) => state.set({ showLabels })} />
                <SwitchLine icon={Eye} label={t('boards.view_settings.hide_empty')} isOn={board.hideEmpty} className="max-sm:hidden" onChange={(hideEmpty) => state.set({ hideEmpty })} />
            </div>
            <PanelRule />
            <VisibleAttributes state={state} />
            {(board.addable.length > 0 || table.page.attributeTypes.length > 0) && (
                <div className={panelFooter}>
                    <PanelItem data-board-setting="add" className={actionText} onClick={() => onStep('add')}>
                        <Plus />
                        {t('boards.view_settings.add_attribute')}
                        <ChevronRight className="ml-auto" />
                    </PanelItem>
                </div>
            )}
        </>
    );
}

function SwitchLine({ icon: Icon, label, isOn, className = '', onChange }: { icon: LucideIcon; label: string; isOn: boolean; className?: string; onChange: (isOn: boolean) => void }) {
    const id = useId();

    return (
        <label htmlFor={id} className={`${itemLook} flex items-center text-sm hover:bg-muted [&_svg]:size-menu-icon ${className}`}>
            <Icon />
            {label}
            <Switch id={id} data-panel-item="" className="ml-auto" checked={isOn} onCheckedChange={onChange} />
        </label>
    );
}

const handle = 'flex h-8 w-6 shrink-0 cursor-grab touch-none items-center justify-center text-gray-400 max-sm:size-11 dark:text-gray-500';
const rowLook = 'group/column flex h-menu-row items-center gap-1 rounded-menu-item pr-1 text-sm hover:bg-muted has-focus-visible:bg-muted has-aria-expanded:bg-muted max-sm:h-12 max-sm:text-base';

function VisibleAttributes({ state }: { state: BoardState }) {
    const t = useStrings();
    const { board, setAttributes } = state;
    const keys = board.attributes.map(({ key }) => key);
    const { order, start } = useDragOrder(keys, (next) => setAttributes(next));

    const restore = () =>
        setAttributes(null, () =>
            showToast({ status: 'success', title: t('boards.view_settings.cards_restored'), time: UNDO_FOR, action: { label: t('boards.view_settings.undo'), run: () => setAttributes(keys) } }),
        );

    return (
        <>
            <div className="flex h-7 shrink-0 items-center justify-between pr-1 pl-2 text-xs font-medium text-muted-foreground">
                {t('boards.view_settings.visible_attributes')}
                {board.hasOwnAttributes && (
                    <RowOptions label={t('boards.view_settings.card_actions')}>
                        <DropdownMenuItem onClick={restore}>
                            <RotateCcw />
                            {t('boards.view_settings.reset_cards')}
                        </DropdownMenuItem>
                    </RowOptions>
                )}
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto">
                {order.flatMap((key) => board.attributes.find((attribute) => attribute.key === key) ?? []).map((attribute, index) => (
                    <div key={attribute.key} data-drag-key={attribute.key} className={rowLook}>
                        <button type="button" tabIndex={-1} aria-hidden="true" className={handle} onPointerDown={start(attribute.key)}>
                            <GripVertical className="size-menu-icon" />
                        </button>
                        <PathIcon d={attribute.icon} className="size-menu-icon shrink-0 text-gray-400 dark:text-gray-500" />
                        <span className="ml-1 min-w-0 flex-1 truncate">{attribute.label}</span>
                        <RowOptions label={t('boards.view_settings.attribute_actions', { attribute: attribute.label })}>
                            <AttributeActions attribute={attribute} index={index} keys={keys} onChange={setAttributes} />
                        </RowOptions>
                    </div>
                ))}
            </div>
        </>
    );
}

function AttributeActions({ attribute, index, keys, onChange }: { attribute: CardAttribute; index: number; keys: string[]; onChange: (keys: string[]) => void }) {
    const t = useStrings();
    const rest = keys.filter((key) => key !== attribute.key);
    const moveBy = (by: number) => onChange([...rest.slice(0, index + by), attribute.key, ...rest.slice(index + by)]);

    return (
        <>
            <DropdownMenuItem disabled={index === 0} onClick={() => moveBy(-1)}>
                <ArrowUp />
                {t('views.move_up')}
            </DropdownMenuItem>
            <DropdownMenuItem disabled={index === rest.length} onClick={() => moveBy(1)}>
                <ArrowDown />
                {t('views.move_down')}
            </DropdownMenuItem>
            <DropdownMenuItem onClick={() => onChange(rest)}>
                <EyeOff />
                {t('boards.view_settings.remove_attribute')}
            </DropdownMenuItem>
        </>
    );
}

function RowOptions({ label, children }: { label: string; children: ReactNode }) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu modal={false} open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger data-panel-item="" data-row-menu="" onKeyDown={stepOverMenu} aria-label={label} title={label} render={<Button variant="ghost" size="icon-xs" className="text-gray-400 group-hover/column:text-gray-700 aria-expanded:text-gray-700 max-sm:size-11 dark:text-gray-500 dark:group-hover/column:text-gray-200" />}>
                <EllipsisVertical className="size-menu-icon" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function VisibleColumns({ state }: { state: BoardState }) {
    const t = useStrings();
    const { board } = state;
    const isLast = board.columns.filter(({ shown }) => shown).length === 1;
    const { order, start } = useDragOrder(
        board.columns.filter(({ isNoValue }) => !isNoValue).map(({ id }) => id),
        state.orderColumns,
    );

    return [NO_VALUE, ...order].flatMap((id) => {
        const column = board.columns.find((one) => one.id === id);

        if (!column) {
            return [];
        }

        const isFixed = isLast && column.shown;

        return [
            <div key={id} className={`${rowLook} ${column.isNoValue ? 'pl-2' : ''}`} {...(!column.isNoValue && { 'data-drag-key': id })}>
                {!column.isNoValue && (
                    <button type="button" tabIndex={-1} aria-hidden="true" className={handle} onPointerDown={start(id)}>
                        <GripVertical className="size-menu-icon" />
                    </button>
                )}
                <Dot color={column.color} isHollow={column.isNoValue} />
                <span className="ml-1 min-w-0 flex-1 truncate">{column.name}</span>
                <span title={isFixed ? t('boards.view_settings.last_column') : undefined} className="flex pr-1">
                    <Switch data-panel-item="" aria-label={t('boards.view_settings.show_column', { column: column.name })} checked={column.shown} disabled={isFixed} onCheckedChange={(shown) => state.show(id, shown)} />
                </span>
            </div>,
            ...(column.isNoValue ? [<PanelRule key="rule" />] : []),
        ];
    });
}

// An attribute made here gives the board its columns, so the cards start without a value.
function NewField({ state, onOpen }: { state: BoardState; onOpen: () => void }) {
    const t = useStrings();

    const create = () => {
        onOpen();
        openNewAttribute({
            type: 'select',
            onCreated: ({ code, name }) =>
                state.setField(code, () => {
                    state.show(NO_VALUE, true);
                    showToast({ status: 'success', title: t('boards.view_settings.columns_grouped_by_created', { name }) });
                }),
        });
    };

    return (
        <>
            <PanelRule />
            <PanelItem className={actionText} onClick={create}>
                <Plus />
                {t('views.create_attribute')}
            </PanelItem>
        </>
    );
}

function AddAttribute({ state, onBack, onCreate }: { state: BoardState; onBack: () => void; onCreate: () => void }) {
    const t = useStrings();
    const { board, table, setAttributes } = state;
    const [query, setQuery] = useState('');
    const matching = board.addable.filter(({ label }) => label.toLowerCase().includes(query.trim().toLowerCase()));
    const add = (key: string) => setAttributes([...board.attributes.map((attribute) => attribute.key), key]);

    const create = () => {
        onCreate();
        openNewAttribute({
            onCreated: ({ code, name, fitsOnCards }) =>
                fitsOnCards ? add(`custom_attributes.${code}`) : showToast({ status: 'success', title: t('boards.view_settings.attribute_created_off_card', { name }) }),
        });
    };

    return (
        <>
            <PanelSearch
                label={t('boards.view_settings.search_attributes', { entity: t('resource.label').toLowerCase() })}
                value={query}
                before={<BackButton onBack={onBack} />}
                className="gap-0 pl-1"
                onSearch={setQuery}
                onEnter={() => matching[0] && add(matching[0].key)}
            />
            <div className="min-h-0 flex-1 overflow-y-auto">
                {matching.map(({ key, label, icon }) => (
                    <PanelItem key={key} onClick={() => add(key)}>
                        <PathIcon d={icon} />
                        <span className="truncate">{label}</span>
                    </PanelItem>
                ))}
                {matching.length === 0 && <PanelNote>{t(board.addable.length === 0 ? 'boards.view_settings.all_attributes_shown' : 'boards.view_settings.no_attribute_matches')}</PanelNote>}
            </div>
            {table.page.attributeTypes.length > 0 && (
                <div className={panelFooter}>
                    <PanelItem onClick={create}>
                        <Plus />
                        {t('views.create_attribute')}
                    </PanelItem>
                </div>
            )}
        </>
    );
}
