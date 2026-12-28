import { ChevronUp } from 'lucide-react';
import { Children, useId, useState, type CSSProperties, type ReactNode } from 'react';
import { useStrings } from '../../lib/strings';

const oneColumn = { '--cols-default': 'repeat(1, minmax(0, 1fr))' } as CSSProperties;
const oneCell = { '--col-span-default': 'span 1 / span 1' } as CSSProperties;

/** Parts under each other, in the elements the panel's styles expect. */
export function Stack({ children, className = '' }: { children: ReactNode; className?: string }) {
    return (
        <div className={`fi-grid fi-sc fi-sc-has-gap ${className}`} style={oneColumn}>
            {Children.toArray(children).map((child, index) => (
                <div key={index} className="fi-grid-col" style={oneCell}>
                    <div className="fi-sc-component">{child}</div>
                </div>
            ))}
        </div>
    );
}

export function Skeleton({ rows, inCard = false }: { rows: number; inCard?: boolean }) {
    return (
        <div className={`fi-record-skeleton ${inCard ? 'fi-record-overview-card' : ''}`} aria-busy="true">
            {Array.from({ length: rows }, (_, row) => (
                <div key={row} className="fi-record-skeleton-row">
                    <span className="fi-record-skeleton-dot" />
                    <span className="fi-record-skeleton-text" />
                    {inCard && <span className="fi-record-skeleton-meta" />}
                </div>
            ))}
        </div>
    );
}

/** Filament's own name for this, so a member keeps the choice made on the other record pages. */
const storageName = (name: string) => `filament:section:collapsed:${name}`;

const readClosed = (name: string) => {
    try {
        return localStorage.getItem(storageName(name)) === 'true';
    } catch {
        return false;
    }
};

const saveClosed = (name: string, isClosed: boolean) => {
    try {
        localStorage.setItem(storageName(name), String(isClosed));
    } catch {
        // Storage throws in Safari private mode and with site data blocked.
    }
};

type SectionProps = {
    heading: ReactNode;
    children: ReactNode;
    className: string;
    /** Under this name the browser remembers whether the section is closed. */
    remembers?: string;
    startsClosed?: boolean;
    onOpen?: () => void;
    end?: ReactNode;
    isFixed?: boolean;
    isDense?: boolean;
};

export function Section({ heading, children, className, remembers, startsClosed = false, onOpen, end, isFixed = false, isDense = false }: SectionProps) {
    const t = useStrings();
    const id = useId();
    const [isClosed, setIsClosed] = useState(() => (remembers ? readClosed(remembers) : startsClosed));

    const toggle = () => {
        if (isClosed) {
            onOpen?.();
        }

        if (remembers) {
            saveClosed(remembers, !isClosed);
        }

        setIsClosed(!isClosed);
    };

    return (
        <div className={`${className} fi-sc-section`}>
            <section aria-labelledby={`${id}-heading`} className={`fi-section fi-section-not-contained fi-section-has-header fi-compact ${isFixed ? '' : 'fi-collapsible'} ${isClosed ? 'fi-collapsed' : ''}`}>
                <header className="fi-section-header" onClick={isFixed ? undefined : toggle}>
                    <div className="fi-section-header-content fi-section-header-content-has-heading">
                        <div className="fi-section-header-text-ctn">
                            <h2 id={`${id}-heading`} className="fi-section-header-heading">
                                {heading}
                            </h2>
                        </div>
                        {end && <div className="fi-section-header-after-ctn">{end}</div>}
                    </div>
                    {!isFixed && (
                        <button
                            type="button"
                            aria-label={t(isClosed ? 'ui.expand' : 'ui.collapse')}
                            aria-expanded={!isClosed}
                            aria-controls={`${id}-content`}
                            className="fi-icon-btn fi-size-md fi-section-collapse-btn"
                            onClick={(event) => {
                                event.stopPropagation();
                                toggle();
                            }}
                        >
                            <ChevronUp className="fi-icon fi-size-md" />
                        </button>
                    )}
                </header>
                <div id={`${id}-content`} className="fi-section-content-ctn">
                    <Stack className={`fi-section-content ${isDense ? 'fi-sc-dense' : ''}`}>{children}</Stack>
                </div>
            </section>
        </div>
    );
}
