import { useState, type FormEvent } from 'react';
import { useRefusedField } from '../../lib/refused-field';
import { useSetupAnswer } from '../../lib/setup-answer';
import { useStrings } from '../../lib/strings';
import { FormField } from '../standalone/FormField';
import { WideButton } from '../standalone/WideButton';
import { ChoiceButtons, type Choice } from './ChoiceButtons';
import type { Stage } from './CrmPreview';
import { BackButton, StepActions, StepHeading } from './OnboardingPage';

export type UseCaseQuestion = { canGoBack: boolean; choices: (Choice & { details: Choice[] })[]; stages: Record<string, Stage[]> };

type Props = { question: UseCaseQuestion; urls: { mailbox: string; useCase: string }; useCase: string | null; onChoose: (useCase: string) => void };

const OTHER = 'other';
const FIELDS = ['onboarding_use_case', 'onboarding_context', 'onboarding_other_use_case'];

export function UseCaseStep({ question: { canGoBack, choices }, urls, useCase, onChoose }: Props) {
    const t = useStrings();
    const { send, errors, setErrors, isBusy } = useSetupAnswer(FIELDS);
    const [context, setContext] = useState<string[]>([]);
    const [other, setOther] = useState('');
    const form = useRefusedField(errors);
    const details = choices.find(({ value }) => value === useCase)?.details ?? [];

    const save = (event: FormEvent) => {
        event.preventDefault();
        void send(urls.useCase, 'PUT', { onboarding_use_case: useCase, onboarding_context: context, onboarding_other_use_case: useCase === OTHER ? other : null });
    };

    return (
        <form ref={form} noValidate className="flex flex-1 flex-col" onSubmit={save}>
            {canGoBack && <BackButton onClick={() => void send(urls.mailbox, 'PUT')}>{t('create.actions.back')}</BackButton>}
            <StepHeading title={t('create.headings.use_case')} description={t('create.headings.use_case_description')} hint={t('create.headings.use_case_hint')} />
            <div className="mt-6 flex flex-col gap-6">
                <ChoiceButtons
                    name="use_case"
                    label={t('create.form.use_case_label')}
                    required
                    choices={choices}
                    chosen={useCase ? [useCase] : []}
                    error={errors.onboarding_use_case}
                    onChange={([next]) => {
                        // The details belong to the use case they were picked for.
                        setContext([]);
                        setErrors({});
                        onChoose(next ?? '');
                    }}
                />
                {details.length > 0 && (
                    <ChoiceButtons
                        name="context"
                        label={t('create.form.use_case_context_label')}
                        required
                        isMany
                        choices={details}
                        chosen={context}
                        error={errors.onboarding_context}
                        onChange={(next) => {
                            setContext(next);
                            setErrors({});
                        }}
                    />
                )}
                {useCase === OTHER && (
                    <FormField
                        name="other_use_case"
                        label={t('create.form.other_use_case_label')}
                        placeholder={t('create.form.other_use_case_placeholder')}
                        maxLength={120}
                        value={other}
                        error={errors.onboarding_other_use_case}
                        onChange={(event) => setOther(event.target.value)}
                    />
                )}
            </div>
            <StepActions>
                <WideButton type="submit" busy={isBusy} className="h-10">
                    {t('create.actions.continue')}
                </WideButton>
            </StepActions>
        </form>
    );
}
