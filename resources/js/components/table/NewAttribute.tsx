import { useState } from 'react';
import { request } from '../../lib/http';
import { ATTRIBUTE_REQUESTED, type AttributeRequest, type CreatedAttribute } from '../../lib/new-attribute';
import { useStrings } from '../../lib/strings';
import { fieldErrors, showToast, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { newOption, optionErrors, OptionList, type Option } from '../attributes/OptionList';
import { Dialog, TextField } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';
import type { RecordTable } from './useRecordTable';

const DEFAULT_TYPE = 'text';

export function NewAttribute({ table }: { table: RecordTable }) {
    const [asked, setAsked] = useState<AttributeRequest | null>(null);

    useWindowEvent<AttributeRequest>(ATTRIBUTE_REQUESTED, setAsked);

    return asked && <NewAttributeDialog table={table} asked={asked} onClose={() => setAsked(null)} />;
}

function NewAttributeDialog({ table, asked, onClose }: { table: RecordTable; asked: AttributeRequest; onClose: () => void }) {
    const t = useStrings();
    const { attributeTypes, attributeTargets, limits, urls } = table.page;
    const [name, setName] = useState('');
    const [type, setType] = useState(asked.type ?? DEFAULT_TYPE);
    const [options, setOptions] = useState<Option[]>(() => [newOption()]);
    const [target, setTarget] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [wrongOptions, setWrongOptions] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const chosen = attributeTypes.find((entry) => entry.type === type);

    const create = async () => {
        setBusy(true);

        try {
            const { code, fitsOnCards, ...toast } = await request<Toast & Omit<CreatedAttribute, 'name'>>(`${urls.list}/attributes`, {
                method: 'POST',
                body: { name, type, ...(chosen?.hasOptions && { options: options.map((option) => ({ name: option.name })) }), ...(chosen?.isLink && { lookup_type: target }) },
            });

            if (asked.onCreated) {
                asked.onCreated({ code, name, fitsOnCards });
            } else {
                showToast(toast);
                // A table that knows its columns takes the new one last.
                table.change({}, { keepPage: true });
            }

            onClose();
        } catch (failure) {
            const found = fieldErrors(failure, ['name', 'type', 'options', 'lookup_type']);

            setErrors(found);
            setWrongOptions(optionErrors(found, options));

            setBusy(false);
        }
    };

    return (
        <Dialog heading={t('views.create_attribute')} submit={t('views.create_attribute_submit')} busy={busy} onSubmit={() => void create()} onClose={onClose}>
            <TextField label={t('views.attribute_name')} value={name} onChange={setName} error={errors.name} maxLength={limits.attributeName} required />
            <Choice label={t('views.attribute_type')} value={type} error={errors.type} required choices={attributeTypes.map((entry) => ({ value: entry.type, label: entry.label, icon: entry.icon }))} onChange={setType} />
            {chosen?.hasOptions && (
                <OptionList
                    label={<Required>{t('views.attribute_options')}</Required>}
                    words={{ name: t('views.attribute_option_placeholder'), add: t('views.attribute_add_option') }}
                    options={options}
                    errors={wrongOptions}
                    error={errors.options}
                    keepsOne
                    onAdd={options.length < limits.attributeOptions ? newOption : undefined}
                    onChange={setOptions}
                />
            )}
            {chosen?.isLink && <Choice label={t('views.attribute_lookup')} value={target} error={errors.lookup_type} required choices={Object.entries(attributeTargets).map(([value, label]) => ({ value, label }))} onChange={setTarget} />}
        </Dialog>
    );
}
