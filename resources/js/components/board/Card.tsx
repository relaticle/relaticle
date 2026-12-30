import { cn } from 'cn';
import { PanelRight } from 'lucide-react';
import type { PointerEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { RowLink } from '../table/RowLink';
import type { Palettes } from '../table/types';
import { CardValue, isEmpty } from './CardValue';
import type { Board, Card as CardData, CardAttribute } from './types';

const BLOCKS: CardAttribute['look'][] = ['company', 'description'];

type Props = {
    card: CardData;
    board: Board;
    entity: FormEntity;
    palettes: Palettes;
    // The lane already names the one person who works on it.
    hidesAssignees: boolean;
    isDragged: boolean;
    isPreviewed: boolean;
    menu: ReactNode;
    onGrab?: (event: PointerEvent<HTMLElement>) => void;
    onPreview?: () => void;
};

export function Card({ card, board, entity, palettes, hidesAssignees, isDragged, isPreviewed, menu, onGrab, onPreview }: Props) {
    const t = useStrings();
    const isCompact = board.cardSize === 'compact';

    return (
        <article
            data-card={card.id}
            data-previewed={isPreviewed ? '' : undefined}
            className={cn(
                'group/card relative flex shrink-0 flex-col gap-2 rounded-xl bg-(--surface-block-bg) p-3 shadow-xs ring-1 ring-(--surface-block-border) transition-shadow [-webkit-touch-callout:none] hover:shadow-md has-aria-expanded:shadow-md has-[[data-card-title]:focus-visible]:ring-2 has-[[data-card-title]:focus-visible]:ring-ring data-previewed:ring-2 data-previewed:ring-primary-500',
                isCompact && 'p-2',
                onGrab && 'cursor-grab select-none',
                // The card stays in the page while it is dragged, because a finger loses the drag with the element it started on.
                isDragged && 'pointer-events-none absolute opacity-0',
            )}
            onPointerDown={onGrab}
        >
            <h4 className="pr-6 text-sm/5 font-[570] tracking-[-0.012em] text-pretty wrap-anywhere">
                <RowLink row={card} form={entity} data-card-title="" draggable={false} className="outline-none after:absolute after:inset-0 after:rounded-xl">
                    {card.title}
                </RowLink>
            </h4>
            {!isCompact && <Attributes card={card} board={board} palettes={palettes} hidesAssignees={hidesAssignees} />}
            <div className="absolute top-1.5 right-2 z-1 flex items-center gap-1">
                {onPreview && (
                    <Button
                        variant="outline"
                        size="icon-xs"
                        data-preview-trigger=""
                        title={t('ui.preview')}
                        aria-label={t('ui.preview')}
                        className="bg-(--surface-block-bg) opacity-0 transition-opacity duration-75 group-focus-within/card:opacity-100 group-hover/card:opacity-100 group-has-aria-expanded/card:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100 dark:bg-(--surface-block-bg) [&_svg]:size-3.5! [&_svg]:text-gray-500! dark:[&_svg]:text-gray-400!"
                        onClick={onPreview}
                    >
                        <PanelRight />
                    </Button>
                )}
                {menu}
            </div>
        </article>
    );
}

function Attributes({ card, board, palettes, hidesAssignees }: Pick<Props, 'card' | 'board' | 'palettes' | 'hidesAssignees'>) {
    const t = useStrings();
    const attributes = board.attributes.filter(({ key }) => !(key === 'assignees' && hidesAssignees)).map((attribute) => ({ ...attribute, cell: card.cells[attribute.key] }));
    const value = (attribute: (typeof attributes)[number]) =>
        attribute.cell && !isEmpty(attribute.cell) ? <CardValue cell={attribute.cell} look={attribute.look} palettes={palettes} /> : <span className="text-xs text-gray-400 dark:text-gray-500">{t('boards.card_attributes.empty')}</span>;

    const row = (attribute: (typeof attributes)[number]) => (
        <div key={attribute.key} className={cn('basis-full', attribute.look === 'description' ? 'flex flex-col gap-0.5' : 'grid grid-cols-[6.5rem_minmax(0,1fr)] items-center gap-x-2 *:min-w-0')}>
            <span className="text-xs text-gray-500 wrap-anywhere dark:text-gray-400">{attribute.label}</span>
            {value(attribute)}
        </div>
    );

    if (board.showLabels) {
        return attributes.filter(({ cell }) => !board.hideEmpty || !isEmpty(cell)).map(row);
    }

    // Values that read as one line stand together until one that needs its own line comes.
    const lines: (typeof attributes)[] = [];

    attributes
        .filter(({ cell }) => !isEmpty(cell) || !board.hideEmpty)
        .forEach((attribute) => {
            const last = lines.at(-1);

            if (last && !BLOCKS.includes(attribute.look) && !BLOCKS.includes(last[0]?.look ?? 'text')) {
                last.push(attribute);
            } else {
                lines.push([attribute]);
            }
        });

    return lines.map((line) => (
        <div
            key={line[0]?.key}
            className={cn('flex flex-wrap items-center gap-x-2.5 gap-y-1.5 *:max-w-full *:min-w-0', line[0]?.look === 'description' && '-mt-1', line.length > 1 && line.at(-1)?.look === 'assignees' && !isEmpty(line.at(-1)?.cell) && '*:last:ml-auto')}
        >
            {line.map((attribute) => (isEmpty(attribute.cell) ? row(attribute) : <div key={attribute.key} className="flex">{value(attribute)}</div>))}
        </div>
    ));
}
