import { router, usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { Dialog, TextField } from '../Dialog';
import { Choice } from '../form/Choice';
import { CopyButton } from './CopyButton';
import { PermissionList, type Permission } from './PermissionList';
import { Section, SectionForm } from './Section';

type Values = { name: string; workspace_id: string; expiration: string; permissions: string[] };
type Props = { fresh: Values; expirations: { value: string; label: string }[]; workspaces: { value: string; label: string; permissions: Permission[] }[] };

const fields = ['name', 'workspace_id', 'expiration', 'permissions'];

export function CreateToken() {
    const t = useStrings();
    const { url } = useFrame();
    const { fresh, workspaces, expirations } = usePage<Props>().props;
    const [values, setValues] = useState(fresh);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const [token, setToken] = useState<string | null>(null);
    const change = (changed: Partial<Values>) => setValues((current) => ({ ...current, ...changed }));
    const grantable = (workspace: string) => workspaces.find(({ value }) => value === workspace)?.permissions ?? [];

    const chooseWorkspace = (workspace: string) => {
        const allowed = grantable(workspace).map(({ value }) => value);

        change({ workspace_id: workspace, permissions: values.permissions.filter((permission) => allowed.includes(permission)) });
    };

    const create = async () => {
        setIsBusy(true);
        setErrors({});

        try {
            const answer = await request<{ token: string }>(`${url}/account/tokens`, { method: 'POST', body: values });

            setToken(answer.token);
            setValues(fresh);
            router.reload({ only: ['tokens'] });
        } catch (failure) {
            setErrors(fieldErrors(failure, fields));
        }

        setIsBusy(false);
    };

    return (
        <Section heading={t('sections.create.title')} description={t('sections.create.description')}>
            <SectionForm submit={t('actions.create')} isBusy={isBusy} onSubmit={() => void create()}>
                <TextField label={t('form.name')} value={values.name} error={errors.name} autoComplete="off" required onChange={(name) => change({ name })} />
                <Choice label={t('form.workspace')} value={values.workspace_id} error={errors.workspace_id} choices={workspaces} required onChange={chooseWorkspace} />
                <Choice label={t('form.expiration')} value={values.expiration} error={errors.expiration} choices={expirations} required onChange={(expiration) => change({ expiration })} />
                <PermissionList permissions={grantable(values.workspace_id)} chosen={values.permissions} error={errors.permissions} onChange={(permissions) => change({ permissions })} />
            </SectionForm>
            {token !== null && <NewToken token={token} onClose={() => setToken(null)} />}
        </Section>
    );
}

function NewToken({ token, onClose }: { token: string; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const words = 'modals.show_token';

    return (
        <Dialog heading={t(`${words}.title`)} description={t(`${words}.description`)} width="lg" isPinned submit={null} cancel={t(`${words}.cancel_label`)} onSubmit={onClose} onClose={onClose}>
            <Field>
                <div className="flex items-center justify-between gap-2">
                    <FieldLabel htmlFor={id}>{t('form.token')}</FieldLabel>
                    <CopyButton value={token} label={t(`${words}.copy_to_clipboard_tooltip`)} text={t(`${words}.copy_to_clipboard_tooltip`)} copied={t(`${words}.copied_tooltip`)} />
                </div>
                <Input id={id} readOnly value={token} className="h-9 font-mono max-sm:h-12 max-sm:text-base" onFocus={(event) => event.target.select()} />
            </Field>
        </Dialog>
    );
}
