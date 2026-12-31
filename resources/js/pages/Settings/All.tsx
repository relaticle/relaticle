import { Head, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { FrameLink } from '../../components/frame/FrameLink';
import { PageHeading } from '../../components/PageHeading';
import { PathIcon } from '../../components/PathIcon';
import type { SettingsLink } from '../../components/settings/SettingsPage';
import { useFrame } from '../../lib/frame';
import { translator, useStrings } from '../../lib/strings';

// The way to every settings page on a phone.
export default function All() {
    const t = useStrings();
    const { tabs, strings } = useFrame();
    const { groups } = usePage<{ groups: { label: string; links: SettingsLink[] }[] }>().props;
    const home = tabs.find(({ name }) => name === 'home');

    return (
        <div className="mx-auto w-full max-w-2xl py-6 max-sm:max-w-176 max-sm:py-3">
            <Head title={t('title')} />
            <PageHeading backUrl={home?.url ?? null} backLabel={translator(strings)('ui.back_to_app')}>
                {t('title')}
            </PageHeading>
            {groups.map(({ label, links }, place) => (
                <section key={place} aria-labelledby={`settings-${place}`}>
                    <h2 id={`settings-${place}`} className="pt-6 pb-1 text-sm font-medium text-muted-foreground max-sm:px-4">
                        {label}
                    </h2>
                    <ul className="divide-y divide-(--border-subtle)">
                        {links.map(({ label: page, icon, url }) => (
                            <li key={url}>
                                <FrameLink
                                    href={url}
                                    className="flex min-h-13 items-center gap-3 px-4 py-2 text-base text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-gray-100 dark:active:bg-white/5"
                                >
                                    <PathIcon d={icon} className="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
                                    <span className="min-w-0 flex-1">{page}</span>
                                    <ChevronRight className="-me-1 size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                                </FrameLink>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
