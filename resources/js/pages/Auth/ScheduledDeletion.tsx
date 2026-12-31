import { Head } from '@inertiajs/react';
import { Trash } from 'lucide-react';
import { useState } from 'react';
import { IconDisc } from '../../components/auth/IconDisc';
import { KeepAccount } from '../../components/auth/KeepAccount';
import { LegalLinks } from '../../components/standalone/LegalLinks';
import { Logo } from '../../components/standalone/Logo';
import { PostButton } from '../../components/standalone/PostButton';
import { WideButton } from '../../components/standalone/WideButton';
import { useStrings } from '../../lib/strings';

type Props = {
    countdown: { days: number | null; text: string };
    date: string;
    workspaces: string;
    legal: { label: string; url: string }[];
    copyright: string;
    urls: { cancel: string; signOut: string };
};

export default function ScheduledDeletion({ countdown: { days, text }, date, workspaces, legal, copyright, urls }: Props) {
    const t = useStrings();
    const [isAsking, setIsAsking] = useState(false);

    return (
        <>
            <Head title={t('heading')} />
            <main className="flex flex-1 items-center justify-center px-4 py-12">
                <div className="w-full max-w-md">
                    <div className="mb-8 flex justify-center">
                        <Logo className="h-8 text-gray-900 dark:text-white" />
                    </div>
                    <div className="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <div className="flex flex-col items-center gap-4 px-8 pt-8 text-center">
                            <IconDisc tone="danger">
                                <Trash />
                            </IconDisc>
                            <h1 className="text-lg font-semibold text-gray-950 dark:text-white">{t('heading')}</h1>
                        </div>
                        <div className="mx-8 mt-6 flex items-baseline justify-center gap-2 rounded-xl bg-danger-50 px-6 py-5 text-center text-sm text-danger-700 dark:bg-danger-500/10 dark:text-danger-300">
                            {days !== null && <span className="text-4xl leading-none font-bold text-danger-600 tabular-nums dark:text-danger-400">{days}</span>}
                            <span className={days === null ? 'font-semibold' : 'font-medium'}>{text}</span>
                        </div>
                        <div className="mt-5 space-y-2 px-8 text-center text-sm leading-relaxed text-gray-500 dark:text-gray-400">
                            <p>{t('details.account')}</p>
                            <p>
                                {t('details.deletion_date')} <strong className="text-gray-950 dark:text-white">{date}</strong>
                            </p>
                            <p>{workspaces}</p>
                            <p>{t('details.shared_records')}</p>
                        </div>
                        <div className="mt-7 flex flex-col gap-3 border-t border-gray-100 px-8 py-6 text-center text-sm dark:border-white/5">
                            <WideButton onClick={() => setIsAsking(true)}>{t('actions.cancel_deletion.label')}</WideButton>
                            <PostButton url={urls.signOut} className="no-underline hover:underline max-sm:my-0">
                                {t('actions.logout.label')}
                            </PostButton>
                        </div>
                    </div>
                    <p className="mt-5 text-center text-xs text-gray-500 dark:text-gray-400">{t('help')}</p>
                </div>
            </main>
            <footer className="py-6">
                <LegalLinks copyright={copyright} links={legal} />
            </footer>
            {isAsking && <KeepAccount url={urls.cancel} onClose={() => setIsAsking(false)} />}
        </>
    );
}
