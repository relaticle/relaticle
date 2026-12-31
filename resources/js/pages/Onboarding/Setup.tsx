import { useState } from 'react';
import { CrmPreview, type Pictures } from '../../components/onboarding/CrmPreview';
import { InviteStep, type InviteQuestion } from '../../components/onboarding/InviteStep';
import { MailboxStep, type MailboxQuestion } from '../../components/onboarding/MailboxStep';
import { OnboardingPage } from '../../components/onboarding/OnboardingPage';
import { SharingStep, type SharingQuestion } from '../../components/onboarding/SharingStep';
import { UseCaseStep, type UseCaseQuestion } from '../../components/onboarding/UseCaseStep';
import { useStrings } from '../../lib/strings';

// The step the workspace is on, with what that step asks.
type Step = { step: 'email'; question: MailboxQuestion } | { step: 'sharing'; question: SharingQuestion } | { step: 'use-case'; question: UseCaseQuestion } | { step: 'invite'; question: InviteQuestion };

type Props = Step & {
    preview: Pictures & { workspaceName: string; icons: { name: string; path: string }[] };
    urls: { mailbox: string; sharing: string; useCase: string; invitations: string };
};

export default function Setup({ preview: { workspaceName, icons, ...pictures }, urls, ...asked }: Props) {
    const t = useStrings();
    const [useCase, setUseCase] = useState<string | null>(null);
    const drawing = { pictures, icons, workspaceName };

    switch (asked.step) {
        case 'email':
            return (
                <OnboardingPage title={t('title')} preview={<CrmPreview {...drawing} panel="people" />}>
                    <MailboxStep question={asked.question} url={urls.mailbox} />
                </OnboardingPage>
            );
        case 'sharing':
            return (
                <OnboardingPage title={t('title')} preview={<CrmPreview {...drawing} panel="people" progress={asked.question.found} />}>
                    <SharingStep question={asked.question} url={urls.sharing} />
                </OnboardingPage>
            );
        case 'use-case': {
            const stages = asked.question.stages[useCase ?? ''] ?? [];

            return (
                <OnboardingPage title={t('title')} preview={<CrmPreview {...drawing} panel={stages.length > 0 ? 'board' : 'home'} stages={stages} />}>
                    <UseCaseStep question={asked.question} urls={urls} useCase={useCase} onChoose={setUseCase} />
                </OnboardingPage>
            );
        }
        case 'invite':
            return (
                <OnboardingPage title={t('title')} preview={<CrmPreview {...drawing} hasMembers />}>
                    <InviteStep question={asked.question} url={urls.invitations} />
                </OnboardingPage>
            );
    }
}
