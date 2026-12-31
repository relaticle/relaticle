import { MailPage } from '../../components/auth/MailPage';
import { PostForm } from '../../components/standalone/PostForm';
import { WideButton } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';
import { useStrings } from '../../lib/strings';

// The digest stays on until the person says so here.
export default function Unsubscribe({ action, settings }: { action: string | null; settings: string }) {
    const t = useStrings();
    const { isLeaving, leave } = useLeaving();

    return (
        <MailPage title={t('title')}>
            <div className="p-8 text-center">
                <h1 className="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{t('heading')}</h1>
                <p className="mt-3 text-sm wrap-break-word text-gray-600 dark:text-gray-400">{t('text')}</p>
                {action && (
                    <PostForm url={action} onSubmit={leave} className="mt-6">
                        <WideButton type="submit" busy={isLeaving}>
                            {t('confirm')}
                        </WideButton>
                    </PostForm>
                )}
                <a href={settings} className="touch-target relative mt-6 inline-block text-sm font-medium text-primary-700 underline dark:text-primary-300">
                    {t('settings')}
                </a>
            </div>
        </MailPage>
    );
}
