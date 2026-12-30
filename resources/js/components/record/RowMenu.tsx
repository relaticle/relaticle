import { Clipboard, EllipsisVertical, Eye, SquarePen, Trash, Unlink } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { copyText } from '../../lib/copy';
import { openForm } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { SheetBar } from '../SheetBar';
import type { RelatedRow, RelatedTableInfo } from './types';

type Props = { row: RelatedRow; entity: RelatedTableInfo['entity']; canDetach: boolean; onAsk: (kind: 'detach' | 'delete') => void };

export function RowMenu({ row, entity, canDetach, onAsk }: Props) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-lg" tabIndex={0} aria-label={t('ui.actions')} title={t('ui.actions')} className="text-muted-foreground max-sm:size-11" />}>
                <EllipsisVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={t('ui.actions')} heading={<SheetBar title={t('ui.actions')} onClose={() => setIsOpen(false)} />}>
                {entity === 'task' && (
                    <DropdownMenuGroup className="mb-1 border-b pb-1">
                        <DropdownMenuItem onClick={() => copyText(row.url, t('record.notifications.url_copied'))}>
                            <Clipboard />
                            {t('ui.copy_task_url')}
                        </DropdownMenuItem>
                        <DropdownMenuItem onClick={() => copyText(row.id, t('record.notifications.id_copied'))}>
                            <Clipboard />
                            {t('ui.copy_task_id')}
                        </DropdownMenuItem>
                    </DropdownMenuGroup>
                )}
                <DropdownMenuGroup>
                    {entity === 'people' && (
                        <DropdownMenuItem render={<a href={row.url} />}>
                            <Eye />
                            {t('ui.view')}
                        </DropdownMenuItem>
                    )}
                    {row.can.update && (
                        <DropdownMenuItem onClick={() => openForm({ entity, record: row.id })}>
                            <SquarePen />
                            {t('ui.edit')}
                        </DropdownMenuItem>
                    )}
                    {row.can.update && canDetach && (
                        <DropdownMenuItem variant="destructive" onClick={() => onAsk('detach')}>
                            <Unlink />
                            {t('ui.detach')}
                        </DropdownMenuItem>
                    )}
                    {row.can.delete && (
                        <DropdownMenuItem variant="destructive" onClick={() => onAsk('delete')}>
                            <Trash />
                            {t('ui.delete_record')}
                        </DropdownMenuItem>
                    )}
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
