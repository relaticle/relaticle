import { useCallback, useState } from 'react';
import type { ChipPart } from './FilterChip';

export type PanelId = 'views' | 'settings' | 'transfer' | 'tools' | 'sort' | 'add' | 'deleted' | number;
type Open = { id: PanelId; part: ChipPart | null };

export type Panels = ReturnType<typeof usePanels>;

/** One menu, popover or sheet of the list is open at a time. */
export function usePanels() {
    const [open, setOpen] = useState<Open | null>(null);
    const [isFromTools, setIsFromTools] = useState(false);

    const show = useCallback((id: PanelId, part: ChipPart | null = null) => setOpen({ id, part }), []);

    const close = useCallback((id: PanelId) => {
        setOpen((current) => (current?.id === id ? null : current));
        setIsFromTools(false);
    }, []);

    const openTools = useCallback(() => {
        setIsFromTools(true);
        setOpen({ id: 'tools', part: null });
    }, []);

    return {
        open,
        isFromTools,
        isOpen: (id: PanelId) => open?.id === id,
        partOf: (id: PanelId) => (open?.id === id ? open.part : null),
        toggle: (id: PanelId) => (open?.id === id ? close(id) : show(id)),
        show,
        close,
        openTools,
        backToTools: isFromTools ? openTools : undefined,
    };
}
