import { Head, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import type { ReactNode } from 'react';
import { Logo } from '../standalone/Logo';
import { Sentence } from '../standalone/Sentence';

export type Shell = {
    home: string;
    name: string;
    terms: { url: string; text: string; label: string } | null;
    copyright: string;
    links: { label: string; url: string }[];
};

const link = 'underline underline-offset-2 hover:text-gray-700 dark:hover:text-gray-300';

type Props = { title: string; heading?: string; below?: ReactNode; corner?: ReactNode; children: ReactNode };

// The logo, one narrow column and the small print: every page about signing in.
export function AccountPage({ title, heading, below, corner, children }: Props) {
    const { home, name, terms, copyright, links } = usePage<{ shell: Shell }>().props.shell;

    return (
        <>
            <Head title={title} />
            {corner && <div className="absolute top-0 right-0 flex h-16 items-center pr-2.5 sm:pr-4 md:pr-6 lg:pr-8 [&_img]:size-8 sm:pointer-fine:[&_button]:size-8">{corner}</div>}
            <header className="flex justify-center px-6 pt-10">
                <a href={home} aria-label={name} className="max-sm:inline-flex max-sm:min-h-11 max-sm:items-center">
                    <Logo className="h-10 text-black dark:text-white" />
                </a>
            </header>
            <main className="mx-auto my-16 flex w-full max-w-md flex-1 flex-col justify-center gap-6 px-6 sm:px-12 sm:py-12 max-sm:my-4 max-sm:justify-start max-sm:py-6">
                {heading && (
                    <div className="flex flex-col items-center gap-2 text-center">
                        <h1 className="text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{heading}</h1>
                        {below}
                    </div>
                )}
                {children}
            </main>
            <footer className="mx-auto w-full max-w-md px-6 pb-8 text-center text-sm text-gray-500 dark:text-gray-400">
                {terms && (
                    <p>
                        <Sentence text={terms.text} place=":terms">
                            <a href={terms.url} className={cn(link, 'max-sm:relative max-sm:after:absolute max-sm:after:inset-x-0 max-sm:after:-inset-y-3.5')}>
                                {terms.label}
                            </a>
                        </Sentence>
                    </p>
                )}
                <p className={cn('flex flex-wrap items-center justify-center gap-x-6 gap-y-1', terms && 'mt-4')}>
                    <span>{copyright}</span>
                    {links.map(({ label, url }) => (
                        <a key={url} href={url} className={cn(link, 'max-sm:inline-flex max-sm:min-h-11 max-sm:items-center')}>
                            {label}
                        </a>
                    ))}
                </p>
            </footer>
        </>
    );
}
