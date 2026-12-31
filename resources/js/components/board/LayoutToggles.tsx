import { FoldHorizontal, Rows3, Square, UnfoldHorizontal, type LucideIcon } from 'lucide-react';
import { useStrings } from '../../lib/strings';
import type { BoardState } from './useBoard';

type Choice = { icon: LucideIcon; label: string; isChosen: boolean; choose: () => void };

export function LayoutToggles({ state }: { state: BoardState }) {
    const t = useStrings();
    const { board } = state;

    return (
        <div className="flex shrink-0 items-center gap-1.5 max-sm:hidden">
            <Toggle
                label={t('boards.layout.columns')}
                choices={[
                    { icon: FoldHorizontal, label: t('boards.layout.columns_collapsed'), isChosen: board.columnsCollapsed, choose: () => state.collapseAll(true) },
                    { icon: UnfoldHorizontal, label: t('boards.layout.columns_expanded'), isChosen: !board.columnsCollapsed, choose: () => state.collapseAll(false) },
                ]}
            />
            <Toggle
                label={t('boards.layout.card_size')}
                choices={(['compact', 'full'] as const).map((cardSize) => ({
                    icon: cardSize === 'compact' ? Rows3 : Square,
                    label: t(`boards.layout.${cardSize}`),
                    isChosen: board.cardSize === cardSize,
                    choose: () => state.set({ cardSize }),
                }))}
            />
        </div>
    );
}

const Toggle = ({ label, choices }: { label: string; choices: Choice[] }) => (
    <div role="group" aria-label={label} className="flex h-7 items-center gap-px tablet:h-11 tablet:p-0 rounded-lg bg-gray-50 p-0.5 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
        {choices.map((choice) => (
            <button
                key={choice.label}
                type="button"
                aria-label={choice.label}
                title={choice.label}
                aria-pressed={choice.isChosen}
                className="flex size-6 items-center justify-center rounded-md tablet:size-11 text-gray-500 outline-none hover:text-gray-950 focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-white aria-pressed:text-gray-950 aria-pressed:shadow-sm aria-pressed:ring-1 aria-pressed:ring-gray-950/5 dark:text-gray-400 dark:hover:text-white dark:aria-pressed:bg-gray-700 dark:aria-pressed:text-white"
                onClick={choice.choose}
            >
                <choice.icon className="size-menu-icon" />
            </button>
        ))}
    </div>
);
