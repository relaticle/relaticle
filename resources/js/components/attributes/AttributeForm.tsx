import { Sparkles } from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useFrame } from '../../lib/frame';
import { send } from '../../lib/send';
import { OwnStrings, useStrings, type Strings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { AutofillFields } from '../autofill/AutofillFields';
import { Dialog, TextField } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';
import { Picker } from '../form/Picker';
import { SwitchField } from '../form/SwitchField';
import { bodyOf, draftOf, moneyOf, sample, sentRows, type Draft } from './draft';
import { Group } from './Group';
import { LinkFields } from './LinkFields';
import { OptionFields } from './OptionFields';
import { optionErrors } from './OptionList';
import type { AttributeFormData, AttributeType } from './types';

const MAX_VALUES = 20;
const AUTOFILL = 'settings.additional.autofill.';

// What stands under a field. The rest is said in a message.
const SHOWN = [
    'name',
    'type',
    'options',
    'settings.description',
    'settings.max_values',
    'settings.unique_per_entity_type',
    'settings.additional.currency_code',
    'settings.additional.display_type',
    'settings.additional.decimal_places',
    `${AUTOFILL}type`,
    `${AUTOFILL}prompt`,
    'relationship.target_entity_type',
    'relationship.cardinality',
    'relationship.allow_multiple',
    'relationship.paired_field_name',
    'relationship.keep_first',
];

type Props = { form: AttributeFormData; url: string; onClose: () => void };

// Makes an attribute, or changes a saved one.
export default function AttributeForm(props: Props) {
    const { ui } = useFrame().strings;
    const { strings } = props.form;

    return (
        <OwnStrings value={useMemo(() => ({ ...strings, ui: { ...(ui as Strings), ...(strings.ui as Strings) } }), [strings, ui])}>
            <Fields {...props} />
        </OwnStrings>
    );
}

function Fields({ form, url, onClose }: Props) {
    const t = useStrings();
    const id = useId();
    const { saved, types, limits, sections, strings } = form;
    const [draft, setDraft] = useState(() => draftOf(form));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const fields = useRef<HTMLDivElement>(null);
    const type = types.find(({ value }) => value === draft.type) ?? types[0]!;
    const change = (changed: Partial<Draft>) => setDraft((current) => ({ ...current, ...changed }));
    const part = { type, draft, form, errors, onChange: change };

    useEffect(() => fields.current?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus(), [errors, wrong]);

    const save = async () => {
        setIsBusy(true);
        setErrors({});
        setWrong({});

        try {
            await send(saved ? 'put' : 'post', url, bodyOf(draft, type, form));
            onClose();
        } catch (failure) {
            const rows = sentRows(draft, type, sections);
            const found = fieldErrors(failure, [...SHOWN, ...rows.map((_, at) => `options.${at}.name`)]);

            setErrors(found);
            setWrong(optionErrors(found, rows));
            setIsBusy(false);
        }
    };

    const saveOnShortcut = (event: KeyboardEvent<HTMLElement>) => {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            event.currentTarget.closest('form')?.requestSubmit();
        }
    };

    return (
        <Dialog heading={strings.heading} submit={strings.submit} width="3xl" busy={isBusy} onSubmit={() => void save()} onClose={onClose}>
            <div ref={fields} className="flex flex-col gap-5 sm:gap-6" onKeyDownCapture={saveOnShortcut}>
                <Field data-invalid={errors.type ? true : undefined}>
                    <FieldLabel id={`${id}-type-label`} htmlFor={`${id}-type`}>
                        {saved ? t('form.type') : <Required>{t('form.type')}</Required>}
                    </FieldLabel>
                    <Picker
                        id={`${id}-type`}
                        label={t('form.type')}
                        options={types.map(glyphed)}
                        chosen={[glyphed(type)]}
                        placeholder=""
                        searchLabel={t('form.type_search_prompt')}
                        empty={t('form.type_no_results')}
                        canClear={false}
                        disabled={saved !== null}
                        invalid={Boolean(errors.type)}
                        describedBy={errors.type && `${id}-type-note`}
                        onChange={([picked]) => picked && change({ type: picked.id })}
                    />
                    {errors.type && <FieldError id={`${id}-type-note`}>{errors.type}</FieldError>}
                </Field>
                <div data-starts-here={saved?.isSystem ? undefined : ''}>
                    <TextField label={t('form.name')} value={draft.name} error={errors.name} autoComplete="off" maxLength={limits.name} required disabled={saved?.isSystem} onChange={(name) => change({ name })} />
                </div>
                <Field data-invalid={errors['settings.description'] ? true : undefined}>
                    <FieldLabel htmlFor={`${id}-description`}>
                        {t('form.description')}
                        <span className="-ml-1 font-normal text-muted-foreground">{t('form.description_optional')}</span>
                    </FieldLabel>
                    <Textarea
                        id={`${id}-description`}
                        value={draft.description}
                        maxLength={limits.description}
                        rows={2}
                        placeholder={t('form.description_placeholder')}
                        className="max-sm:text-base"
                        onChange={(event) => change({ description: event.target.value })}
                    />
                    {errors['settings.description'] && <FieldError>{errors['settings.description']}</FieldError>}
                </Field>
                <Abilities {...part} />
                {type.isMoney && <Money {...part} />}
                {type.autofill.length > 0 && <Autofill {...part} />}
                {type.isLink && <LinkFields {...part} />}
                {type.hasOptions && <OptionFields {...part} wrong={wrong} />}
            </div>
        </Dialog>
    );
}

