import { router } from '@inertiajs/react';
import { cn } from 'cn';
import { ArrowDown, ArrowUp, Check, Folder as FolderIcon, FolderInput, FolderOpen, FolderOutput, FolderPlus, SquarePen, StarOff, Trash } from 'lucide-react';
import { useId, useRef, useState, type PointerEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent } from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { isFolder, moveTo, rowsOf, useFavoriteDrag, type FavoriteTree, type Place } from '../../lib/favorites';
import { isCurrent, useFramePage, type Favorite, type Folder } from '../../lib/frame';
import { toggleGroup, useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { Dialog, TextField } from '../Dialog';
import { PathIcon } from '../PathIcon';
import { foldLook, headButton, SidebarGroup } from './SidebarGroup';
import { RowMenuButton, SidebarRow } from './SidebarRow';

const NAME_LENGTH = 60;
const saving = { only: ['favorites', 'favorite'], preserveScroll: true, preserveState: true };

type Asked = { kind: 'create' } | { kind: 'rename' | 'delete'; folder: Folder };
type Move = (id: string, folder: string | null, after: string | null, before: string | null) => void;

export function Favorites({ isRail }: { isRail: boolean }) {
    const t = useStrings();
    const { frame, favorites } = useFramePage();
    const list = useRef<HTMLUListElement>(null);
    const [dropped, setDropped] = useState<FavoriteTree | null>(null);
    const [asked, setAsked] = useState<Asked | null>(null);
    const tree = dropped ?? favorites;
    const label = t('favorites.group');

    const move: Move = (id, folder, after, before) => router.put(`${frame.url}/favorites/${id}`, { folder, after, before }, { ...saving, onFinish: () => setDropped(null) });

    const drop = (id: string, place: Place) => {
        const next = moveTo(tree, id, place);
        const rows = rowsOf(next, place.folder);

        if (JSON.stringify(next) !== JSON.stringify(tree)) {
            setDropped(next);
            move(id, place.folder, rows[place.index - 1]?.id ?? null, rows[place.index + 1]?.id ?? null);
        }
    };

    const { drag, start } = useFavoriteDrag(list, drop);
    const shown = drag ? moveTo(tree, drag.id, drag.place) : tree;
    const folders = tree.filter(isFolder);

    if (favorites.length === 0) {
        return null;
    }

    const favorite = (item: Favorite, siblings: FavoriteTree, folder: string | null) =>
        item.id === drag?.id ? (
            <Slot key={item.id} id={item.id} />
        ) : (
            <FavoriteRow key={item.id} favorite={item} siblings={siblings} folder={folder} folders={folders} isRail={isRail} onMove={move} onRemove={() => router.delete(`${frame.url}/favorites/${item.id}`, saving)} onPointerDown={start(item)} />
        );

    return (
        <>
            <SidebarGroup
                label={label}
                isRail={isRail}
                list={list}
                tool={
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={t('favorites.actions.new_folder')}
                        title={t('favorites.actions.new_folder')}
                        className={cn(headButton, '-mr-0.5 in-data-inline:mr-0')}
                        onClick={(event) => {
                            event.stopPropagation();
                            setAsked({ kind: 'create' });
                        }}
                    >
                        <FolderPlus />
                    </Button>
                }
            >
                {shown.map((item) => {
                    if (!isFolder(item)) {
                        return favorite(item, tree, null);
                    }

                    return item.id === drag?.id ? (
                        <Slot key={item.id} id={item.id} />
                    ) : (
                        <FolderRow key={item.id} folder={item} isEmpty={rowsOf(tree, item.id).length === 0} isRail={isRail} onAsk={setAsked} onPointerDown={start(item)}>
                            {item.items.map((inner) => favorite(inner, rowsOf(tree, item.id), item.id))}
                        </FolderRow>
                    );
                })}
            </SidebarGroup>
            {drag &&
                createPortal(
                    <div className="pointer-events-none fixed z-50 max-w-56 truncate rounded-lg px-3 py-1.5 text-sm font-medium popover-surface" style={{ left: drag.x + 12, top: drag.y + 4 }}>
                        {drag.name}
                    </div>,
                    document.body,
                )}
            {asked?.kind === 'delete' && <DeleteFolder url={`${frame.url}/folders/${asked.folder.id}`} onClose={() => setAsked(null)} />}
            {(asked?.kind === 'create' || asked?.kind === 'rename') && <FolderForm folder={asked.kind === 'rename' ? asked.folder : null} url={`${frame.url}/folders`} onClose={() => setAsked(null)} />}
        </>
    );
}

// Where the dragged row would land.
const Slot = ({ id }: { id: string }) => <li data-favorite={id} data-favorite-slot="" className="my-0.5 border-t-2 border-dashed border-primary-500 dark:border-primary-400" />;

function FavoriteIcon({ favorite: { image, icon, isRound } }: { favorite: Favorite }) {
    const [isBroken, setIsBroken] = useState(false);

    return image && !isBroken ? (
        <img
            src={image}
            alt=""
            draggable={false}
            className={cn('size-4 max-w-none object-cover in-data-inline:size-5 ring-1 ring-gray-950/5 dark:ring-white/10', isRound ? 'rounded-full' : 'rounded-[3px]')}
            onError={() => setIsBroken(true)}
        />
    ) : (
        <PathIcon d={icon} />
    );
}

type FavoriteRowProps = {
    favorite: Favorite;
    siblings: FavoriteTree;
    folder: string | null;
    folders: Folder[];
    isRail: boolean;
    onMove: Move;
    onRemove: () => void;
    onPointerDown: (event: PointerEvent) => void;
};

function FavoriteRow({ favorite, siblings, folder, folders, isRail, onMove, onRemove, onPointerDown }: FavoriteRowProps) {
    const t = useStrings();
    const at = siblings.findIndex(({ id }) => id === favorite.id);
    const previous = siblings[at - 1]?.id;
    const next = siblings[at + 1]?.id;
    const choice = (target: string | null) => ({ onClick: () => onMove(favorite.id, target, null, null) });
    const chosen = <Check className="ml-auto text-primary-600! dark:text-primary-400!" />;

    const menu = (
        <DropdownMenu>
            <DropdownMenuTrigger render={<RowMenuButton label={t('favorites.actions.menu', { name: favorite.name })} />} />
            <DropdownMenuContent align="end" sideOffset={8}>
                <DropdownMenuItem disabled={!previous} onClick={() => onMove(favorite.id, folder, null, previous!)}>
                    <ArrowUp />
                    {t('favorites.actions.move_up')}
                </DropdownMenuItem>
                <DropdownMenuItem disabled={!next} onClick={() => onMove(favorite.id, folder, next!, null)}>
                    <ArrowDown />
                    {t('favorites.actions.move_down')}
                </DropdownMenuItem>
                {folders.length > 0 && (
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>
                            <FolderInput />
                            {t('favorites.actions.move')}
                        </DropdownMenuSubTrigger>
                        <DropdownMenuSubContent aria-label={t('favorites.actions.move')} className="max-w-64">
                            <DropdownMenuItem {...choice(null)}>
                                <FolderOutput />
                                {t('favorites.actions.no_folder')}
                                {folder === null && chosen}
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            {folders.map(({ id, name }) => (
                                <DropdownMenuItem key={id} {...choice(id)}>
                                    <FolderIcon />
                                    <span className="truncate">{name}</span>
                                    {folder === id && chosen}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem onClick={onRemove}>
                    <StarOff />
                    {t('favorites.actions.remove')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );

    return (
        <li data-favorite={favorite.id} data-favorite-kind="record" className="[-webkit-touch-callout:none]" onPointerDown={isRail ? undefined : onPointerDown}>
            <SidebarRow
                icon={<FavoriteIcon key={favorite.image} favorite={favorite} />}
                label={favorite.name}
                name={`${favorite.name}, ${favorite.kind}`}
                aria-label={`${favorite.name}, ${favorite.kind}`}
                href={favorite.url ?? undefined}
                isActive={isCurrent(favorite.url)}
                isRail={isRail}
                className={folder !== null && !isRail ? 'pl-7 in-data-inline:pl-8' : undefined}
                menu={menu}
            />
        </li>
    );
}

type FolderRowProps = { folder: Folder; isEmpty: boolean; isRail: boolean; onAsk: (asked: Asked) => void; onPointerDown: (event: PointerEvent) => void; children: ReactNode };

function FolderRow({ folder, isEmpty, isRail, onAsk, onPointerDown, children }: FolderRowProps) {
    const t = useStrings();
    const group = `favorites-folder:${folder.id}`;
    const isClosed = useSidebar().closedGroups.includes(group);
    const items = useId();

    const menu = (
        <DropdownMenu>
            <DropdownMenuTrigger render={<RowMenuButton label={t('favorites.folders.menu')} />} />
            <DropdownMenuContent align="end" sideOffset={8}>
                <DropdownMenuItem onClick={() => onAsk({ kind: 'rename', folder })}>
                    <SquarePen />
                    {t('favorites.folders.rename')}
                </DropdownMenuItem>
                <DropdownMenuItem variant="destructive" onClick={() => onAsk({ kind: 'delete', folder })}>
                    <Trash />
                    {t('favorites.folders.delete')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );

    return (
        <Collapsible render={<li />} open={isRail || !isClosed} data-favorite={folder.id} data-favorite-kind="folder">
            <div className={isRail ? 'hidden' : 'pb-0.5'} onPointerDown={onPointerDown}>
                <SidebarRow icon={isClosed ? <FolderIcon /> : <FolderOpen />} label={folder.name} aria-expanded={!isClosed} aria-controls={items} menu={menu} onClick={() => toggleGroup(group)} />
            </div>
            <CollapsibleContent className={foldLook}>
                <ul id={items} data-favorite-folder={folder.id} className="flex flex-col gap-0.5">
                    {children}
                    {isEmpty && !isRail && (
                        <li>
                            <p role="status" className="pt-1.5 pr-3 pb-2.5 pl-7 text-xs text-gray-500 dark:text-gray-400">
                                {t('favorites.folders.empty')}
                            </p>
                        </li>
                    )}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

function FolderForm({ folder, url, onClose }: { folder: Folder | null; url: string; onClose: () => void }) {
    const t = useStrings();
    const [name, setName] = useState(folder?.name ?? '');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    const save = () => {
        setBusy(true);
        router.visit(folder ? `${url}/${folder.id}` : url, {
            ...saving,
            method: folder ? 'put' : 'post',
            data: { name: name.trim() },
            onSuccess: onClose,
            onError: (errors) => setError(errors.name),
            onFinish: () => setBusy(false),
        });
    };

    return (
        <Dialog heading={t(folder ? 'favorites.folders.rename' : 'favorites.actions.new_folder')} submit={t(folder ? 'ui.submit' : 'ui.create')} busy={busy} onSubmit={save} onClose={onClose}>
            <TextField label={t('favorites.folders.name')} value={name} error={error} maxLength={NAME_LENGTH} required onChange={setName} />
        </Dialog>
    );
}

function DeleteFolder({ url, onClose }: { url: string; onClose: () => void }) {
    const t = useStrings();
    const [busy, setBusy] = useState(false);

    const remove = () => {
        setBusy(true);
        router.delete(url, { ...saving, onFinish: onClose });
    };

    return <Dialog heading={t('favorites.folders.delete')} description={t('favorites.folders.delete_body')} submit={t('ui.confirm')} tone="danger" busy={busy} onSubmit={remove} onClose={onClose} />;
}
