import { Head, usePage } from '@inertiajs/react';
import { CircleCheck, Mail } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { ConnectButtons, type MailProvider } from '../../components/emails/ConnectButtons';
import { DraftList } from '../../components/emails/lists/DraftList';
import { EmailTabs } from '../../components/emails/lists/EmailTabs';
import { OutboxList } from '../../components/emails/lists/OutboxList';
import { TemplateList } from '../../components/emails/lists/TemplateList';
import type { ConnectPage, ListsPage } from '../../components/emails/lists/types';
import { useEmailLists } from '../../components/emails/lists/useEmailLists';
import { barButton, PageHeading } from '../../components/PageHeading';
import { Questions } from '../../components/Questions';
import { SelectingBar } from '../../components/table/SelectingBar';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export default function Index() {
    const { connect } = usePage<ConnectPage | ListsPage>().props;

    return connect ? <Connect providers={connect} /> : <Lists />;
}

const LISTS = { drafts: DraftList, outbox: OutboxList, templates: TemplateList };

function Lists() {
    const lists = useEmailLists();
    const isPhone = useIsPhone();
    const { page, shown, selection, canSelect } = lists;
    const List = LISTS[shown.tab];
    const title = page.tabs.find(({ name }) => name === shown.tab)?.select ?? '';

    return (
        <div data-slot="email-lists">
            {isPhone && selection.isSelecting ? (
                <SelectingBar selection={selection} title={title} />
            ) : (
                <Heading
                    end={
                        canSelect && (
                            <Button variant="ghost" aria-label={title} className={barButton} onClick={selection.startOnPhone}>
                                <CircleCheck />
                            </Button>
                        )
                    }
                />
            )}
            <EmailTabs lists={lists} />
            <List lists={lists} />
            <Questions />
        </div>
    );
}

function Connect({ providers }: { providers: MailProvider[] }) {
    const t = useStrings();

    return (
        <div data-slot="email-connect" className="flex flex-col items-center gap-3 px-8 py-16 text-center">
            <Heading />
            <span className="flex size-16 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-gray-800 dark:text-gray-500">
                <Mail className="size-8" />
            </span>
            <h2 className="text-base font-semibold">{t('mailbox.heading')}</h2>
            <p className="max-w-sm text-sm text-muted-foreground">{t('mailbox.description')}</p>
            <div className="mt-2">
                <ConnectButtons providers={providers} className="max-sm:text-sm max-lg:pointer-coarse:h-11" />
            </div>
        </div>
    );
}

function Heading({ end }: { end?: ReactNode }) {
    const t = useStrings();
    const { icon, urls } = usePage<ConnectPage | ListsPage>().props;
    const title = t('emails.navigation_label');

    return (
        <>
            <Head title={title} />
            <PageHeading icon={icon} backUrl={urls.back} end={end}>
                {title}
            </PageHeading>
        </>
    );
}
