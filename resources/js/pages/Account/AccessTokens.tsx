import { usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { PathIcon } from '../../components/PathIcon';
import { Questions } from '../../components/Questions';
import { ConnectedApps } from '../../components/settings/ConnectedApps';
import { CreateToken } from '../../components/settings/CreateToken';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { TokenTable } from '../../components/settings/TokenTable';
import { useStrings } from '../../lib/strings';

type NextLink = { icon: string; title: string; text: string; url: string };

export default function AccessTokensPage() {
    const t = useStrings();

    return (
        <AccountPage title={t('title')}>
            <CreateToken />
            <TokenTable />
            <ConnectedApps />
            <NextLinks />
            <Questions />
        </AccountPage>
    );
}

AccessTokensPage.layout = accountLayout;

function NextLinks() {
    const t = useStrings();
    const { links } = usePage<{ links: NextLink[] }>().props;

    return (
        <section aria-labelledby="next-links" className="flex flex-col gap-3 sm:mt-2">
            <h2 id="next-links" className="text-sm font-medium text-gray-950 dark:text-white">
                {t('integrations.heading')}
            </h2>
            <ul className="divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-200 dark:divide-white/10 dark:border-white/10">
                {links.map(({ icon, title, text, url }) => (
                    <li key={url}>
                        <a
                            href={url}
                            target="_blank"
                            rel="noreferrer"
                            className="group flex items-center gap-4 bg-white px-4 py-3 transition outline-none hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset dark:bg-white/5 dark:hover:bg-white/10"
                        >
                            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-gray-100 text-gray-500 transition group-hover:text-primary-600 dark:bg-white/10 dark:text-gray-400 dark:group-hover:text-primary-400">
                                <PathIcon d={icon} className="size-5" />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block text-sm font-medium text-gray-950 dark:text-white">{title}</span>
                                <span className="block text-xs text-gray-500 dark:text-gray-400">{text}</span>
                            </span>
                            <ArrowRight className="size-4 shrink-0 text-gray-400 transition group-hover:text-primary-600 dark:text-gray-500 dark:group-hover:text-primary-400" />
                        </a>
                    </li>
                ))}
            </ul>
        </section>
    );
}
