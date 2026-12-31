import { ArrowLeft } from 'lucide-react';
import type { Ref } from 'react';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { FrameLink } from './FrameLink';

export function AccountTopbar({ heading }: { heading: Ref<HTMLDivElement> }) {
    const t = useStrings();
    const home = useFrame().tabs.find(({ name }) => name === 'home');

    return (
        <header data-slot="topbar" className="shrink-0 border-b border-gray-200 bg-(--surface-page-bg) py-3 max-sm:sticky max-sm:top-0 max-sm:z-30 max-sm:pt-[env(safe-area-inset-top)] max-sm:pb-0 dark:border-white/10">
            <div className="mx-auto flex w-full max-w-6xl items-center gap-3 px-4 max-sm:h-13 sm:px-6 lg:px-8">
                {home && (
                    <FrameLink
                        href={home.url}
                        className="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-2 py-1 text-sm font-medium text-gray-600 outline-none transition hover:bg-gray-100 hover:text-gray-950 focus-visible:ring-2 focus-visible:ring-ring max-sm:hidden max-lg:pointer-coarse:min-h-11 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white"
                    >
                        <ArrowLeft className="size-4" />
                        {t('ui.back_to_app')}
                    </FrameLink>
                )}
                <div ref={heading} className="flex min-w-0 flex-1 items-center gap-3 text-base font-semibold text-gray-950 sm:text-sm dark:text-white" />
            </div>
        </header>
    );
}
