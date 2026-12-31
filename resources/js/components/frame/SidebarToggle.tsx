import { PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import { Hint } from '@/components/ui/tooltip';
import { focusSoon } from '../../lib/screen';
import { setSidebarOpen, useSidebar } from '../../lib/sidebar';
import { useStrings } from '../../lib/strings';
import { useWindowKey } from '../../lib/window-event';

export const modifier = navigator.platform.toLowerCase().includes('mac') ? '⌘' : 'Ctrl+';

const look =
    'absolute top-2 z-20 flex size-8 items-center justify-center rounded-lg text-gray-400 outline-none hover:bg-(--surface-sidebar-hover-bg) hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring dark:text-gray-500 dark:hover:text-gray-200 [&>svg]:size-5';

// One of the two shows at a time: in the sidebar to close it, and in the top bar to bring it back.
export function SidebarToggle({ opens }: { opens: boolean }) {
    const t = useStrings();
    const label = t(opens ? 'ui.expand' : 'ui.collapse');

    const toggle = (hasFocus: boolean) => {
        setSidebarOpen(opens);

        if (hasFocus) {
            focusSoon('[data-sidebar-toggle]');
        }
    };

    return (
        <Hint text={`${label}  ${modifier}\\`}>
            <button
                type="button"
                data-sidebar-toggle=""
                aria-label={label}
                aria-expanded={!opens}
                aria-controls="sidebar"
                className={opens ? `${look} left-4.5 animate-in delay-130 duration-110 fill-mode-both fade-in-0` : `${look} right-4.5 animate-in delay-90 duration-110 fill-mode-both fade-in-0`}
                onClick={(event) => toggle(event.currentTarget === document.activeElement)}
            >
                {opens ? <PanelLeftOpen /> : <PanelLeftClose />}
            </button>
        </Hint>
    );
}

export function useSidebarKey() {
    const { isWide, isOpen } = useSidebar();

    useWindowKey((event) => {
        if (isWide && (event.metaKey || event.ctrlKey) && event.key === '\\' && !event.repeat) {
            const hadFocus = document.activeElement?.matches('[data-sidebar-toggle]');

            event.preventDefault();
            setSidebarOpen(!isOpen);

            if (hadFocus) {
                focusSoon('[data-sidebar-toggle]');
            }
        }
    });
}
