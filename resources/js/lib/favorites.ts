import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent, type RefObject } from 'react';
import { swallowNextClick } from './clicks';
import type { Favorite, Folder } from './frame';

export type FavoriteTree = (Folder | Favorite)[];
export type Place = { folder: string | null; index: number };
export type Drag = { id: string; name: string; place: Place; x: number; y: number };

const START_DISTANCE = 4;
const TOUCH_DELAY = 200;

export const isFolder = (item: Folder | Favorite): item is Folder => 'items' in item;

export const rowsOf = (tree: FavoriteTree, folder: string | null): FavoriteTree => (folder === null ? tree : (tree.filter(isFolder).find(({ id }) => id === folder)?.items ?? []));

const insert = <Item>(items: Item[], index: number, item: Item) => [...items.slice(0, index), item, ...items.slice(index)];

export const moveTo = (tree: FavoriteTree, id: string, { folder, index }: Place): FavoriteTree => {
    const item = tree.flatMap((entry) => (isFolder(entry) ? [entry, ...entry.items] : [entry])).find((entry) => entry.id === id);

    if (!item) {
        return tree;
    }

    const others = tree.filter((entry) => entry !== item).map((entry) => (isFolder(entry) ? { ...entry, items: entry.items.filter((inner) => inner !== item) } : entry));

    return folder === null || isFolder(item)
        ? insert(others, index, item)
        : others.map((entry) => (isFolder(entry) && entry.id === folder ? { ...entry, items: insert(entry.items, index, item) } : entry));
};

const middleOf = (element: Element) => {
    const { top, height } = element.getBoundingClientRect();

    return top + height / 2;
};

const others = (list: Element, id: string) => [...list.querySelectorAll<HTMLElement>(':scope > [data-favorite]')].filter((row) => row.dataset.favorite !== id);

// Between which rows a drop at this height lands. A folder takes favorites while it is open, and never another folder.
const placeAt = (list: Element, id: string, goesInFolders: boolean, y: number): Place => {
    const rows = others(list, id);

    for (const [index, row] of rows.entries()) {
        const inner = goesInFolders ? row.querySelector('[data-favorite-folder]') : null;

        if (y < middleOf(row.firstElementChild!)) {
            return { folder: null, index };
        }

        if (inner && y < row.getBoundingClientRect().bottom) {
            const inside = others(inner, id);
            const next = inside.findIndex((favorite) => y < middleOf(favorite));

            return { folder: row.dataset.favorite!, index: next < 0 ? inside.length : next };
        }
    }

    return { folder: null, index: rows.length };
};

export function useFavoriteDrag(list: RefObject<HTMLElement | null>, drop: (id: string, place: Place) => void) {
    const [drag, setDrag] = useState<Drag | null>(null);
    const isHeld = useRef(false);

    // Safari only lets a listener that was there before the touch stop the page from scrolling.
    useEffect(() => {
        const area = list.current;
        const hold = (event: TouchEvent) => isHeld.current && event.preventDefault();

        area?.addEventListener('touchmove', hold, { passive: false });

        return () => area?.removeEventListener('touchmove', hold);
    }, [list]);

    const start = (item: Folder | Favorite) => (event: ReactPointerEvent) => {
        if (event.button !== 0) {
            return;
        }

        const { clientX, clientY, pointerType } = event;
        const isTouch = pointerType === 'touch';
        const timer = isTouch ? setTimeout(() => (isHeld.current = true), TOUCH_DELAY) : undefined;
        let latest: Drag | null = null;

        isHeld.current = !isTouch;

        const move = (moved: PointerEvent) => {
            if (!latest && Math.hypot(moved.clientX - clientX, moved.clientY - clientY) < START_DISTANCE) {
                return;
            }

            if (!isHeld.current || !list.current) {
                stop();

                return;
            }

            moved.preventDefault();
            latest = { id: item.id, name: item.name, place: placeAt(list.current, item.id, !isFolder(item), moved.clientY), x: moved.clientX, y: moved.clientY };
            setDrag(latest);
        };

        const stop = () => {
            clearTimeout(timer);
            isHeld.current = false;
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', end);
            window.removeEventListener('pointercancel', stop);
            window.removeEventListener('keydown', cancel, true);
            setDrag(null);
        };

        const cancel = (pressed: KeyboardEvent) => {
            if (latest && pressed.key === 'Escape') {
                pressed.stopPropagation();
                stop();
                swallowNextClick();
            }
        };

        const end = () => {
            stop();

            if (latest) {
                swallowNextClick();
                drop(latest.id, latest.place);
            }
        };

        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', end);
        window.addEventListener('pointercancel', stop);
        window.addEventListener('keydown', cancel, true);
    };

    return { drag, start };
}
