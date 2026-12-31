import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useStrings } from '../../../lib/strings';
import { BesideMenu, MenuIcon, menuItemLook, menuLook } from './SideMenu';
import type { SectionLink } from './types';

// The accounts and the two pages about the whole workspace, for a member who may change those. A phone lists them under the
// accounts instead.
export function Sections({ children }: { children: ReactNode }) {
    const t = useStrings();
    const { sections } = usePage<{ sections: SectionLink[] }>().props;

    if (sections.length === 0) {
        return <BesideMenu>{children}</BesideMenu>;
    }

    return (
        <div className="flex flex-col gap-6 md:flex-row">
            <nav aria-label={t('sections')} className={`${menuLook} max-sm:hidden`}>
                {sections.map(({ label, icon, url, isActive }) => (
                    <a key={url} href={url} aria-current={isActive ? 'page' : undefined} className={menuItemLook(isActive)}>
                        <MenuIcon d={icon} />
                        {label}
                    </a>
                ))}
            </nav>
            <BesideMenu>{children}</BesideMenu>
        </div>
    );
}
