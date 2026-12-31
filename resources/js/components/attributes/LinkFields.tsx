import { ArrowRightLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { useStrings } from '../../lib/strings';
import { TextField } from '../Dialog';
import { Choice } from '../form/Choice';
import { SwitchField } from '../form/SwitchField';
import { PathIcon } from '../PathIcon';
import { isNarrower, type Draft } from './draft';
import { Group } from './Group';
import type { AttributeFormData, AttributeType, Entity } from './types';

const box = 'rounded-xl p-4 ring-1';
const end = 'min-w-0 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10';

type Props = { type: AttributeType; draft: Draft; form: AttributeFormData; errors: Record<string, string>; onChange: (changed: Partial<Draft>) => void };

// What an attribute that links records leads to, and how many it holds.
export function LinkFields(props: Props) {
    const { type, draft, form, errors, onChange } = props;
    const t = useStrings();

    const target = (isLabelHidden: boolean) => (
        <Choice
            label={t('form.record.target')}
            isLabelHidden={isLabelHidden}
            value={draft.target}
            error={errors['relationship.target_entity_type']}
            note={t('form.record.target_help')}
            required
            disabled={form.saved !== null}
            choices={form.entities.map(({ value, label }) => ({ value, label }))}
            onChange={(value) => onChange({ target: value, ...(value !== form.source && { isSymmetric: false }) })}
        />
    );

    const keepFirst = isNarrower(draft, type, form.saved?.link) && <KeepFirst checked={draft.keepsFirst} error={errors['relationship.keep_first']} onChange={(keepsFirst) => onChange({ keepsFirst })} />;

    if (type.isPaired) {
        return (
            <Ends {...props} target={target(true)}>
                {keepFirst}
            </Ends>
        );
    }

    return (
        <Group label={t('form.record.label')}>
            {target(false)}
            <SwitchField label={t('form.allow_multiple')} hint={t('form.allow_multiple_help')} error={errors['relationship.allow_multiple']} checked={draft.linksMany} onChange={(linksMany) => onChange({ linksMany })} />
            {keepFirst && <div className="sm:col-span-2">{keepFirst}</div>}
        </Group>
    );
}

// The two record types with how they connect between them.
function Ends({ draft, form: { saved, source: here, entities, cardinalities }, errors, target: targetField, onChange, children }: Props & { target: ReactNode; children: ReactNode }) {
    const t = useStrings();
    const { isSymmetric, pairedName, cardinality } = draft;
    const source = entities.find(({ value }) => value === here);
    const target = entities.find(({ value }) => value === draft.target);
    const names = { source: source?.one ?? '', sources: source?.many ?? '', target: target?.one ?? '', targets: target?.many ?? '', Targets: target?.label ?? '' };
    const banner = isSymmetric ? 'sync_banner_symmetric' : pairedName.trim() ? 'sync_banner' : saved ? 'sync_banner_one_way_saved' : 'sync_banner_one_way';

    // One attribute that both ends read can only mean the same on both.
    const makeSymmetric = (next: boolean) => onChange({ isSymmetric: next, ...(next && !cardinalities.find(({ value }) => value === cardinality)?.isEven && { cardinality: 'many_to_many' }) });

    return (
        <div className="flex flex-col gap-4">
            <div role="note" className={`flex items-start gap-3 bg-primary-50 text-sm text-primary-700 ring-primary-600/10 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/20 ${box}`}>
                <ArrowRightLeft aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
                <p>{t(`form.record.${banner}`, names)}</p>
            </div>
            <div className="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,14rem)_minmax(0,1fr)]">
                <section aria-label={t('form.record.this_entity')} className={end}>
                    <EndName label={t('form.record.this_entity')} entity={source} />
                    <p className="mt-3 text-xs text-muted-foreground">{t('form.record.name_on', { records: names.sources })}</p>
                    <p className="mt-1 truncate text-sm">{draft.name.trim() || t('form.record.untitled_field')}</p>
                </section>
                <div className="flex flex-col gap-2">
                    <Choice
                        label={t('form.record.cardinality')}
                        value={cardinality}
                        error={errors['relationship.cardinality']}
                        required
                        choices={cardinalities.filter(({ isEven }) => isEven || !isSymmetric)}
                        onChange={(value) => onChange({ cardinality: value })}
                    />
                    <p className="text-sm text-gray-700 dark:text-gray-200">{t(`form.record.${isSymmetric ? 'sentence_symmetric' : 'sentence'}.${cardinality}`, names)}</p>
                </div>
                <section aria-label={t('form.record.related_entity')} className={`flex flex-col gap-3 ${end}`}>
                    {saved ? (
                        <EndName label={t('form.record.related_entity')} entity={target} />
                    ) : (
                        <div>
                            <EndLabel>{t('form.record.related_entity')}</EndLabel>
                            <div className="mt-2">{targetField}</div>
                        </div>
                    )}
                    {(saved ? pairedName !== '' : !isSymmetric) && (
                        <TextField
                            label={t('form.record.name_on', { records: names.targets })}
                            value={pairedName}
                            hint={t(`form.record.${saved ? 'paired_field_name_saved_help' : 'paired_field_name_help'}`, names)}
                            error={errors['relationship.paired_field_name']}
                            placeholder={source?.label}
                            maxLength={50}
                            disabled={saved !== null}
                            onChange={(name) => onChange({ pairedName: name })}
                        />
                    )}
                </section>
            </div>
            {!saved && draft.target === here && (
                <div className={`bg-gray-50 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10 ${box}`}>
                    <SwitchField label={t('form.record.is_symmetric')} hint={t('form.record.is_symmetric_help')} checked={isSymmetric} onChange={makeSymmetric} />
                </div>
            )}
            {children}
        </div>
    );
}

const EndLabel = ({ children }: { children: string }) => <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{children}</p>;

const EndName = ({ label, entity }: { label: string; entity?: Entity }) => (
    <div>
        <EndLabel>{label}</EndLabel>
        <div className="mt-2 flex items-center gap-2">
            {entity && <PathIcon d={entity.icon} className="size-5 shrink-0 text-gray-400 dark:text-gray-500" />}
            <span className="truncate text-sm font-semibold">{entity?.title}</span>
        </div>
    </div>
);

function KeepFirst({ checked, error, onChange }: { checked: boolean; error?: string; onChange: (checked: boolean) => void }) {
    const t = useStrings();

    return (
        <Field orientation="horizontal" data-invalid={error ? true : undefined} className={`bg-warning-50 ring-warning-600/20 dark:bg-warning-400/10 dark:ring-warning-400/20 ${box}`}>
            <Checkbox id="keep-first" checked={checked} aria-invalid={error ? true : undefined} aria-describedby="keep-first-note" onCheckedChange={onChange} />
            <FieldContent>
                <FieldLabel htmlFor="keep-first">{t('form.record.keep_first')}</FieldLabel>
                <FieldDescription id="keep-first-note">{t('form.record.keep_first_help')}</FieldDescription>
                {error && <FieldError>{error}</FieldError>}
            </FieldContent>
        </Field>
    );
}
