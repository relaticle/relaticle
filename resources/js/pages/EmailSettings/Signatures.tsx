import { usePage } from '@inertiajs/react';
import { ButtonLink } from '../../components/ButtonLink';
import { Nothing } from '../../components/emails/settings/Part';
import { Signatures as SignatureCards } from '../../components/emails/settings/Signatures';
import type { SignaturesPage } from '../../components/emails/settings/types';
import { Questions } from '../../components/Questions';
import { Section } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { useStrings } from '../../lib/strings';

export default function Signatures() {
    const t = useStrings();
    const { accounts, signatures, mailboxes } = usePage<SignaturesPage>().props;
    const create = t('signature.actions.create');
    const canCreate = mailboxes.length > 0;

    return (
        <WorkspacePage title={t('signature.title')} trail={accounts}>
            <SignatureCards signatures={signatures} mailbox={mailboxes} create={create} isLabelled>
                {(add, cards) => (
                    <>
                        {canCreate && <div className="flex justify-end">{add}</div>}
                        <Section isRoomy heading={t('signature.heading')}>
                            {signatures.length > 0 ? (
                                cards
                            ) : canCreate ? (
                                <p className="text-sm text-muted-foreground">{t('signature.empty', { action: create })}</p>
                            ) : (
                                // A signature belongs to a mailbox, so that comes first.
                                <Nothing heading={t('not_connected.heading')} text={t('not_connected.description')}>
                                    <ButtonLink variant="outline" href={accounts.url} className="max-sm:h-11">
                                        {accounts.label}
                                    </ButtonLink>
                                </Nothing>
                            )}
                        </Section>
                    </>
                )}
            </SignatureCards>
            <Questions />
        </WorkspacePage>
    );
}
