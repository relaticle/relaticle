import { Head, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import type { ReactNode } from 'react';
import { Logo } from '../standalone/Logo';

export type Home = { url: string; name: string };

type Props = { title?: string; icon: ReactNode; heading: string; isNarrow?: boolean; children: ReactNode };

// One question between two pages, such as the code after a password.
export function StepCard({ heading, title = heading, icon, isNarrow = false, children }: Props) {
    const { url, name } = usePage<{ home: Home }>().props.home;

    return (
        <>
            <Head title={title} />
            <div className={cn('flex flex-1 flex-col items-center justify-center gap-8 px-4 py-8 max-sm:justify-start sm:px-6', isNarrow && 'max-sm:gap-5')}>
                <header>
                    <a href={url} aria-label={name} className="flex max-sm:min-h-11 max-sm:items-center">
                        <Logo className="h-8 text-black dark:text-white" />
                    </a>
                </header>
                <main className={cn('w-full rounded-2xl border border-gray-200 bg-white shadow-sm sm:p-8 dark:border-gray-800 dark:bg-gray-900', isNarrow ? 'max-w-sm p-6' : 'max-w-md p-5')}>
                    <div className={cn('flex flex-col items-center text-center text-gray-950 dark:text-white', isNarrow ? 'gap-4 text-xl font-semibold' : 'gap-5 text-2xl font-bold')}>
                        {icon}
                        <h1 className="tracking-tight">{heading}</h1>
                    </div>
                    {children}
                </main>
            </div>
        </>
    );
}
