import { cn } from 'cn';
import { Monitor, Moon, Sun, UserCircle } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import type { Frame } from '../../lib/frame';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { chooseTheme, chosenTheme } from '../../lib/theme';
import { Panel, PanelRule } from '../Panel';
import { MenuLinks } from './MenuLinks';

export const THEMES = { light: Sun, dark: Moon, system: Monitor };

export function UserMenu({ user, userMenu, settingsUrl }: Pick<Frame, 'user' | 'userMenu'> & { settingsUrl?: string }) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const [isOpen, setIsOpen] = useState(false);
    const close = () => setIsOpen(false);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger render={<Button variant="ghost" />} aria-label={t('ui.user_menu')} className="size-7 rounded-full border-0 p-0 hover:bg-transparent aria-expanded:bg-transparent dark:aria-expanded:bg-transparent max-sm:size-11 max-lg:pointer-coarse:size-11">
                <img src={user.image} alt="" loading="lazy" className="size-7 rounded-full object-cover ring-1 ring-gray-950/10 dark:ring-white/15" />
            </PopoverTrigger>
            <Panel title={t('ui.user_menu')} align="end" className="w-56" onClose={close}>
                <p className="flex h-10 shrink-0 items-center gap-2 px-3 pt-1 text-sm font-medium text-gray-700 dark:text-gray-200">
                    <UserCircle className="size-5 shrink-0 text-gray-400 dark:text-gray-500" />
                    <span className="truncate">{user.name}</span>
                </p>
                <PanelRule className="mx-0" />
                <ThemeSwitch onChosen={close} />
                {userMenu.map((rows) => (
                    <div key={rows[0]?.name} className="contents">
                        <PanelRule className="mx-0" />
                        <MenuLinks rows={isPhone && settingsUrl ? rows.map((row) => (row.name === 'settings' ? { ...row, url: settingsUrl } : row)) : rows} onChosen={close} />
                    </div>
                ))}
            </Panel>
        </Popover>
    );
}

function ThemeSwitch({ onChosen }: { onChosen: () => void }) {
    const t = useStrings();
    const chosen = chosenTheme();

    const choose = (theme: string) => {
        chooseTheme(theme);
        onChosen();
    };

    return (
        <div role="group" aria-label={t('ui.theme')} className="grid shrink-0 grid-flow-col gap-1">
            {Object.entries(THEMES).map(([theme, Icon]) => (
                <Button
                    key={theme}
                    variant="ghost"
                    data-panel-item=""
                    aria-label={t(`ui.${theme}`)}
                    title={t(`ui.${theme}`)}
                    aria-pressed={theme === chosen}
                    className={cn('h-9 rounded-md text-gray-400 dark:text-gray-500 [&_svg]:size-5!', theme === chosen && 'bg-gray-50 text-primary-500 dark:bg-white/5 dark:text-primary-400')}
                    onClick={() => choose(theme)}
                >
                    <Icon />
                </Button>
            ))}
        </div>
    );
}
