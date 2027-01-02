import { router } from '@inertiajs/react';
import { Check, Clipboard, Folder, FolderInput, FolderOutput, MessagesSquare, RotateCcw, SquarePen, Star, StarOff, Trash } from 'lucide-react';
import { useState, type ReactElement } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { announce } from '../../../../packages/Chat/resources/js/chat/events';
import { copyText } from '../../lib/copy';
import { openForm } from '../../lib/record-form';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { SheetBar } from '../SheetBar';
import { askToDelete, askToRestore } from './changes';
import type { RecordPage } from './types';

const saving = { only: ['favorite', 'favorites'], preserveScroll: true, preserveState: true };

export const useFavorite = ({ record, favorite }: Pick<RecordPage, 'record' | 'favorite'>) => {
    const url = `${record.url}/favorite`;
    const place = (folder: string | null) => router.put(url, { folder }, saving);
    const remove = () => router.delete(url, saving);

    return { place, remove, toggle: () => (favorite.isStarred ? remove() : place(null)) };
};

export function RecordMenu({ page, trigger }: { page: RecordPage; trigger: ReactElement }) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const [isOpen, setIsOpen] = useState(false);
    const { record, can } = page;
    const close = () => setIsOpen(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={trigger} />
            <DropdownMenuContent align="end" sideOffset={8} aria-label={t('ui.actions')} heading={<SheetBar title={t('ui.actions')} onClose={close} />}>
                {isPhone && (
                    <>
                        <DropdownMenuGroup>
                            {can.update && (
                                <DropdownMenuItem onClick={() => openForm({ entity: record.entity, record: record.id })}>
                                    <SquarePen />
                                    {t('record.phone.edit')}
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuItem onClick={() => announce('chat:open-panel')}>
                                <MessagesSquare />
                                {t('record.phone.ask', { name: page.assistant })}
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                        <DropdownMenuSeparator />
                    </>
                )}
                {!record.deleted && (
                    <>
                        <FavoriteItems page={page} onClose={close} />
                        <DropdownMenuSeparator />
                    </>
                )}
                <DropdownMenuGroup>
                    <DropdownMenuItem onClick={() => copyText(record.url, t('record.notifications.url_copied'))}>
                        <Clipboard />
                        {t('record.actions.copy_page_url')}
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => copyText(record.id, t('record.notifications.id_copied'))}>
                        <Clipboard />
                        {t('record.actions.copy_record_id')}
                    </DropdownMenuItem>
                </DropdownMenuGroup>
                {can.restore && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => askToRestore(page, t)}>
                            <RotateCcw />
                            {t('ui.restore')}
                        </DropdownMenuItem>
                    </>
                )}
                {can.delete && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem variant="destructive" onClick={() => askToDelete(page, t)}>
                            <Trash />
                            {t('ui.delete_record')}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function FavoriteItems({ page, onClose }: { page: RecordPage; onClose: () => void }) {
    const t = useStrings();
    const { favorite } = page;
    const { place, remove } = useFavorite(page);
    const addLabel = t(favorite.isStarred ? 'favorites.move' : 'favorites.add');

    return (
        <DropdownMenuGroup>
            {favorite.folders.length > 0 && <FolderMenu label={addLabel} favorite={favorite} onPlace={place} onClose={onClose} />}
            {favorite.folders.length === 0 && !favorite.isStarred && (
                <DropdownMenuItem onClick={() => place(null)}>
                    <Star />
                    {addLabel}
                </DropdownMenuItem>
            )}
            {favorite.isStarred && (
                <DropdownMenuItem onClick={remove}>
                    <StarOff />
                    {t('favorites.remove')}
                </DropdownMenuItem>
            )}
        </DropdownMenuGroup>
    );
}

type FolderMenuProps = { label: string; favorite: RecordPage['favorite']; onPlace: (folder: string | null) => void; onClose: () => void };

function FolderMenu({ label, favorite: { isStarred, folder: current, folders }, onPlace, onClose }: FolderMenuProps) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const isCurrent = (folder: string | null) => isStarred && current === folder && <Check className="ml-auto text-primary-600! dark:text-primary-400!" />;

    return (
        <DropdownMenuSub open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuSubTrigger>
                {isStarred ? <FolderInput /> : <Star />}
                {label}
            </DropdownMenuSubTrigger>
            <DropdownMenuSubContent aria-label={label} className="max-w-64" heading={<SheetBar title={label} onClose={onClose} onBack={() => setIsOpen(false)} />}>
                <DropdownMenuItem onClick={() => onPlace(null)}>
                    <FolderOutput />
                    {t('favorites.no_folder')}
                    {isCurrent(null)}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                {folders.map(({ id, name }) => (
                    <DropdownMenuItem key={id} onClick={() => onPlace(id)}>
                        <Folder />
                        <span className="truncate">{name}</span>
                        {isCurrent(id)}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuSubContent>
        </DropdownMenuSub>
    );
}
