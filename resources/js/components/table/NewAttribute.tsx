import { GripVertical, Plus, X } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useDragOrder } from '../../lib/drag-order';
import { Refused, request } from '../../lib/http';
import { ATTRIBUTE_REQUESTED, type AttributeRequest, type CreatedAttribute } from '../../lib/new-attribute';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { Dialog, TextField } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';
import { controlSize } from '../form/Picker';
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
    const [options, setOptions] = useState<Option[]>([{ key: '0', name: '' }]);
    const [target, setTarget] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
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
                table.read();
            }

            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }

            setBusy(false);
        }
    };

    return (
        <Dialog heading={t('views.create_attribute')} submit={t('views.create_attribute_submit')} busy={busy} onSubmit={() => void create()} onClose={onClose}>
            <TextField label={t('views.attribute_name')} value={name} onChange={setName} error={errors.name} maxLength={limits.attributeName} required />
            <Choice label={t('views.attribute_type')} value={type} error={errors.type} required choices={attributeTypes.map((entry) => ({ value: entry.type, label: entry.label, icon: entry.icon }))} onChange={setType} />
            {chosen?.hasOptions && <Options options={options} errors={errors} max={limits.attributeOptions} onChange={setOptions} />}
            {chosen?.isLink && <Choice label={t('views.attribute_lookup')} value={target} error={errors.lookup_type} required choices={Object.entries(attributeTargets).map(([value, label]) => ({ value, label }))} onChange={setTarget} />}
        </Dialog>
    );
}

type Option = { key: string; name: string };

function Options({ options, errors, max, onChange }: { options: Option[]; errors: Record<string, string>; max: number; onChange: (options: Option[]) => void }) {
    const t = useStrings();
    const id = useId();
    const nextKey = useRef(options.length);
    const byKey = new Map(options.map((option) => [option.key, option]));
    const { order, start } = useDragOrder(
        options.map(({ key }) => key),
        (keys) => onChange(keys.flatMap((key) => byKey.get(key) ?? [])),
    );
    const inputId = (key: string) => `${id}-${key}`;
    const focus = (key?: string) => key && focusSoon(`#${CSS.escape(inputId(key))}`);

    const add = () => {
        const key = String(nextKey.current++);

        onChange([...options, { key, name: '' }]);
        focus(key);
    };

    return (
        <Field role="group" aria-labelledby={`${id}-label`} data-invalid={errors.options ? true : undefined}>
            <span id={`${id}-label`} className="text-sm font-medium">
                <Required>{t('views.attribute_options')}</Required>
            </span>
            <div className="flex flex-col gap-2">
                {order.map((key) => {
                    const option = byKey.get(key);
                    const at = options.findIndex((other) => other.key === key);
                    const error = errors[`options.${at}.name`];

                    return (
                        option && (
                            <div key={key} data-drag-key={key} className="flex flex-col gap-1">
                                <div className="flex items-center gap-1">
                                    {options.length > 1 && (
                                        <span title={t('ui.move_option')} className="flex h-9 w-6 shrink-0 cursor-grab touch-none items-center justify-center text-muted-foreground max-sm:h-11 max-sm:w-8" onPointerDown={start(key)}>
                                            <GripVertical className="size-4" />
                                        </span>
                                    )}
                                    <Input
                                        id={inputId(key)}
                                        type="text"
                                        value={option.name}
                                        required
                                        maxLength={255}
                                        placeholder={t('views.attribute_option_placeholder')}
                                        aria-label={t('views.attribute_option_placeholder')}
                                        aria-invalid={error ? true : undefined}
                                        aria-describedby={error && `${inputId(key)}-note`}
                                        className={controlSize}
                                        onChange={(event) => onChange(options.map((other) => (other.key === key ? { key, name: event.target.value } : other)))}
                                    />
                                    {options.length > 1 && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${t('ui.delete_option')} ${option.name}`.trim()}
                                            className="text-muted-foreground max-sm:size-11"
                                            onClick={() => {
                                                onChange(options.filter((other) => other.key !== key));
                                                focus((options[at + 1] ?? options[at - 1])?.key);
                                            }}
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </div>
                                {error && <FieldError id={`${inputId(key)}-note`}>{error}</FieldError>}
                            </div>
                        )
                    );
                })}
                {options.length < max && (
                    <Button variant="ghost" className="self-start text-muted-foreground max-sm:h-11" onClick={add}>
                        <Plus />
                        {t('views.attribute_add_option')}
                    </Button>
                )}
            </div>
            {errors.options && <FieldError>{errors.options}</FieldError>}
        </Field>
    );
}
