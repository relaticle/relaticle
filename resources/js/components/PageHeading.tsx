import { ChevronDown, ChevronLeft } from 'lucide-react';
import { useContext, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useStrings } from '../lib/strings';
import { ButtonLink } from './ButtonLink';
import { HeadingPlace } from './frame/Frame';
import { PathIcon } from './PathIcon';

export type Trail = { url: string; label: string; icon: string };

type Props = {
    children: string;
    icon?: string;
    // The page this one belongs to. A phone leads back to it.
    trail?: Trail;
    backUrl: string | null;
    backLabel?: string;
    view?: { name: string; label: string; onOpen: () => void };
    end?: ReactNode;
};

// What a page shows in the top bar.
export function TopbarSlot({ children }: { children: ReactNode }) {
    const place = useContext(HeadingPlace);

    return place && createPortal(children, place);
}

// The list a page belongs to, before its own name. On a phone it is a back button, and its label stays for screen readers.
export function BackLink({ href, icon, children }: { href: string; icon: string; children: ReactNode }) {
    return (
        <>
            <a
                href={href}
                className="touch-target relative -ml-1.5 inline-flex shrink-0 items-center gap-1.5 rounded-md px-1.5 py-0.5 font-normal text-muted-foreground transition-colors outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring max-sm:-mr-2 max-sm:-ml-3 max-sm:size-11 max-sm:justify-center max-sm:p-0"
            >
                <ChevronLeft className="size-6 sm:hidden" />
                <PathIcon d={icon} className="size-4 max-sm:hidden" />
                <span className="max-sm:sr-only">{children}</span>
            </a>
            <span className="-mr-1 -ml-2.5 text-gray-300 max-sm:hidden dark:text-gray-600" aria-hidden="true">
                /
            </span>
        </>
    );
}

export const barButton = 'relative size-11 rounded-lg text-gray-600 hover:bg-transparent active:bg-muted dark:text-gray-300 [&_svg]:size-5.5!';

export function PageHeading({ children, icon, trail, backUrl, backLabel, view, end }: Props) {
    const t = useStrings();

    return (
        <TopbarSlot>
            {trail && (
                <BackLink href={trail.url} icon={trail.icon}>
                    {trail.label}
                </BackLink>
            )}
            {backUrl && (
                <ButtonLink variant="ghost" href={backUrl} aria-label={backLabel ?? t('phone.back')} className={`${barButton} -mr-2 -ml-3 sm:hidden [&_svg]:size-6!`}>
                    <ChevronLeft />
                </ButtonLink>
            )}
            {icon && <PathIcon d={icon} className="-mr-1.5 size-4 shrink-0 text-muted-foreground max-sm:hidden" />}
            <div className="min-w-0 max-sm:relative max-sm:flex max-sm:h-11 max-sm:flex-col max-sm:justify-center max-sm:leading-tight">
                <h1 className="min-w-0 truncate">{children}</h1>
                {view && (
                    <button
                        type="button"
                        aria-haspopup="menu"
                        aria-label={view.label}
                        className="flex min-w-0 items-center gap-1 text-xs/4 font-normal text-muted-foreground outline-none after:absolute after:-inset-x-1 after:inset-y-0 after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-ring sm:hidden"
                        onClick={view.onOpen}
                    >
                        <span className="truncate">{view.name}</span>
                        <ChevronDown className="size-3.5 shrink-0" />
                    </button>
                )}
            </div>
            {end && <div className="-mr-3 ml-auto flex shrink-0 items-center sm:hidden">{end}</div>}
        </TopbarSlot>
    );
}
