import { Info } from 'lucide-react';
import { Suspense } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { part } from '../../lib/part';
import { useStrings } from '../../lib/strings';
import { Choice } from '../form/Choice';
import { holdsVariable } from './prompt-text';
import type { AutofillType, Setting, Settings } from './types';

const PROMPT = 'autofill-prompt';
const PromptEditor = part(() => import('./PromptEditor'));

export const NEW_SETTING: Setting = { confidence: true, new_options: false };

const typeOf = ({ type }: Setting, types: AutofillType[]) => types.find(({ value }) => value === type) ?? types[0];
const readsEveryAttribute = ({ every_attribute, prompt }: Setting) => every_attribute === true && !holdsVariable(prompt ?? '');

// What the server keeps of the fields.
export const settingBody = (setting: Setting, types: AutofillType[]) => ({
    type: typeOf(setting, types)?.value,
    prompt: setting.prompt ?? '',
    confidence: setting.confidence,
    new_options: setting.new_options,
    ...(readsEveryAttribute(setting) && { every_attribute: true }),
});

type Props = Omit<Settings, 'setting'> & { setting: Setting; errors: Record<string, string>; onChange: (changed: Setting) => void };

export function AutofillFields({ setting, types, variables, limits, errors, onChange }: Props) {
    const t = useStrings();
    const type = typeOf(setting, types);

    return (
        <>
            <Choice label={t('autofill.type')} value={type?.value ?? null} error={errors.type} choices={types} onChange={(value) => onChange({ type: value as Setting['type'] })} />
            {type && (
                <Field data-invalid={errors.prompt ? true : undefined}>
                    <FieldLabel id={`${PROMPT}-label`} htmlFor={PROMPT}>
                        {t('autofill.prompt')}
                        <span title={type.help} className="text-muted-foreground">
                            <Info aria-hidden="true" className="size-3.5" />
                            <span className="sr-only">{type.help}</span>
                        </span>
                    </FieldLabel>
                    <Suspense fallback={<div className="h-28 animate-pulse rounded-lg bg-muted" />}>
                        <PromptEditor
                            id={PROMPT}
                            value={setting.prompt ?? ''}
                            variables={variables}
                            limits={limits}
                            placeholder={type.placeholder}
                            invalid={errors.prompt !== undefined}
                            describedBy={`${PROMPT}-note`}
                            onChange={(prompt) => onChange({ prompt })}
                        />
                    </Suspense>
                    {errors.prompt ? <FieldError id={`${PROMPT}-note`}>{errors.prompt}</FieldError> : readsEveryAttribute(setting) && <FieldDescription id={`${PROMPT}-note`}>{t('autofill.reads_every_attribute')}</FieldDescription>}
                </Field>
            )}
            {type?.value === 'web_agent' && <Tick label={t('autofill.show_confidence')} checked={setting.confidence === true} onChange={(confidence) => onChange({ confidence })} />}
            {type?.value === 'classify' && <Tick label={t('autofill.new_options')} checked={setting.new_options === true} onChange={(new_options) => onChange({ new_options })} />}
        </>
    );
}

const Tick = ({ label, checked, onChange }: { label: string; checked: boolean; onChange: (checked: boolean) => void }) => (
    <label className="flex items-center gap-2 text-sm max-sm:min-h-11 max-sm:text-base">
        <Checkbox checked={checked} onCheckedChange={onChange} />
        {label}
    </label>
);
