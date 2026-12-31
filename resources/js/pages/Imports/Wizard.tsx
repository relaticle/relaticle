import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Dialog } from '../../components/Dialog';
import { MappingStep } from '../../components/import/MappingStep';
import { PreviewStep } from '../../components/import/PreviewStep';
import { ReviewStep } from '../../components/import/ReviewStep';
import { Steps } from '../../components/import/Steps';
import type { Step, WizardPage } from '../../components/import/types';
import { UploadStep } from '../../components/import/UploadStep';
import { BackLink, TopbarSlot } from '../../components/PageHeading';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';

export default function Wizard() {
    const t = useStrings();
    const page = usePage<WizardPage>().props;
    const { records, step, importId, mapping, review, reviewChoices, preview } = page;
    const url = `${useFrame().url}/imports/${importId}`;
    const [isStartingOver, setIsStartingOver] = useState(false);
    const [isBusy, setIsBusy] = useState(false);

    const startOver = () =>
        router.delete(url, {
            onStart: () => setIsBusy(true),
            onFinish: () => {
                setIsBusy(false);
                setIsStartingOver(false);
            },
        });

    const go = (to: Step) => {
        if (to === 'upload') {
            setIsStartingOver(true);
        } else {
            router.put(`${url}/step`, { step: to === 'review' ? 'reviewing' : 'mapping' }, { onError: () => void tellFailure() });
        }
    };

    return (
        <div className="flex flex-col px-4 pt-6 pb-8 sm:pb-16 md:h-full md:px-6 lg:px-8">
            <Head title={page.title} />
            <TopbarSlot>
                <BackLink href={records.url} icon={records.icon}>
                    {records.label}
                </BackLink>
                <h1 className="min-w-0 truncate">{t('heading')}</h1>
            </TopbarSlot>
            <p className="mb-6 text-lg text-gray-600 dark:text-gray-400">{page.subtitle}</p>
            <Steps current={step} canGoBack={!preview?.run} onGo={go} />
            <div key={`${importId}-${step}`} data-slot="import-step" data-step={step} className="flex min-h-0 flex-1 flex-col">
                {step === 'upload' && <UploadStep page={page} />}
                {step === 'mapping' && mapping && <MappingStep url={url} mapping={mapping} onStartOver={() => setIsStartingOver(true)} />}
                {step === 'review' && review && reviewChoices && <ReviewStep url={url} review={review} choices={reviewChoices} onGo={go} />}
                {step === 'preview' && preview && <PreviewStep url={url} preview={preview} onGo={go} />}
            </div>
            {isStartingOver && (
                <Dialog
                    heading={t('actions.start_over.heading')}
                    description={t('actions.start_over.description')}
                    submit={t('actions.start_over.label')}
                    cancel={t('actions.cancel')}
                    busy={isBusy}
                    onSubmit={startOver}
                    onClose={() => setIsStartingOver(false)}
                />
            )}
        </div>
    );
}
