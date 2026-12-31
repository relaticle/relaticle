import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { useState, type MouseEvent } from 'react';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';

// The phone's way between the main pages. While rows are ticked the bulk bar takes this place.
export function BottomTabs({ hasNews }: { hasNews: boolean }) {
    const t = useStrings();
    const { tabs } = useFrame();
    const { url: page } = usePage();
    const [tapped, setTapped] = useState<{ name: string; from: string } | null>(null);
    const isOnItsWay = tapped?.from === page;

    const tap = (event: MouseEvent, name: string, url: string) => {
        if (new URL(url, window.location.href).pathname !== window.location.pathname) {
            setTapped({ name, from: page });

            return;
        }

        event.preventDefault();
        window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    };

    return (
        <nav
            aria-label={t('ui.tabs')}
            data-slot="bottom-tabs"
            className="sticky bottom-0 z-25 box-content flex h-(--bottom-nav-height) shrink-0 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)] in-data-selecting:invisible in-data-typing:hidden sm:hidden dark:border-white/10 dark:bg-gray-900"
        >
            {tabs.map(({ name, label, icon, url, isActive }) => (
                <a
                    key={name}
                    href={url}
                    data-tab={name}
                    aria-current={isActive ? 'page' : undefined}
                    className={cn(
                        'flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-[0.6875rem] font-medium max-[22.5rem]:text-[0.625rem] max-[22.5rem]:tracking-tight [@media(orientation:landscape)_and_(height<30rem)]:flex-row [@media(orientation:landscape)_and_(height<30rem)]:gap-1.5 [@media(orientation:landscape)_and_(height<30rem)]:text-xs',
                        (isOnItsWay ? tapped.name === name : isActive) ? 'text-primary-600 dark:text-primary-400' : 'text-gray-500 dark:text-gray-400',
                    )}
                    onClick={(event) => tap(event, name, url)}
                >
                    <span className="relative">
                        <PathIcon d={icon} className="size-6 [@media(orientation:landscape)_and_(height<30rem)]:size-5" />
                        {name === 'home' && hasNews && !isActive && (
                            <span className="absolute -top-0.5 -right-0.5 size-2 rounded-full bg-primary-600 ring-2 ring-white dark:bg-primary-400 dark:ring-gray-900">
                                <span className="sr-only">{t('phone.unread')}</span>
                            </span>
                        )}
                    </span>
                    <span className="max-w-full truncate">{label}</span>
                </a>
            ))}
        </nav>
    );
}
