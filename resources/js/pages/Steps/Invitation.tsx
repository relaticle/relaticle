import { Head, usePage } from '@inertiajs/react';
import { ArchiveX, CircleUser, Clock } from 'lucide-react';
import type { Home } from '../../components/auth/StepCard';
import { ButtonLink } from '../../components/ButtonLink';
import { InvitationDetails } from '../../components/InvitationDetails';
import { Logo } from '../../components/standalone/Logo';
import { PostForm } from '../../components/standalone/PostForm';
import { WideButton, wideLook } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';

const ICONS = { 'wrong-account': CircleUser, expired: Clock, deleting: ArchiveX };

type Card = { heading: string; text: string; accept: string; leave?: string };

type Props = { action: string | null; app: string } & (
    | { state: 'ready'; card: Card & { image: string | null; email: string; members: string; role: string | null } }
    | { state: keyof typeof ICONS; card: Card }
);

// Where the link of an invitation mail leads. Opening it joins nothing.
export default function Invitation({ action, app, ...opened }: Props) {
    const { home } = usePage<{ home: Home }>().props;
    const { isLeaving, leave } = useLeaving();
    const { heading, text, accept, leave: later } = opened.card;
    const Icon = opened.state === 'ready' ? null : ICONS[opened.state];

    return (
        <>
            <Head title={heading} />
            <header className="flex justify-center px-6 pt-10">
                <a href={home.url} aria-label={home.name} className="flex max-sm:min-h-11 max-sm:items-center">
                    <Logo className="h-10 text-black dark:text-white" />
                </a>
            </header>
            <main className="flex flex-1 items-center justify-center p-4 max-sm:items-start max-sm:pt-8 sm:p-6">
                <div className="w-full max-w-md rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
                    <div className="flex flex-col items-center gap-4 px-6 pt-8 pb-6 text-center">
                        {Icon && (
                            <span className="flex size-14 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                <Icon className="size-7" />
                            </span>
                        )}
                        {opened.state === 'ready' && opened.card.image && <img src={opened.card.image} alt="" className="size-14 rounded-xl ring-1 ring-gray-200 dark:ring-gray-700" />}
                        <div className="space-y-1.5">
                            <h1 className="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{heading}</h1>
                            <p className="text-sm wrap-break-word text-gray-500 dark:text-gray-400">{text}</p>
                        </div>
                    </div>
                    {opened.state === 'ready' && <InvitationDetails email={opened.card.email} members={opened.card.members} role={opened.card.role} />}
                    <div className="border-t border-gray-200 p-6 text-center dark:border-gray-800">
                        {action ? (
                            <PostForm url={action} onSubmit={leave}>
                                <WideButton type="submit" busy={isLeaving}>
                                    {accept}
                                </WideButton>
                            </PostForm>
                        ) : (
                            <ButtonLink href={app} className={wideLook}>
                                {accept}
                            </ButtonLink>
                        )}
                        {later && (
                            <a href={app} className="touch-target relative mt-3 inline-flex items-center text-sm font-medium text-gray-700 hover:underline max-sm:mt-1 max-sm:-mb-2.5 max-sm:min-h-11 dark:text-gray-200">
                                {later}
                            </a>
                        )}
                    </div>
                </div>
            </main>
        </>
    );
}
