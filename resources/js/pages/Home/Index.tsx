import { Head, usePage } from '@inertiajs/react';
import { MessageSquare } from 'lucide-react';
import { BillingNotice } from '../../components/frame/BillingNotice';
import { FrameLink } from '../../components/frame/FrameLink';
import { Guide } from '../../components/frame/Guide';
import { Meetings } from '../../components/home/Meetings';
import { MessageBox } from '../../components/home/MessageBox';
import { MyTasks } from '../../components/home/MyTasks';
import type { HomePage } from '../../components/home/types';
import { useFramePage } from '../../lib/frame';
import { useIsPhone } from '../../lib/screen';
import { OwnStrings, useStrings } from '../../lib/strings';

export default function Index() {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { greeting, chat, meetings, tasks, urls } = usePage<HomePage>().props;
    const [recentChat] = useFramePage().chats.items;

    // On a phone the message box moves up between the greeting and the recent chat.
    return (
        <div data-slot="home" className="mx-auto w-full max-w-200 px-4 py-22 max-sm:flex max-sm:flex-col max-sm:pt-7 max-sm:pb-4">
            <Head title={t('home.title')} />
            <div className="text-center max-sm:contents">
                <h1 className="font-display text-3xl font-semibold tracking-tight text-gray-950 max-sm:-order-2 max-sm:text-left max-sm:text-[1.625rem]/8 dark:text-white">{greeting}</h1>
                {recentChat && (
                    <FrameLink
                        href={recentChat.url}
                        className="touch-target relative mt-2 inline-flex max-w-full min-w-0 items-center gap-1.5 rounded-md text-sm text-gray-500 outline-none transition hover:text-gray-900 focus-visible:ring-2 focus-visible:ring-ring max-sm:mt-1 max-sm:min-h-11 max-sm:self-start dark:text-gray-400 dark:hover:text-white"
                    >
                        <MessageSquare className="size-3.5 shrink-0" />
                        <span title={recentChat.title} className="truncate">
                            {t('home.recent_chat')} &middot; {recentChat.title}
                        </span>
                    </FrameLink>
                )}
            </div>
            <div className="mt-10 max-sm:-order-1 max-sm:mt-4">
                <MessageBox client={chat} chatUrl={urls.chat} />
            </div>
            {isPhone && <Setup />}
            {meetings && <Meetings today={meetings} urls={urls} />}
            <MyTasks tasks={tasks} urls={urls} />
        </div>
    );
}

// A phone has no sidebar, so its first steps and the notice about the plan stand on Home.
function Setup() {
    const { frame, guide } = useFramePage();
    const { billing, strings } = frame;

    return (
        (guide || billing) && (
            <OwnStrings value={strings}>
                <div className="mt-2 flex flex-col gap-2">
                    {guide && <Guide guide={guide} isInPage />}
                    {billing && <BillingNotice {...billing} />}
                </div>
            </OwnStrings>
        )
    );
}
