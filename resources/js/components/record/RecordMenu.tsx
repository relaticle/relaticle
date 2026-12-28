import { router } from '@inertiajs/react';
import { Check, Clipboard, Folder, FolderInput, FolderOutput, MessagesSquare, SquarePen, Star, StarOff, Trash } from 'lucide-react';
import { useState } from 'react';
import { openRowAction } from '../../lib/record-dialogs';
import { openForm } from '../../lib/record-form';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast } from '../../lib/toast';
import { Popover } from '../Popover';
import { MenuItem } from '../ui';
import type { CompanyPage } from './types';

const askSidebar = () => window.Livewire?.dispatch('refresh-favorites');
const saving = { only: ['favorite'], preserveScroll: true, preserveState: true, onSuccess: askSidebar };

export const useFavorite = ({ company, favorite }: Pick<CompanyPage, 'company' | 'favorite'>) => {
    const url = `${company.url}/favorite`;
    const place = (folder: string | null) => router.put(url, { folder }, saving);
    const remove = () => router.delete(url, saving);

    return { place, remove, toggle: () => (favorite.isStarred ? remove() : place(null)) };
};

export function RecordMenu({ page, anchor, onClose }: { page: CompanyPage; anchor: HTMLElement; onClose: () => void }) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { company, can, favorite } = page;
    const { place, remove } = useFavorite(page);
    const [folderAnchor, setFolderAnchor] = useState<HTMLElement | null>(null);
    const hasFolders = favorite.folders.length > 0;

    const pick = (run: () => void) => () => {
        onClose();
        anchor.focus();
        run();
    };

    const copy = (text: string, kind: 'url' | 'id') =>
        pick(() => void navigator.clipboard.writeText(text).then(() => showToast({ status: 'success', title: t(`record.notifications.${kind}_copied`) })));

    const folderChoice = (id: string | null, name: string) => (
        <MenuItem key={id ?? 'top'} icon={id === null ? FolderOutput : Folder} onClick={pick(() => place(id))}>
            {favorite.isStarred && favorite.folder === id ? (
                <span className="flex w-full items-center gap-2">
                    <span className="truncate">{name}</span>
                    <Check className="fi-menu-check" />
                </span>
            ) : (
                name
            )}
        </MenuItem>
    );

    return (
        <>
            <Popover title={t('ui.actions')} role="menu" label={t('ui.actions')} gap={8} align="end" anchor={anchor} className="fi-dropdown-panel" onClose={onClose}>
                {isPhone && (
                    <div className="fi-dropdown-list" role="group">
                        {can.update && (
                            <MenuItem icon={SquarePen} onClick={pick(() => openForm({ entity: 'company', record: company.id }))}>
                                {t('record.phone.edit')}
                            </MenuItem>
                        )}
                        <MenuItem icon={MessagesSquare} onClick={pick(() => window.Livewire?.dispatch('chat:open-panel'))}>
                            {t('record.phone.ask', { name: page.assistant })}
                        </MenuItem>
                    </div>
                )}
                {!company.deleted && (
                    <div className="fi-dropdown-list" role="group">
                        {hasFolders ? (
                            <MenuItem icon={favorite.isStarred ? FolderInput : Star} aria-haspopup="menu" aria-expanded={folderAnchor !== null} onClick={(event) => setFolderAnchor(folderAnchor ? null : event.currentTarget)}>
                                {t(favorite.isStarred ? 'favorites.move' : 'favorites.add')}
                            </MenuItem>
                        ) : (
                            !favorite.isStarred && (
                                <MenuItem icon={Star} onClick={pick(() => place(null))}>
                                    {t('favorites.add')}
                                </MenuItem>
                            )
                        )}
                        {favorite.isStarred && (
                            <MenuItem icon={StarOff} onClick={pick(remove)}>
                                {t('favorites.remove')}
                            </MenuItem>
                        )}
                    </div>
                )}
                <div className="fi-dropdown-list" role="group">
                    <MenuItem icon={Clipboard} onClick={copy(company.url, 'url')}>
                        {t('record.actions.copy_page_url')}
                    </MenuItem>
                    <MenuItem icon={Clipboard} onClick={copy(company.id, 'id')}>
                        {t('record.actions.copy_record_id')}
                    </MenuItem>
                </div>
                {can.delete && (
                    <div className="fi-dropdown-list" role="group">
                        <MenuItem icon={Trash} danger onClick={pick(() => openRowAction('delete', company.id))}>
                            {t('ui.delete_record')}
                        </MenuItem>
                    </div>
                )}
            </Popover>
            {folderAnchor && (
                <Popover title={t(favorite.isStarred ? 'favorites.move' : 'favorites.add')} role="menu" gap={4} align="side" anchor={folderAnchor} className="fi-dropdown-panel" onClose={() => setFolderAnchor(null)} onBack={isPhone ? () => setFolderAnchor(null) : undefined}>
                    <div className="fi-dropdown-list" role="group">
                        {folderChoice(null, t('favorites.no_folder'))}
                    </div>
                    <div className="fi-dropdown-list" role="group">
                        {favorite.folders.map((folder) => folderChoice(folder.id, folder.name))}
                    </div>
                </Popover>
            )}
        </>
    );
}
