import { router, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { useId, useState } from 'react';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { TextField } from '../../components/Dialog';
import { Questions } from '../../components/Questions';
import { LogoField } from '../../components/settings/LogoField';
import { Section, SectionButton, SectionForm } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { ask } from '../../lib/ask';
import { keepWorkspace } from '../../lib/deletion';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { send } from '../../lib/send';
import { useStrings } from '../../lib/strings';
import { fieldErrors, tellProblem } from '../../lib/toast';

type Props = {
    workspace: { name: string; slug: string; prefix: string; image: string; logo: string | null };
    canEdit: boolean;
    logoRules: { types: string[]; kilobytes: number };
    webSearch: { isOn: boolean; isOpen: boolean } | null;
    deletion: { scheduled: string | null; notice: string; question: string } | null;
    leaveText: string | null;
};

export default function General() {
    const t = useStrings();
    const { webSearch, deletion, leaveText } = usePage<Props>().props;

    return (
        <WorkspacePage title={t('title')}>
            <Name />
            <Logo />
            {webSearch && <Assistant {...webSearch} />}
            {deletion && <Deletion {...deletion} />}
            {leaveText !== null && <Leave text={leaveText} />}
            <Questions />
        </WorkspacePage>
    );
}

function Name() {
    const t = useStrings();
    const { url } = useFrame();
    const { workspace, canEdit } = usePage<Props>().props;
    const [name, setName] = useState(workspace.name);
    const [slug, setSlug] = useState(workspace.slug);
    const [isOwnSlug, setIsOwnSlug] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    // The address goes with the name until somebody writes one.
    const followsName = !isOwnSlug && name !== workspace.name;

    const showSlug = async () => {
        if (!isOwnSlug) {
            setSlug(followsName ? await slugOf(url, name).catch(() => slug) : workspace.slug);
        }
    };

    const save = async () => {
        setIsBusy(true);
        setErrors({});

        try {
            await send('put', `${url}/workspace`, { name, slug: followsName ? null : slug }, 'updateWorkspaceName');
        } catch (failure) {
            setErrors(fieldErrors(failure, ['name', 'slug']));
        }

        setIsBusy(false);
    };

    const fields = (
        <>
            <TextField label={t('form.workspace_name.label')} value={name} error={errors.name} autoComplete="off" required={canEdit} disabled={!canEdit} onChange={setName} onBlur={() => void showSlug()} />
            <TextField
                label={t('form.workspace_slug.label')}
                prefix={workspace.prefix}
                value={slug}
                hint={canEdit ? t('form.workspace_slug.helper_text') : undefined}
                error={errors.slug}
                autoComplete="off"
                required={canEdit}
                disabled={!canEdit}
                onChange={(typed) => {
                    setSlug(typed);
                    setIsOwnSlug(true);
                }}
            />
        </>
    );

    return (
        <Section isAside heading={t('sections.update_workspace_name.title')} description={t(`sections.update_workspace_name.${canEdit ? 'description' : 'read_only'}`)}>
            {canEdit ? (
                <SectionForm isAside submit={t('actions.save')} isBusy={isBusy} onSubmit={() => void save()}>
                    {fields}
                </SectionForm>
            ) : (
                <div className="flex flex-col gap-6">{fields}</div>
            )}
        </Section>
    );
}

const slugOf = async (url: string, name: string) => (await request<{ slug: string }>(`${url}/workspace/slug?${new URLSearchParams({ name })}`)).slug;

function Logo() {
    const t = useStrings();
    const { url } = useFrame();
    const { workspace, canEdit, logoRules } = usePage<Props>().props;
    const [logo, setLogo] = useState<File | null>();
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const save = async () => {
        setIsBusy(true);

        try {
            // PHP reads files only from a POST.
            await send('post', `${url}/workspace/logo`, { _method: 'put', ...(logo !== undefined && { logo }) });
            setLogo(undefined);
            setError(undefined);
        } catch (failure) {
            setError(fieldErrors(failure, ['logo']).logo);
        }

        setIsBusy(false);
    };

    return (
        <Section isAside heading={t('sections.update_workspace_logo.title')} description={t(`sections.update_workspace_logo.${canEdit ? 'description' : 'read_only'}`)}>
            {canEdit ? (
                <SectionForm isAside submit={t('actions.save')} isBusy={isBusy} onSubmit={() => void save()}>
                    <LogoField
                        label={t('form.workspace_logo.label')}
                        saved={workspace.logo}
                        logo={logo}
                        rules={logoRules}
                        error={error}
                        onPick={(picked) => {
                            setLogo(picked);
                            setError(undefined);
                        }}
                    />
                </SectionForm>
            ) : (
                <img src={workspace.image} alt={t('form.workspace_logo.label')} className="size-16 rounded-xl object-cover" />
            )}
        </Section>
    );
}

function Assistant({ isOn, isOpen }: { isOn: boolean; isOpen: boolean }) {
    const t = useStrings();
    const id = useId();
    const { url } = useFrame();
    const [isChecked, setIsChecked] = useState(isOn);
    const [isBusy, setIsBusy] = useState(false);

    const save = async () => {
        setIsBusy(true);
        await send('put', `${url}/workspace/assistant`, { web_search: isChecked }).catch(tellProblem);
        setIsBusy(false);
    };

    return (
        <Section isAside heading={t('sections.assistant.title')} description={t('sections.assistant.description')}>
            <SectionForm isAside submit={t('actions.save')} isBusy={isBusy || !isOpen} onSubmit={() => void save()}>
                <Field data-disabled={!isOpen || undefined}>
                    <div className="flex items-center gap-3 max-sm:min-h-11">
                        <Switch id={id} aria-describedby={`${id}-hint`} checked={isChecked} disabled={!isOpen} onCheckedChange={setIsChecked} />
                        <FieldLabel htmlFor={id}>{t('form.web_search.label')}</FieldLabel>
                    </div>
                    <FieldDescription id={`${id}-hint`}>{t('form.web_search.hint')}</FieldDescription>
                </Field>
            </SectionForm>
        </Section>
    );
}

function Deletion({ scheduled, notice, question }: NonNullable<Props['deletion']>) {
    const t = useStrings();
    // The banner over the page can keep the workspace too.
    const { url, deletion } = useFrame();

    const schedule = () => ask({ title: t('sections.delete_workspace.title'), body: question, submit: t('actions.delete_workspace'), tone: 'danger', run: () => send('post', `${url}/deletion`) });
    const keep = () => ask({ title: t('modals.cancel_deletion.heading'), body: t('modals.cancel_deletion.notice'), submit: t('ui.confirm'), run: () => keepWorkspace(url, () => router.replaceProp('frame.deletion', null)) });

    return (
        <Section isAside heading={t('sections.delete_workspace.title')} description={t('sections.delete_workspace.description')}>
            <div className="flex flex-col gap-6">
                <p className="text-sm/5">{deletion && scheduled ? scheduled : notice}</p>
                {deletion ? (
                    <SectionButton isSmall variant="outline" onClick={keep}>
                        {t('actions.cancel_deletion')}
                    </SectionButton>
                ) : (
                    <SectionButton isDanger isSmall onClick={schedule}>
                        {t('actions.delete_workspace')}
                    </SectionButton>
                )}
            </div>
        </Section>
    );
}

function Leave({ text }: { text: string }) {
    const t = useStrings();
    const { url } = useFrame();

    const leave = () => ask({ title: t('actions.leave_this_workspace'), body: text, submit: t('ui.confirm'), tone: 'danger', run: () => send('delete', `${url}/workspace/membership`) });

    return (
        <Section isAside heading={t('sections.leave_workspace.title')} description={t('sections.leave_workspace.description')}>
            <SectionButton isDanger isSmall onClick={leave}>
                <LogOut />
                {t('actions.leave_this_workspace')}
            </SectionButton>
        </Section>
    );
}
