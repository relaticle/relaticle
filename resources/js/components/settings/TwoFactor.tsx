import { router } from '@inertiajs/react';
import { Shield, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { fieldErrors, showToast } from '../../lib/toast';
import { send } from '../../lib/send';
import { Dialog } from '../Dialog';
import { CodeField } from '../form/CodeField';
import { CopyButton } from './CopyButton';
import { IdentityDialog, useChange, useIdentity } from './IdentityDialog';
import { Section, SectionButton } from './Section';

type Enrollment = { qrCode: string; secret: string };
type Codes = { recoveryCodes: string[] };

const words = 'sections.mfa';

export function TwoFactor() {
    const t = useStrings();
    const { url } = useFrame();
    const { hasMfa } = useIdentity();
    const [change, setChange] = useChange('enable_mfa', 'disable_mfa', 'show_recovery_codes', 'regenerate_recovery_codes');
    const [enrollment, setEnrollment] = useState<Enrollment | null>(null);
    const [first, setFirst] = useState<string[] | null>(null);
    const [codes, setCodes] = useState<string[] | null>(null);
    const Icon = hasMfa ? ShieldCheck : Shield;
    const ask = (name: string) => () => setChange({ change: name, target: null });
    const readAgain = () => router.reload({ only: ['identity'] });

    const start = async () => {
        const answer = await request<{ enrollment: Enrollment | null }>(`${url}/account/two-factor`, { method: 'POST' });

        // Null when another tab was faster.
        setEnrollment(answer.enrollment);

        if (!answer.enrollment) {
            readAgain();
        }
    };

    const readCodes = async (method: 'GET' | 'POST') => {
        setCodes((await request<Codes>(`${url}/account/recovery-codes`, { method })).recoveryCodes);

        if (method === 'POST') {
            showToast({ status: 'success', title: t(`${words}.recovery_regenerated`) });
        }
    };

    const dialogs: Record<string, { heading: string; description: string; submit: string; tone?: 'danger'; run: () => Promise<unknown> }> = {
        enable_mfa: { heading: 'enable_heading', description: 'identity_description', submit: 'continue', run: start },
        disable_mfa: { heading: 'disable_heading', description: 'disable_description', submit: 'disable', tone: 'danger', run: () => send('delete', `${url}/account/two-factor`).then(() => setCodes(null)) },
        show_recovery_codes: { heading: 'recovery_heading', description: 'recovery_description', submit: 'confirm', run: () => readCodes('GET') },
        regenerate_recovery_codes: { heading: 'recovery_regenerate', description: 'recovery_description', submit: 'confirm', run: () => readCodes('POST') },
    };
    const dialog = change && dialogs[change.change];

    return (
        <Section heading={t(`${words}.title`)} description={t(`${words}.description`)}>
            <div className="flex flex-col gap-4">
                <div className="flex items-start justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <p className="flex items-center gap-2 text-sm/5 font-medium text-gray-900 dark:text-white">
                            <Icon className={`size-5 shrink-0 ${hasMfa ? 'text-success-600 dark:text-success-400' : 'text-gray-400 dark:text-gray-500'}`} />
                            {t(hasMfa ? `${words}.status_enabled` : `${words}.title`)}
                        </p>
                        {!hasMfa && <p className="text-sm text-gray-500 dark:text-gray-400">{t(`${words}.status_disabled`)}</p>}
                    </div>
                    <SectionButton isSmall isDanger={hasMfa} onClick={ask(hasMfa ? 'disable_mfa' : 'enable_mfa')}>
                        {t(hasMfa ? `${words}.disable` : `${words}.enable`)}
                    </SectionButton>
                </div>
                {hasMfa && (
                    <div className="flex flex-col gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <h3 className="text-sm/6 font-medium text-gray-900 dark:text-white">{t(`${words}.recovery_title`)}</h3>
                        <p className="text-sm text-gray-500 dark:text-gray-400">{t(`${words}.recovery_description`)}</p>
                        {codes && <RecoveryCodes codes={codes} />}
                        <div className="flex flex-wrap items-center gap-3">
                            <SectionButton isSmall onClick={ask('show_recovery_codes')}>
                                {t(`${words}.recovery_show`)}
                            </SectionButton>
                            <SectionButton isSmall onClick={ask('regenerate_recovery_codes')}>
                                {t(`${words}.recovery_regenerate`)}
                            </SectionButton>
                        </div>
                    </div>
                )}
            </div>
            {change && dialog && (
                <IdentityDialog
                    key={change.change}
                    {...change}
                    heading={t(`${words}.${dialog.heading}`)}
                    description={t(`${words}.${dialog.description}`)}
                    submit={t(`${words}.${dialog.submit}`)}
                    tone={dialog.tone}
                    run={dialog.run}
                    onClose={() => setChange(null)}
                />
            )}
            {enrollment && (
                <Setup
                    enrollment={enrollment}
                    onDone={(recoveryCodes) => {
                        setEnrollment(null);
                        setFirst(recoveryCodes);
                        showToast({ status: 'success', title: t(`${words}.enabled_notification`) });
                        readAgain();
                    }}
                    onClose={() => setEnrollment(null)}
                />
            )}
            {first && (
                <Dialog heading={t(`${words}.recovery_save_heading`)} description={t(`${words}.recovery_description`)} submit={t(`${words}.recovery_saved`)} cancel={null} isPinned onSubmit={() => setFirst(null)} onClose={() => setFirst(null)}>
                    <RecoveryCodes codes={first} />
                </Dialog>
            )}
        </Section>
    );
}

function Setup({ enrollment: { qrCode, secret }, onDone, onClose }: { enrollment: Enrollment; onDone: (codes: string[]) => void; onClose: () => void }) {
    const t = useStrings();
    const { url } = useFrame();
    const [code, setCode] = useState('');
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const verify = async () => {
        setIsBusy(true);

        try {
            onDone((await request<Codes>(`${url}/account/two-factor`, { method: 'PUT', body: { secret, code } })).recoveryCodes);
        } catch (failure) {
            setError(fieldErrors(failure, ['code']).code);
            setIsBusy(false);
        }
    };

    return (
        <Dialog heading={t(`${words}.setup_heading`)} description={t(`${words}.enable_description`)} submit={t(`${words}.verify`)} isPinned busy={isBusy} onSubmit={() => void verify()} onClose={onClose}>
            <div role="img" aria-label={t(`${words}.scan_hint`)} className="mx-auto w-fit rounded-xl bg-white p-3 ring-1 ring-gray-950/10 [&>svg]:size-40" dangerouslySetInnerHTML={{ __html: qrCode }} />
            <div className="flex flex-col gap-2">
                <p className="text-muted-foreground">{t(`${words}.manual_hint`)}</p>
                <div className="flex items-center gap-3 rounded-lg bg-muted px-3 py-2">
                    <code className="min-w-0 grow font-mono text-xs break-all">{secret}</code>
                    <CopyButton value={secret} label={t(`${words}.copy_key`)} text={t(`${words}.copy`)} copied={t(`${words}.copied`)} />
                </div>
            </div>
            <div data-starts-here="">
                <CodeField label={t(`${words}.code_label`)} value={code} error={error} onChange={setCode} />
            </div>
        </Dialog>
    );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
    const t = useStrings();

    return (
        <div className="flex flex-col gap-2 rounded-lg bg-gray-50 p-4 dark:bg-gray-800">
            <ul className="grid gap-2 font-mono text-sm text-gray-900 sm:grid-cols-2 dark:text-gray-100">
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <div className="flex justify-end border-t border-gray-200 pt-2 dark:border-gray-700">
                <CopyButton value={codes.join('\n')} label={t(`${words}.copy_codes`)} text={t(`${words}.copy`)} copied={t(`${words}.copied`)} />
            </div>
        </div>
    );
}
