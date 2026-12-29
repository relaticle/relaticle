import { ChevronDown, ChevronLeft } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useStrings } from '../lib/strings';
import { ButtonLink } from './ButtonLink';
import { PathIcon } from './PathIcon';

type Props = {
    children: string;
    icon: string;
    backUrl: string;
    view: { name: string; label: string; onOpen: () => void };
    end?: ReactNode;
};

// The top bar is not React, so what a page shows there is drawn into the place the layout keeps for it.
export function TopbarSlot({ children }: { children: ReactNode }) {
    const [target, setTarget] = useState(() => document.getElementById('page-heading'));

    useEffect(() => {
        const find = () => setTarget(document.getElementById('page-heading'));

        find();
        document.addEventListener('alpine:initialized', find);

        return () => document.removeEventListener('alpine:initialized', find);
    }, []);

    return target && createPortal(children, target);
}

export const barButton = 'relative size-11 rounded-lg text-gray-600 hover:bg-transparent active:bg-muted dark:text-gray-300 [&_svg]:size-5.5!';

export function PageHeading({ children, icon, backUrl, view, end }: Props) {
    const t = useStrings();

    return (
        <TopbarSlot>
            <ButtonLink variant="ghost" href={backUrl} aria-label={t('phone.back')} className={`${barButton} -mr-2 -ml-3 sm:hidden [&_svg]:size-6!`}>
                <ChevronLeft />
            </ButtonLink>
            <PathIcon d={icon} className="-mr-1.5 size-4 shrink-0 text-muted-foreground max-sm:hidden" />
            <div className="min-w-0 max-sm:relative max-sm:flex max-sm:h-11 max-sm:flex-col max-sm:justify-center max-sm:leading-tight">
                <h1 className="min-w-0 truncate">{children}</h1>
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
            </div>
            {end && <div className="-mr-3 ml-auto flex shrink-0 items-center sm:hidden">{end}</div>}
        </TopbarSlot>
    );
}
