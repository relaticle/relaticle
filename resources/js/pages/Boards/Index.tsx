import { ChevronsDownUp, ChevronsUpDown, Rows3, Square } from 'lucide-react';
import { useState } from 'react';
import { BoardSettings } from '../../components/board/BoardSettings';
import { useFolds } from '../../components/board/folds';
import { LayoutToggles } from '../../components/board/LayoutToggles';
import { PhoneBoard, partsOf } from '../../components/board/PhoneBoard';
import type { Card, Spot } from '../../components/board/types';
import { useBoard } from '../../components/board/useBoard';
import { WideBoard } from '../../components/board/WideBoard';
import { MoveTo } from '../../components/MoveTo';
import { LoadFailed } from '../../components/record/Message';
import { RecordPreview, type Previewed } from '../../components/record/RecordPreview';
import { FilterBar } from '../../components/table/FilterBar';
import { usePanels } from '../../components/table/open-panel';
import type { Tool } from '../../components/table/PhoneTools';
import { RecordsFrame } from '../../components/table/RecordsFrame';
import { openForm } from '../../lib/record-form';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const t = useStrings();
    const isPhone = useIsPhone();
    const state = useBoard();
    const panels = usePanels();
    const folds = useFolds();
    const [previewed, setPreviewed] = useState<Previewed | null>(null);
    const [moving, setMoving] = useState<{ card: Card; from: Spot } | null>(null);
    const { board, cards, table } = state;
    const { entity, icon, urls } = table.page;
    const isCompact = board.cardSize === 'compact';
    const first = board.columns.find(({ shown, isNoValue }) => shown && !isNoValue);
    const stages = board.columns.filter(({ shown }) => shown);

    const foldAll = (isFolded: boolean) => {
        folds.set(partsOf(state).map(({ key }) => key), !isFolded);

        if (!isFolded) {
            stages.filter(({ collapsed }) => collapsed).forEach(({ id }) => state.unfold(id));
        }
    };

    const tools: Tool[] = [
        { icon: isCompact ? Square : Rows3, label: t(isCompact ? 'boards.layout.full' : 'boards.layout.compact'), run: () => state.set({ cardSize: isCompact ? 'full' : 'compact' }) },
        { icon: ChevronsDownUp, label: t('boards.phone.fold'), run: () => foldAll(true) },
        { icon: ChevronsUpDown, label: t('boards.phone.unfold'), run: () => foldAll(false) },
    ];

    const closePreview = (isLeaving: boolean) => {
        const opener = document.querySelector<HTMLElement>('[data-previewed] [data-preview-trigger]');

        setPreviewed(null);
        table.read();

        if (!isLeaving) {
            requestAnimationFrame(() => opener?.focus());
        }
    };

    return (
        <RecordsFrame
            table={table}
            panels={panels}
            settings={<BoardSettings state={state} isOpen={panels.isOpen('settings')} onOpen={() => panels.show('settings')} onClose={() => panels.close('settings')} onBack={panels.backToTools} />}
            onCreate={() => openForm({ entity, card: { view: table.payload().view, field: board.field, column: first?.id ?? null, isFixed: false } })}
        >
            <div className="relative flex min-h-0 flex-1 flex-col" aria-busy={table.busy || undefined}>
                <FilterBar table={table} panels={panels} tools={tools} end={<LayoutToggles state={state} />} />
                {isPhone ? (
                    <PhoneBoard state={state} folds={folds} />
                ) : (
                    <WideBoard state={state} previewed={previewed?.id ?? null} onPreview={entity === 'opportunity' ? setPreviewed : undefined} onMove={(card, from) => setMoving({ card, from })} />
                )}
                {table.failed && !cards && <LoadFailed className="min-h-0 flex-1 justify-center" onRetry={() => table.read()} />}
            </div>
            {previewed && <RecordPreview shown={previewed} listUrl={urls.list} icon={icon} onMove={setPreviewed} onClose={closePreview} />}
            {moving && (
                <MoveTo
                    name={moving.card.title}
                    places={stages.map(({ id, name, color }) => ({ id, label: name, color }))}
                    current={moving.from.column}
                    onPick={({ id }) => {
                        const column = stages.find((stage) => stage.id === id);

                        setMoving(null);

                        if (column) {
                            state.sendTo(moving.card.id, moving.from, column);
                        }
                    }}
                    onClose={() => setMoving(null)}
                />
            )}
        </RecordsFrame>
    );
}
