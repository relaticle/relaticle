import { ArrowRightLeft, Clipboard, EllipsisVertical, SquarePen, Trash } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ask, changeRecords } from '../../lib/ask';
import { copyText } from '../../lib/copy';
import { openForm, type FormEntity } from '../../lib/record-form';
import { tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import type { Card } from './types';

export function useDeleteCard(listUrl: string) {
    const t = useStrings();

    return (card: Card) =>
        ask({
            title: t('card.delete_title', { label: card.title }),
            submit: t('ui.delete'),
            tone: 'danger',
            run: async () => {
                await changeRecords(listUrl, 'delete', [card.id]);
                tellRelatedChanged();
            },
        });
}

export function CardMenu({ card, entity, listUrl, onMove }: { card: Card; entity: FormEntity; listUrl: string; onMove?: () => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const deleteCard = useDeleteCard(listUrl);
    const label = t('boards.phone.row_actions', { name: card.title });

    if (entity !== 'task' && !card.canUpdate && !card.canDelete) {
        return null;
    }

    return (
        <DropdownMenu modal={false} open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger
                render={
                    <Button
                        variant="ghost"
                        size="icon-xs"
                        aria-label={label}
                        title={t('card.actions')}
                        className="-mr-0.5 text-gray-400 opacity-0 transition-opacity duration-75 group-focus-within/card:opacity-100 group-hover/card:opacity-100 focus-visible:opacity-100 aria-expanded:opacity-100 pointer-coarse:opacity-100 hover:text-gray-700 aria-expanded:text-gray-700 dark:text-gray-500 dark:hover:text-gray-200 dark:aria-expanded:text-gray-200"
                    />
                }
            >
                <EllipsisVertical className="size-menu-icon" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label}>
                {entity === 'task' && (
                    <DropdownMenuGroup className="mb-1 border-b pb-1">
                        <DropdownMenuItem onClick={() => copyText(card.url, t('card.url_copied'))}>
                            <Clipboard />
                            {t('card.copy_url')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => copyText(card.id, t('card.id_copied'))}>
                            <Clipboard />
                            {t('card.copy_id')}
                        </DropdownMenuItem>
                    </DropdownMenuGroup>
                )}
                {card.canUpdate && (
                    <DropdownMenuItem onClick={() => openForm({ entity, record: card.id })}>
                        <SquarePen />
                        {t('card.edit')}
                    </DropdownMenuItem>
                )}
                {onMove && (
                    <DropdownMenuItem onClick={onMove}>
                        <ArrowRightLeft />
                        {t('move_to.label')}
                    </DropdownMenuItem>
                )}
                {card.canDelete && (
                    <DropdownMenuItem variant="destructive" onClick={() => deleteCard(card)}>
                        <Trash />
                        {t('card.delete')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
