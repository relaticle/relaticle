import { EyeOff, PartyPopper, Plus, SquareArrowLeft, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Popover } from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import { ask } from '../../lib/ask';
import { request } from '../../lib/http';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure } from '../../lib/toast';
import { itemLook, Panel, PanelItem, PanelRule, whenChanged } from '../Panel';
import { NAME_LIMIT } from './NewColumn';
import { ColorDot, nameBox, nameInput, Swatches } from './Swatches';
import { addLabel, type BoardColumn } from './types';
import type { BoardState } from './useBoard';

type Props = {
    state: BoardState;
    column: BoardColumn;
    // The menu lies over it on a wide screen.
    heading: HTMLElement;
    onAdd?: () => void;
    // A phone folds a column in its heading instead.
    onCollapse?: () => void;
    onClose: () => void;
};

export function ColumnMenu({ state, column, heading, onAdd, onCollapse, onClose }: Props) {
    const t = useStrings();
    const { board, table } = state;
    const { noun } = board;
    const id = useId();
    const [name, setName] = useState(column.name);
    const [showsColors, setShowsColors] = useState(false);
    const saved = useRef(column.name);
    const canEdit = board.canEditColumns && !column.isNoValue;

    const revert = () => {
        saved.current = column.name;
        setName(column.name);
    };

    const save = () => {
        const next = name.trim();

        if (next === '' || next === saved.current) {
            setName(saved.current);

            return;
        }

        saved.current = next;
        state.changeColumn(column.id, { name: next, was: column.name }, (reason) => {
            revert();
            showToast({ status: 'danger', title: reason });
        });
    };

    const hideColors = () => {
        setShowsColors(false);
        focusSoon('[data-color-dot]');
    };

    const close = () => {
        if (canEdit) {
            save();
        }

        onClose();
    };

    const run = (act: () => void) => () => {
        close();
        act();
    };

    const hide = () => {
        if (board.columns.filter(({ shown }) => shown).length > 1) {
            state.show(column.id, false);
        } else {
            showToast({ status: 'warning', title: t('boards.stage_menu.last_visible', { noun }) });
        }
    };

    const remove = async () => {
        try {
            const { question } = await request<{ question: string }>(`${table.page.urls.list}/board/columns/${column.id}/question`, { method: 'POST', body: table.payload() });

            ask({
                title: t('boards.stage_menu.delete_heading', { name: column.name }),
                body: question || undefined,
                submit: t('boards.stage_menu.delete_confirm'),
                tone: 'danger',
                run: async () => state.send('delete', `columns/${column.id}`, {}),
            });
        } catch {
            tellFailure();
        }
    };

    return (
        <Popover open onOpenChange={whenChanged({ onClose: close, onBack: showsColors ? hideColors : onClose })}>
            <Panel title={column.name} label={column.name} role="dialog" anchor={heading} sideOffset={() => -heading.offsetHeight - 12} className="w-75 p-0" onClose={close}>
                {onAdd && (
                    <div className="px-1 pt-1">
                        <PanelItem onClick={run(onAdd)}>
                            <Plus />
                            {t(addLabel(table.page.entity))}
                        </PanelItem>
                    </div>
                )}
                <div className="flex flex-col gap-2 p-3">
                    {canEdit ? (
                        <div className={nameBox}>
                            <ColorDot color={column.swatch} label={t('boards.stage_menu.color', { noun })} isOpen={showsColors} onToggle={() => setShowsColors(!showsColors)} />
                            <input
                                value={name}
                                maxLength={NAME_LIMIT}
                                autoComplete="off"
                                aria-label={t('boards.stage_menu.name', { noun })}
                                className={nameInput}
                                onChange={(event) => setName(event.target.value)}
                                onBlur={save}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        close();
                                    }
                                }}
                            />
                        </div>
                    ) : (
                        <p className="flex h-9 items-center px-1.5 text-sm font-medium">
                            <span className="truncate">{column.name}</span>
                        </p>
                    )}
                    {canEdit && showsColors && (
                        <Swatches
                            colors={board.swatches}
                            chosen={column.swatch}
                            onPick={(color) => {
                                hideColors();
                                state.changeColumn(column.id, { color });
                            }}
                        />
                    )}
                </div>
                {canEdit && (
                    <>
                        <PanelRule className="mx-0 my-0" />
                        <div className="p-1">
                            <label htmlFor={id} className={`${itemLook} items-center text-sm hover:bg-muted [&_svg]:size-menu-icon`}>
                                <PartyPopper />
                                {t('boards.stage_menu.confetti')}
                                <Switch id={id} className="ml-auto" aria-label={t('boards.stage_menu.confetti_label', { noun })} checked={column.celebrates} onCheckedChange={(celebrate) => state.changeColumn(column.id, { celebrate })} />
                            </label>
                        </div>
                    </>
                )}
                <PanelRule className="mx-0 my-0" />
                <div className="p-1">
                    {onCollapse && (
                        <PanelItem onClick={run(onCollapse)}>
                            <SquareArrowLeft />
                            {t('boards.stage_menu.collapse', { noun })}
                        </PanelItem>
                    )}
                    <PanelItem onClick={run(hide)}>
                        <EyeOff />
                        {t('boards.stage_menu.hide', { noun })}
                    </PanelItem>
                    {canEdit && column.canDelete && (
                        <PanelItem className="text-destructive hover:text-destructive [&_svg]:text-destructive!" onClick={run(() => void remove())}>
                            <Trash2 />
                            {t('boards.stage_menu.delete', { noun })}
                        </PanelItem>
                    )}
                </div>
            </Panel>
        </Popover>
    );
}