type PartProps = { type: AttributeType; draft: Draft; form: AttributeFormData; errors: Record<string, string>; onChange: (changed: Partial<Draft>) => void };

const glyphed = ({ value, label, icon }: AttributeType) => ({ id: value, label, glyph: icon });

function Abilities({ type: { hasColors, hasMany, hasUnique, isLink }, draft, form: { saved }, errors, onChange }: PartProps) {
    const t = useStrings();
    const takesMany = hasMany && !isLink;

    return (
        (hasColors || takesMany || hasUnique) && (
            <div className="grid items-start gap-x-6 gap-y-5 sm:grid-cols-2">
                {hasColors && <SwitchField label={t('form.enable_option_colors')} hint={t('form.enable_option_colors_help')} checked={draft.hasColors} onChange={(on) => onChange({ hasColors: on })} />}
                {takesMany && <SwitchField label={t('form.allow_multiple')} hint={t('form.allow_multiple_help')} checked={draft.hasMany} onChange={(on) => onChange({ hasMany: on, ...(on && { max: '2' }) })} />}
                {takesMany && draft.hasMany && (
                    <TextField label={t('form.max_values')} hint={t('form.max_values_help')} error={errors['settings.max_values']} type="number" min={1} max={MAX_VALUES} required value={draft.max} onChange={(max) => onChange({ max })} />
                )}
                {hasUnique && (
                    <SwitchField
                        label={t('form.unique_per_entity_type')}
                        hint={t('form.unique_per_entity_type_help')}
                        error={errors['settings.unique_per_entity_type']}
                        checked={draft.isUnique}
                        disabled={saved?.isSystem}
                        onChange={(on) => onChange({ isUnique: on })}
                    />
                )}
            </div>
        )
    );
}

function Money({ draft, form: { currencies, decimals }, errors, onChange }: PartProps) {
    const t = useStrings();
    const id = useId();
    const error = errors['settings.additional.currency_code'];
    const options = currencies.map(({ value, label }) => ({ id: value, label }));

    return (
        <Group label={t('currency.fieldset')}>
            <Field data-invalid={error ? true : undefined}>
                <FieldLabel id={`${id}-label`} htmlFor={id}>
                    <Required>{t('currency.currency')}</Required>
                </FieldLabel>
                <Picker
                    id={id}
                    label={t('currency.currency')}
                    options={options}
                    chosen={options.filter((option) => option.id === draft.currency)}
                    placeholder={t('form.choose')}
                    searchLabel={t('form.search')}
                    canClear={false}
                    invalid={Boolean(error)}
                    onChange={([picked]) => picked && onChange(moneyOf(picked.id, decimals))}
                />
                {error && <FieldError>{error}</FieldError>}
            </Field>
            <Choice
                label={t('currency.display')}
                value={draft.display}
                error={errors['settings.additional.display_type']}
                required
                choices={['symbol', 'code'].map((value) => ({ value, label: t(`currency.display_options.${value}`) }))}
                onChange={(display) => onChange({ display })}
            />
            <Choice
                label={t('currency.decimal_places')}
                value={draft.decimals}
                error={errors['settings.additional.decimal_places']}
                note={t('currency.decimal_places_helper')}
                required
                choices={decimals.map(({ value, label }) => ({ value, label: `${label} (${sample(draft.currency, Number(value))})` }))}
                onChange={(digits) => onChange({ decimals: digits })}
            />
        </Group>
    );
}

function Autofill({ type, draft: { autofill: setting, isFilled }, form: { autofill: choices }, errors, onChange }: PartProps) {
    const t = useStrings();
    const id = useId();
    const own = Object.entries(errors).flatMap(([key, error]) => (key.startsWith(AUTOFILL) ? [[key.slice(AUTOFILL.length), error]] : []));

    return (
        <section aria-labelledby={id} className="rounded-lg border border-gray-200 dark:border-white/10">
            <div className="flex items-center gap-2 px-3 py-2.5 max-sm:min-h-12">
                <Sparkles aria-hidden="true" className="size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                <span id={id} className="flex-1 text-sm font-medium">
                    {t('autofill.enable')}
                </span>
                <Switch aria-labelledby={id} checked={isFilled} onCheckedChange={(on) => onChange({ isFilled: on })} />
            </div>
            {isFilled && (
                <div className="flex flex-col gap-4 border-t border-gray-100 p-3 dark:border-white/5">
                    <AutofillFields
                        {...choices}
                        types={choices.types.filter(({ value }) => type.autofill.includes(value))}
                        setting={setting}
                        errors={Object.fromEntries(own)}
                        onChange={(changed) => onChange({ autofill: { ...setting, ...changed } })}
                    />
                </div>
            )}
        </section>
    );
}
