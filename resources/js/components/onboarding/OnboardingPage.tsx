import { Head, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { LegalLinks } from '../standalone/LegalLinks';
import { Logo } from '../standalone/Logo';
import { PostButton } from '../standalone/PostButton';

type Shell = { signedInAs: string; signOut: { label: string; url: string }; copyright: string; legal: { label: string; url: string }[] };

// The logo, a card with the question beside a drawing of the app, and the small print. A phone shows the question alone.
export function OnboardingPage({ title, preview, children }: { title: string; preview: ReactNode; children: ReactNode }) {
    const { signedInAs, signOut, copyright, legal } = usePage<{ shell: Shell }>().props.shell;

    return (
        <>
            <Head title={title} />
            <main className="my-16 flex flex-1 flex-col max-sm:my-0 max-sm:px-4">
                <div className="flex justify-center py-6 max-sm:justify-start max-sm:py-4">
                    <Logo className="h-8 text-gray-900 dark:text-white" />
                </div>
                <div className="mx-auto flex w-full max-w-240 flex-1 rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 max-sm:rounded-none max-sm:bg-transparent max-sm:shadow-none max-sm:ring-0 sm:overflow-hidden dark:bg-gray-900 dark:ring-white/10 dark:max-sm:bg-transparent">
                    {/* The row of buttons on a phone covers no field that is scrolled to. */}
                    <div className="flex min-w-0 flex-1 flex-col sm:p-12 max-sm:**:data-[slot=field]:scroll-mb-24">{children}</div>
                    <div className="hidden w-[48%] shrink-0 border-l border-gray-950/5 bg-gray-50 lg:block dark:border-white/10 dark:bg-gray-950">{preview}</div>
                </div>
                <footer className="flex flex-col gap-3 px-4 py-6">
                    <div className="flex flex-wrap items-center justify-center gap-x-2 text-sm text-gray-500 dark:text-gray-400">
                        <span className="min-w-0 wrap-break-word">{signedInAs}</span>
                        <PostButton url={signOut.url} className="max-sm:my-0">
                            {signOut.label}
                        </PostButton>
                    </div>
                    <LegalLinks copyright={copyright} links={legal} />
                </footer>
            </main>
        </>
    );
}

type HeadingProps = { title: string; description?: ReactNode; hint?: string; isAnnounced?: boolean };

// Takes the focus when the question changes, so a screen reader starts reading there.
export function StepHeading({ title, description, hint, isAnnounced = true }: HeadingProps) {
    const heading = useRef<HTMLHeadingElement>(null);

    useEffect(() => {
        if (isAnnounced) {
            window.scrollTo(0, 0);
            heading.current?.focus({ preventScroll: true });
        }
    }, [isAnnounced, title]);

    return (
        <div className="text-sm text-gray-500 dark:text-gray-400">
            <h1 ref={heading} tabIndex={-1} className="text-xl font-bold tracking-tight text-gray-950 outline-none max-sm:text-2xl/8 dark:text-white">
                {title}
            </h1>
            {description && <p className="mt-1 max-sm:text-base/6">{description}</p>}
            {hint && <p className="mt-2">{hint}</p>}
        </div>
    );
}

const quietLink = 'touch-target relative font-medium text-gray-500 hover:text-gray-700 max-sm:min-h-11 dark:text-gray-400 dark:hover:text-gray-300';

export const BackButton = ({ onClick, children }: { onClick: () => void; children: ReactNode }) => (
    <button type="button" className={cn('mb-6 flex items-center gap-x-1 self-start text-xs max-sm:text-sm', quietLink)} onClick={onClick}>
        <ArrowLeft className="size-3.5" />
        {children}
    </button>
);

export const CancelLink = ({ href, children }: { href: string; children: ReactNode }) => (
    <a href={href} className={cn('mt-3 inline-flex items-center self-center text-sm', quietLink)}>
        {children}
    </a>
);

// Rests on the bottom of the visible screen of a phone, above its keyboard.
export const StepActions = ({ children }: { children: ReactNode }) => (
    <div className="mt-auto pt-6 max-sm:sticky max-sm:bottom-(--keyboard-height,0px) max-sm:z-10 max-sm:-mx-4 max-sm:bg-white max-sm:px-4 max-sm:py-3 dark:max-sm:bg-gray-950">{children}</div>
);
