import { useRef, useState, type FormEvent } from 'react';
import { LogoField, type LogoRules } from '../../components/form/LogoField';
import { ChoiceButtons, type Choice } from '../../components/onboarding/ChoiceButtons';
import { CrmPreview, type Pictures, type Region } from '../../components/onboarding/CrmPreview';
import { BackButton, CancelLink, OnboardingPage, StepActions, StepHeading } from '../../components/onboarding/OnboardingPage';
import { FormField } from '../../components/standalone/FormField';
import { WideButton } from '../../components/standalone/WideButton';
import { request } from '../../lib/http';
import { useObjectUrl } from '../../lib/object-url';
import { useRefusedField } from '../../lib/refused-field';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { useWorkspaceNames } from '../../lib/workspace-names';

type Props = {
    isFirstRun: boolean;
    userName: string | null;
    prefix: string;
    logoRules: LogoRules;
    sources: (Choice & { details: Choice[] })[];
    preview: Pictures & { icons: { name: string; path: string }[] };
    urls: { store: string; check: string; preview: string; cancel: string | null };
};

// The questions of the first step. The second one asks how they heard of us.
const FIRST_FIELDS = ['name', 'slug', 'user_name', 'logo'];
const SOURCE_FIELDS = ['onboarding_referral_source', 'onboarding_referral_detail', 'onboarding_referral_prompt'];

const BLUR_PAUSE = 80;

