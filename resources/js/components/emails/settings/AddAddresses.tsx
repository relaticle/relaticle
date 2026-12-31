import { useId, useState } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel, FieldLegend, FieldSet } from '@/components/ui/field';
import { useStrings } from '../../../lib/strings';
import { Dialog } from '../../Dialog';
import { TagsControl } from '../../form/ListControl';
import { SwitchField } from '../../form/SwitchField';
import { useSave } from './useSave';

type Props = { path: string; only: string[]; words: string; onClose: () => void };

// Hides addresses and domains, in one mailbox or in the whole workspace. `words` is where their texts stand.
export function AddAddresses({ path, only, words, onClose }: Props) {
    const t = useStrings();
    const text = (key: string) => t(`${words}.${key}`);
    const [emails, setEmails] = useState<string[]>([]);
    const [domains, setDomains] = useState<string[]>([]);
    const [withSubdomains, setWithSubdomains] = useState(false);
    const { busy, errors, submit } = useSave(only);

    const save = async () => {
        if (await submit(path, { method: 'POST', body: { emails, ...(domains.length > 0 && { domains }), include_subdomains: withSubdomains } })) {
            onClose();
        }
    };

    return (
        <Dialog heading={text('add')} submit={t('ui.submit')} width="xl" busy={busy} onSubmit={() => void save()} onClose={onClose}>
            <Tags label={text('emails_label')} hint={text('emails_after_label')} placeholder={text('emails_placeholder')} name="emails" value={emails} errors={errors} onChange={setEmails} />
            <FieldSet className="rounded-lg border p-4">
                <FieldLegend variant="label" className="mb-0 px-1">
                    {text('domains_label')}
                </FieldLegend>
                <Tags label={text('domains_label')} isLabelled hint={text('domains_after_label')} placeholder={text('domains_placeholder')} name="domains" value={domains} errors={errors} onChange={setDomains} />
                <SwitchField label={text('include_subdomains_label')} hint={text('include_subdomains_hint')} checked={withSubdomains} onChange={setWithSubdomains} />
            </FieldSet>
        </Dialog>
    );
}

type TagsProps = { label: string; isLabelled?: boolean; hint: string; placeholder: string; name: string; value: string[]; errors: Record<string, string>; onChange: (value: string[]) => void };

function Tags({ label, isLabelled = false, hint, placeholder, name, value, errors, onChange }: TagsProps) {
    const id = useId();
    // The server names the one that is wrong by its place.
    const error = errors[name] ?? Object.entries(errors).find(([key]) => key.startsWith(`${name}.`))?.[1];

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} className={isLabelled ? 'sr-only' : undefined}>
                {label}
            </FieldLabel>
            <TagsControl id={id} field={{ name, label, type: 'tags', placeholder }} value={value} error={error} errors={errors} onChange={onChange} />
            {error ? <FieldError>{error}</FieldError> : <FieldDescription>{hint}</FieldDescription>}
        </Field>
    );
}
