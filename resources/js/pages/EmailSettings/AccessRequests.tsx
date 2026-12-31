import { ArrowLeft } from 'lucide-react';
import { RequestList } from '../../components/emails/requests/RequestList';
import { useAccessRequests } from '../../components/emails/requests/useAccessRequests';
import { Questions } from '../../components/Questions';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { useStrings } from '../../lib/strings';

export default function AccessRequests() {
    const t = useStrings();
    const requests = useAccessRequests();
    const { accounts, allSentUrl } = requests.page;

    return (
        <WorkspacePage title={t('requests.navigation_label')} trail={accounts}>
            {allSentUrl && (
                <a href={allSentUrl} className="touch-target relative -mb-2 inline-flex items-center gap-1.5 self-start rounded-md text-sm font-medium text-primary-600 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11 dark:text-primary-400">
                    <ArrowLeft className="size-4" />
                    {t('requests.actions.all_sent')}
                </a>
            )}
            <RequestList requests={requests} />
            <Questions />
        </WorkspacePage>
    );
}