export default function NewWorkspace({ isFirstRun, userName: knownName, prefix, logoRules, sources, preview, urls }: Props) {
    const t = useStrings();
    const [name, setName] = useState('');
    const [userName, setUserName] = useState(knownName ?? '');
    const [logo, setLogo] = useState<File | null>(null);
    const [source, setSource] = useState<string | null>(null);
    const [detail, setDetail] = useState<string | null>(null);
    const [prompt, setPrompt] = useState('');
    const [step, setStep] = useState<'workspace' | 'source'>('workspace');
    const [hasMoved, setHasMoved] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const logoUrl = useObjectUrl(logo);
    const { pictures, handle, write, settle } = useWorkspaceNames(urls.preview, preview, name, userName);
    const { region, follow, hover } = useSpotlight();
    const form = useRefusedField(errors);
    const details = sources.find(({ value }) => value === source)?.details ?? [];

    const goTo = (next: typeof step) => {
        setHasMoved(true);
        setStep(next);
    };

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        if (isBusy) {
            return;
        }

        const hasMore = isFirstRun && step === 'workspace';

        setIsBusy(true);

        try {
            const { handle: slug, isDerived } = await settle();
            const body = new FormData();
            const fields = {
                name,
                slug,
                is_slug_derived: isDerived ? '1' : '0',
                is_first_run: isFirstRun ? '1' : '0',
                ...(knownName === null ? {} : { user_name: userName }),
                ...(source && !hasMore ? { onboarding_referral_source: source } : {}),
                ...(details.length > 0 && !hasMore ? { onboarding_referral_detail: detail ?? '', onboarding_referral_prompt: prompt } : {}),
                // It leaves once, with the whole form.
                ...(logo && !hasMore ? { logo } : {}),
            };

            Object.entries(fields).forEach(([field, value]) => body.append(field, value));

            const { url } = await request<{ url?: string }>(hasMore ? urls.check : urls.store, { method: 'POST', body });

            if (url) {
                // The button waits for the next page, so nobody makes two workspaces.
                window.location.assign(url);

                return;
            }

            setErrors({});
            goTo('source');
        } catch (failure) {
            const refused = fieldErrors(failure, [...FIRST_FIELDS, ...SOURCE_FIELDS]);

            setErrors(refused);

            if (step === 'source' && FIRST_FIELDS.some((field) => refused[field])) {
                goTo('workspace');
            }
        }

        setIsBusy(false);
    };

    return (
        <OnboardingPage
            title={t('label')}
            preview={<CrmPreview pictures={{ ...pictures, workspaceAvatarUrl: logoUrl ?? pictures.workspaceAvatarUrl }} icons={preview.icons} workspaceName={name.trim() || t('preview.company_placeholder')} spotlight={step === 'workspace' ? region : null} />}
        >
            {step === 'source' && <BackButton onClick={() => goTo('workspace')}>{t('actions.back')}</BackButton>}
            <form ref={form} noValidate className="flex flex-1 flex-col" onSubmit={(event) => void submit(event)}>
                {step === 'workspace' ? (
                    <div className="flex flex-col gap-6">
                        <StepHeading title={t('headings.workspace')} isAnnounced={hasMoved} />
                        <div {...follow('workspace')} {...hover('workspace')}>
                            <LogoField label={t('form.company_logo.label')} logo={logo} rules={logoRules} error={errors.logo} onPick={setLogo} />
                        </div>
                        {knownName !== null && (
                            <div {...follow('user')}>
                                <FormField
                                    name="user_name"
                                    label={t('form.your_name.label')}
                                    placeholder={t('form.your_name.placeholder')}
                                    isMarked
                                    required
                                    maxLength={255}
                                    autoComplete="name"
                                    value={userName}
                                    error={errors.user_name}
                                    onChange={(event) => setUserName(event.target.value)}
                                />
                            </div>
                        )}
                        <div className="flex flex-col gap-6" {...follow('workspace')}>
                            <FormField
                                name="name"
                                label={t('form.workspace_name.label')}
                                placeholder={t('form.workspace_name.placeholder')}
                                isMarked
                                required
                                maxLength={255}
                                autoFocus={!hasMoved}
                                value={name}
                                error={errors.name}
                                onChange={(event) => setName(event.target.value)}
                            />
                            <FormField
                                name="slug"
                                label={t('form.workspace_handle.label')}
                                placeholder={t('form.workspace_handle.placeholder')}
                                before={prefix}
                                below={t('form.workspace_handle.helper_text')}
                                isMarked
                                required
                                maxLength={255}
                                autoCapitalize="none"
                                spellCheck={false}
                                value={handle}
                                error={errors.slug}
                                onChange={(event) => write(event.target.value)}
                            />
                        </div>
                    </div>
                ) : (
                    <div className="flex flex-col gap-6">
                        <StepHeading title={t('headings.attribution')} description={t('headings.attribution_description')} />
                        <ChoiceButtons
                            name="source"
                            label={t('headings.attribution')}
                            isLabelHidden
                            choices={sources}
                            chosen={source ? [source] : []}
                            error={errors.onboarding_referral_source}
                            onChange={([next]) => {
                                setSource(next ?? null);
                                setDetail(null);
                            }}
                        />
                        {details.length > 0 && (
                            <>
                                <ChoiceButtons name="detail" label={t('form.referral_detail_label')} choices={details} chosen={detail ? [detail] : []} error={errors.onboarding_referral_detail} onChange={([next]) => setDetail(next ?? null)} />
                                <FormField
                                    name="prompt"
                                    label={t('form.referral_prompt_label')}
                                    placeholder={t('form.referral_prompt_placeholder')}
                                    maxLength={200}
                                    value={prompt}
                                    error={errors.onboarding_referral_prompt}
                                    onChange={(event) => setPrompt(event.target.value)}
                                />
                            </>
                        )}
                    </div>
                )}
                <StepActions>
                    <WideButton type="submit" busy={isBusy} className="h-10">
                        {t('actions.continue')}
                    </WideButton>
                </StepActions>
            </form>
            {step === 'workspace' && urls.cancel && <CancelLink href={urls.cancel}>{t('actions.cancel')}</CancelLink>}
        </OnboardingPage>
    );
}

// Which part of the drawing the reader is changing. Going from one field to the next never lets it blink.
function useSpotlight() {
    const [focused, setFocused] = useState<Region | null>(null);
    const [hovered, setHovered] = useState<Region | null>(null);
    const timer = useRef(0);

    const follow = (region: Region) => ({
        onFocus: () => {
            window.clearTimeout(timer.current);
            setFocused(region);
        },
        onBlur: () => {
            timer.current = window.setTimeout(() => setFocused(null), BLUR_PAUSE);
        },
    });

    const hover = (region: Region) => ({ onMouseEnter: () => setHovered(region), onMouseLeave: () => setHovered(null) });

    return { region: focused ?? hovered, follow, hover };
}
