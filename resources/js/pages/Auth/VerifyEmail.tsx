import { Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AccountPage } from '../../components/auth/AccountPage';
import { IconDisc } from '../../components/auth/IconDisc';
import { UserMenu } from '../../components/frame/UserMenu';
import { PostButton } from '../../components/standalone/PostButton';
import { WideButton } from '../../components/standalone/WideButton';
import type { Frame } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';

type Props = { member: Pick<Frame, 'user' | 'userMenu'>; email: string; wait: number; urls: { send: string; signOut: string } };

// Counts by the clock, because a page in the background gets few ticks.
function useCountdown(from: number) {
    const [until, setUntil] = useState(() => Date.now() + from * 1000);
    const [seconds, setSeconds] = useState(from);

    useEffect(() => {
        const tick = () => setSeconds(Math.max(0, Math.ceil((until - Date.now()) / 1000)));
        const timer = window.setInterval(tick, 1000);

        tick();

        return () => window.clearInterval(timer);
    }, [until]);

    return [seconds, (next: number) => setUntil(Date.now() + next * 1000)] as const;
}

export default function VerifyEmail({ member, email, wait, urls }: Props) {
    const t = useStrings();
    const [seconds, countFrom] = useCountdown(wait);
    const [isBusy, setIsBusy] = useState(false);

    const resend = async () => {
        setIsBusy(true);

        try {
            const { notice, wait: next = 0, url } = await request<{ notice?: Toast; wait?: number; url?: string }>(urls.send, { method: 'POST' });

            if (url) {
                window.location.assign(url);

                return;
            }

            if (notice) {
                showToast(notice);
            }

            countFrom(next);
        } catch {
            tellFailure();
        }

        setIsBusy(false);
    };

    return (
        <AccountPage title={t('title')} corner={<UserMenu {...member} />}>
            <div className="flex flex-col items-center text-center">
                <IconDisc>
                    <Send />
                </IconDisc>
                <h1 className="mt-5 text-2xl font-bold tracking-tight text-gray-950 dark:text-white">{t('heading')}</h1>
                <p className="mt-3 text-sm text-gray-500 dark:text-gray-400">{t('description')}</p>
                <p className="mt-1 w-full text-sm font-medium wrap-break-word text-gray-950 dark:text-white">{email}</p>
                {seconds > 0 ? (
                    <WideButton variant="outline" disabled className="mt-8 tabular-nums">
                        {seconds === 1 ? t('resend_in_one') : t('resend_in', { seconds })}
                    </WideButton>
                ) : (
                    <WideButton variant="outline" busy={isBusy} className="mt-8" onClick={() => void resend()}>
                        {t('resend')}
                    </WideButton>
                )}
                <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">{t('spam_hint')}</p>
                <div className="mt-8 flex w-full flex-wrap items-center justify-center gap-x-1.5 border-t border-gray-200 pt-6 text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <span>{t('wrong_email')}</span>
                    <PostButton url={urls.signOut}>{t('sign_out')}</PostButton>
                </div>
            </div>
        </AccountPage>
    );
}
