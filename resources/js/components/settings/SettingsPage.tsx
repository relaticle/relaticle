import { Head, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useMemo, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useFrame } from '../../lib/frame';
import { OwnStrings, translator, type Strings } from '../../lib/strings';
import { AppLayout } from '../AppLayout';
import { SidebarRow } from '../frame/SidebarRow';
import { PageHeading, type Trail } from '../PageHeading';
import { PathIcon } from '../PathIcon';

export type SettingsLink = { label: string; icon: string; url: string; isActive: boolean };

type Props = { title: string; children: ReactNode };

export const accountLayout = (page: ReactNode) => <AppLayout isAccount>{page}</AppLayout>;

// A page of the signed-in member: Profile, Security and the rest. It takes `accountLayout` as its layout.
export function AccountPage({ title, children }: Props) {
    const { menu, label } = useMenu();

    return (
        <div className="mx-auto w-full max-w-6xl px-4 py-4 max-md:flex max-md:flex-col max-md:gap-6 sm:px-6 sm:py-14 md:grid md:grid-cols-[18rem_minmax(0,1fr)] md:items-start md:gap-8 lg:px-8">
            <SettingsHeading>{title}</SettingsHeading>
            <FoldedMenu menu={menu} label={label} />
            <nav aria-label={label} className="top-14 hidden md:sticky md:block">
                <ul className="flex flex-col gap-0.5">
                    {menu.map((link) => (
                        <li key={link.url}>
                            <SidebarRow icon={<PathIcon d={link.icon} />} label={link.label} href={link.url} isActive={link.isActive} />
                        </li>
                    ))}
                </ul>
            </nav>
            <Sections>{children}</Sections>
        </div>
    );
}

// A page of the workspace: General, Members and the rest. It stays inside the app, under a strip of tabs.
export function WorkspacePage({ title, trail, children }: Props & { trail?: Trail }) {
    const { menu, label } = useMenu();

    return (
        <div className="flex flex-col gap-6 px-4 py-4 sm:py-6 md:gap-8 md:px-6 lg:px-8">
            <SettingsHeading trail={trail}>{title}</SettingsHeading>
            <FoldedMenu menu={menu} label={label} />
            <nav
                ref={showOpenTab}
                aria-label={label}
                className="relative hidden w-fit max-w-full gap-1 self-start overflow-x-auto rounded-xl bg-white p-2 shadow-sm ring-1 ring-gray-950/5 md:flex dark:bg-gray-900 dark:ring-white/10"
            >
                {menu.map(({ label: tab, icon, url, isActive }) => (
                    <a
                        key={url}
                        href={url}
                        aria-current={isActive ? 'page' : undefined}
                        className="group/tab flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium whitespace-nowrap text-gray-500 outline-none transition duration-75 hover:bg-gray-50 hover:text-gray-700 focus-visible:bg-gray-50 focus-visible:text-gray-700 aria-[current]:bg-gray-50 aria-[current]:text-primary-700 max-lg:pointer-coarse:min-h-11 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200 dark:focus-visible:bg-white/5 dark:aria-[current]:bg-white/5 dark:aria-[current]:text-primary-400"
                    >
                        <PathIcon d={icon} className="size-5 shrink-0 text-gray-400 group-aria-[current]/tab:text-primary-700 dark:text-gray-500 dark:group-aria-[current]/tab:text-primary-400" />
                        {tab}
                    </a>
                ))}
            </nav>
            <Sections>{children}</Sections>
        </div>
    );
}

// The strip is wider than a tablet, and its width settles with the font.
const showOpenTab = (strip: HTMLElement | null) => {
    void document.fonts.ready.then(() => {
        const tab = strip?.querySelector<HTMLElement>('[aria-current]');

        if (strip && tab) {
            const padding = tab.offsetTop;

            strip.scrollLeft = tab.offsetLeft + tab.offsetWidth + padding - strip.clientWidth;
        }
    });
};

// The dialogs and pickers inside also need the words of the frame, such as Cancel.
function Sections({ children }: { children: ReactNode }) {
    const { ui } = useFrame().strings;
    const { strings } = usePage<{ strings: Strings }>().props;

    return (
        <OwnStrings value={useMemo(() => ({ ...strings, ui: { ...(ui as Strings), ...(strings.ui as Strings) } }), [strings, ui])}>
            <div className="flex min-w-0 flex-col gap-6 max-sm:gap-9">{children}</div>
        </OwnStrings>
    );
}

// On a phone every settings page leads back to the list of them all, or to the page it belongs to.
function SettingsHeading({ trail, children }: { trail?: Trail; children: string }) {
    const { settingsUrl, strings } = useFrame();

    return (
        <>
            <Head title={children} />
            <PageHeading trail={trail} backUrl={trail ? null : settingsUrl} backLabel={translator(strings)('phone.back_to_settings')}>
                {children}
            </PageHeading>
        </>
    );
}

const useMenu = () => ({ menu: usePage<{ menu: SettingsLink[] }>().props.menu, label: translator(useFrame().strings)('ui.settings') });

// Between a phone, which has the list of all settings, and a tablet, which has room for the menu.
function FoldedMenu({ menu, label }: { menu: SettingsLink[]; label: string }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger render={<Button variant="outline" aria-label={label} />} className="hidden h-9 w-full justify-between px-3 sm:max-md:flex pointer-coarse:h-11">
                {menu.find(({ isActive }) => isActive)?.label}
                <ChevronDown />
            </DropdownMenuTrigger>
            <DropdownMenuContent sideOffset={8} className="w-xs">
                {menu.map(({ label: page, icon, url }) => (
                    <DropdownMenuItem key={url} render={<a href={url} />}>
                        <PathIcon d={icon} />
                        {page}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
