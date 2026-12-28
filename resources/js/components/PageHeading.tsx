import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

export function PageHeading({ children }: { children: ReactNode }) {
    const [target, setTarget] = useState(() => document.getElementById('page-heading'));

    useEffect(() => {
        const find = () => setTarget(document.getElementById('page-heading'));

        find();
        document.addEventListener('alpine:initialized', find);

        return () => document.removeEventListener('alpine:initialized', find);
    }, []);

    return target && createPortal(<h1 className="fi-topbar-page-title">{children}</h1>, target);
}
