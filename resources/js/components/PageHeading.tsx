import { ChevronDown, ChevronLeft } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useStrings } from '../lib/strings';
import { PathIcon } from './PathIcon';

type Props = {
    children: string;
    icon: string;
    /** Where the phone's back arrow leads. */
    backUrl: string;
    /** The name a phone shows under the title, and the menu it opens. */
    view?: { name: string; label: string; onOpen: () => void };
    end?: ReactNode;
    selection?: ReactNode;
};

/** The title of the page. The top bar is not React, so it is drawn into the place the layout keeps for it. */
export function PageHeading({ children, icon, backUrl, view, end, selection }: Props) {
    const t = useStrings();
    const [target, setTarget] = useState(() => document.getElementById('page-heading'));

    useEffect(() => {
        const find = () => setTarget(document.getElementById('page-heading'));

        find();
        document.addEventListener('alpine:initialized', find);

        return () => document.removeEventListener('alpine:initialized', find);
    }, []);

    const title = <h1 className="fi-topbar-page-title">{children}</h1>;

    return (
        target &&
        createPortal(
            <>
                <a href={backUrl} aria-label={t('phone.back')} className="fi-phone-back sm:hidden">
                    <ChevronLeft className="fi-icon fi-size-md" />
                </a>
                <PathIcon d={icon} className="lucide fi-icon fi-size-md fi-topbar-page-icon" />
                {view ? (
                    <div className="fi-phone-views">
                        {title}
                        <button type="button" aria-haspopup="menu" aria-label={view.label} className="fi-phone-views-btn sm:hidden" onClick={view.onOpen}>
                            <span className="truncate">{view.name}</span>
                            <ChevronDown className="fi-icon fi-size-md" />
                        </button>
                    </div>
                ) : (
                    title
                )}
                {end && <div className="fi-phone-heading-end sm:hidden">{end}</div>}
                {selection && <div className="fi-phone-selecting">{selection}</div>}
            </>,
            target,
        )
    );
}
