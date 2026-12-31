import { useSyncExternalStore } from 'react';

const OPEN = 'filament:sidebar:open';
const OPEN_ON_DESKTOP = 'filament:sidebar:desktop_open';
const CLOSED_GROUPS = 'filament:sidebar:collapsed_groups';

type State = { isWide: boolean; isOpen: boolean; closedGroups: string[] };

const read = <Value>(key: string, fallback: Value): Value => {
    try {
        return (JSON.parse(localStorage.getItem(key) ?? 'null') as Value | null) ?? fallback;
    } catch {
        return fallback;
    }
};

const write = (key: string, value: unknown) => {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {}
};

const wide = window.matchMedia('(min-width: 64rem)');
const listeners = new Set<() => void>();
const opened = () => wide.matches && read(OPEN_ON_DESKTOP, true);

let state: State = { isWide: wide.matches, isOpen: opened(), closedGroups: read<string[]>(CLOSED_GROUPS, []) };

const change = (next: Partial<State>) => {
    state = { ...state, ...next };
    listeners.forEach((tell) => tell());
};

wide.addEventListener('change', () => change({ isWide: wide.matches, isOpen: opened() }));

// The Livewire pages keep the same choice, under the same names.
export const setSidebarOpen = (isOpen: boolean) => {
    change({ isOpen });
    write(OPEN, isOpen);

    if (state.isWide) {
        write(OPEN_ON_DESKTOP, isOpen);
    }
};

export const toggleGroup = (name: string) => {
    const { closedGroups } = state;
    const next = closedGroups.includes(name) ? closedGroups.filter((group) => group !== name) : [...closedGroups, name];

    change({ closedGroups: next });
    write(CLOSED_GROUPS, next);
};

const watch = (changed: () => void) => {
    listeners.add(changed);

    return () => listeners.delete(changed);
};

export const useSidebar = () => useSyncExternalStore(watch, () => state);
