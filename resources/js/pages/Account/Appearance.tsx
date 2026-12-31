import { usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { useState } from 'react';
import { THEMES } from '../../components/frame/UserMenu';
import { Section } from '../../components/settings/Section';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { useStrings } from '../../lib/strings';
import { chooseAccent, chooseTheme, chosenAccent, chosenTheme } from '../../lib/theme';

type Theme = keyof typeof THEMES;
type Props = { themes: Theme[]; accents: { name: string | null; label: string; color: string }[] };

export default function Appearance() {
    const t = useStrings();
    const { themes, accents } = usePage<Props>().props;
    const [theme, setTheme] = useState(chosenTheme);
    const [accent, setAccent] = useState(chosenAccent);

    return (
        <AccountPage title={t('title')}>
            <Section isRoomy heading={t('theme.heading')} description={t('theme.description')}>
                <div className="grid grid-cols-3 gap-2 sm:gap-4">
                    {themes.map((mode) => {
                        const Icon = THEMES[mode];

                        return (
                            <button
                                key={mode}
                                type="button"
                                aria-pressed={mode === theme}
                                className="flex min-w-0 flex-col gap-3 rounded-xl border border-gray-200 p-3 text-left outline-none transition not-aria-pressed:hover:border-gray-300 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background aria-pressed:border-primary-600 aria-pressed:ring-1 aria-pressed:ring-primary-600 max-sm:gap-2 max-sm:p-1.5 dark:border-white/10 dark:not-aria-pressed:hover:border-white/20 dark:aria-pressed:border-primary-600"
                                onClick={() => {
                                    chooseTheme(mode);
                                    setTheme(mode);
                                }}
                            >
                                <Preview theme={mode} />
                                <span className="flex items-center gap-2 px-1 pb-1 text-sm font-medium text-gray-950 max-[22.5rem]:gap-1 max-[22.5rem]:px-0 dark:text-white">
                                    <Icon className="size-4 shrink-0" />
                                    {t(`theme.modes.${mode}`)}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </Section>
            <Section isRoomy heading={t('accent.heading')} description={t('accent.description')}>
                <div className="flex flex-wrap items-center gap-3 max-sm:grid max-sm:grid-cols-5 max-sm:justify-items-center max-sm:gap-y-4">
                    {accents.map(({ name, label, color }) => (
                        <button
                            key={label}
                            type="button"
                            aria-label={label}
                            aria-pressed={name === accent}
                            title={label}
                            style={{ backgroundColor: color, '--tw-ring-color': color } as React.CSSProperties}
                            className="size-7 rounded-full outline-offset-4 transition not-aria-pressed:hover:scale-110 focus-visible:outline-2 focus-visible:outline-ring aria-pressed:ring-2 aria-pressed:ring-offset-2 aria-pressed:ring-offset-background max-sm:size-11 tablet:size-11"
                            onClick={() => {
                                chooseAccent(name);
                                setAccent(name);
                            }}
                        />
                    ))}
                </div>
            </Section>
        </AccountPage>
    );
}

Appearance.layout = accountLayout;

const panes = {
    light: { back: 'bg-gray-50', menu: 'bg-gray-300', page: 'bg-white', line: 'bg-gray-200' },
    dark: { back: 'bg-gray-900', menu: 'bg-gray-700', page: 'bg-gray-800', line: 'bg-gray-700' },
};

// The app in small. The theme of the system is shown as both halves.
const Preview = ({ theme }: { theme: Theme }) => (
    <span aria-hidden="true" className="flex h-24 w-full overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">
        {(theme === 'system' ? (['light', 'dark'] as const) : [theme]).map((mode) => {
            const look = panes[mode];

            return (
                <span key={mode} className={cn('flex flex-1 gap-1.5 p-2', look.back)}>
                    <span className="flex w-1/3 flex-col gap-1">
                        {['w-full', 'w-3/4', 'w-3/4', 'w-3/4'].map((width, line) => (
                            <span key={line} className={cn('h-1.5 rounded-full', width, look.menu)} />
                        ))}
                    </span>
                    <span className={cn('flex flex-1 flex-col gap-1 rounded p-1.5', look.page)}>
                        {['w-full', 'w-2/3', 'w-full', 'w-2/3', 'w-full'].map((width, line) => (
                            <span key={line} className={cn('h-1.5 rounded-full', width, look.line)} />
                        ))}
                    </span>
                </span>
            );
        })}
    </span>
);
