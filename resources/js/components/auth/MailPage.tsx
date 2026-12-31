import { Head, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import type { ReactNode } from 'react';
import { Logo } from '../standalone/Logo';
import type { Home } from './StepCard';

// Behind a link in one of our mails.
export function MailPage({ title, className, children }: { title: string; className?: string; children: ReactNode }) {
    const { url, name } = usePage<{ home: Home }>().props.home;

    return (
        <>
            <Head title={title} />
            <header className="flex justify-center px-6 pt-10">
                <a href={url} aria-label={name} className="flex max-sm:min-h-11 max-sm:items-center">
                    <Logo className="h-10 text-black dark:text-white" />
                </a>
            </header>
            <main className={cn('flex flex-1 items-center justify-center p-4 sm:p-6', className)}>
                <div className="w-full max-w-md rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">{children}</div>
            </main>
        </>
    );
}
