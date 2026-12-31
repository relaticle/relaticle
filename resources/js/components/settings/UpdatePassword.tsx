import { useState } from 'react';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { Refused } from '../../lib/http';
import { send } from '../../lib/send';
import { PasswordField } from '../form/PasswordField';
import { IdentityDialog, useIdentity } from './IdentityDialog';
import { Section, SectionForm } from './Section';

const EMPTY = { password: '', password_confirmation: '' };

export function UpdatePassword() {
    const t = useStrings();
    const { url } = useFrame();
    const section = `sections.${useIdentity().hasPassword ? 'update' : 'set'}_password`;
    const [values, setValues] = useState(EMPTY);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const [isAsking, setIsAsking] = useState(false);
    const enter = (field: keyof typeof EMPTY) => (value: string) => setValues((current) => ({ ...current, [field]: value }));

    const write = async () => {
        await send('put', `${url}/account/password`, values, 'updatePassword');
        setValues(EMPTY);
    };

    // The server looks at the password first, so nobody proves who they are for one it refuses.
    const save = async () => {
        setIsBusy(true);
        setErrors({});

        try {
            await write();
        } catch (failure) {
            if (failure instanceof Refused && failure.errors.identity) {
                setIsAsking(true);
            } else {
                setErrors(fieldErrors(failure, ['password']));
            }
        }

        setIsBusy(false);
    };

    return (
        <Section heading={t(`${section}.title`)} description={t(`${section}.description`)}>
            <SectionForm submit={t('actions.save')} isBusy={isBusy} onSubmit={() => void save()}>
                <PasswordField label={t('form.new_password.label')} value={values.password} error={errors.password} autoComplete="new-password" onChange={enter('password')} />
                {values.password !== '' && <PasswordField label={t('form.confirm_password.label')} value={values.password_confirmation} autoComplete="new-password" onChange={enter('password_confirmation')} />}
            </SectionForm>
            {isAsking && (
                <IdentityDialog
                    change="set_password"
                    target={null}
                    heading={t(`${section}.title`)}
                    description={t('confirm.description')}
                    submit={t('actions.save')}
                    run={write}
                    onClose={() => setIsAsking(false)}
                />
            )}
        </Section>
    );
}
