import { Globe, Plus, Trash2, Users } from 'lucide-react';
import { useEffect, useId, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Refused, request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { Dialog } from '../Dialog';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';
import { Picker } from '../form/Picker';
import { Skeleton } from '../record/layout';
import { LevelCards } from './LevelCards';
import type { Share, Sharing } from './types';

export function SharingDialog({ url, onClose }: { url: string; onClose: () => void }) {
    const t = useStrings();
    const [sharing, setSharing] = useState<Sharing | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isBusy, setIsBusy] = useState(false);
    const whoSees = t('record_emails.fields.privacy_tier.label');

    useEffect(() => {
        const load = new AbortController();

        request<Sharing>(`${url}/sharing`, { signal: load.signal })
            .then(setSharing)
            .catch(() => {
                if (!load.signal.aborted) {
                    tellFailure();
                    onClose();
                }
            });

        return () => load.abort();
    }, [url]);

    const changeShares = (change: (shares: Share[]) => Share[]) => {
        setErrors({});
        setSharing((current) => current && { ...current, shares: change(current.shares) });
    };

    const save = async () => {
        if (!sharing) {
            return;
        }

        setIsBusy(true);

        try {
            showToast(await request<Toast>(`${url}/sharing`, { method: 'PUT', body: { tier: sharing.tier, shares: sharing.shares } }));
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }
        } finally {
            setIsBusy(false);
        }
    };

    return (
        <Dialog
            heading={t('record_emails.actions.manage_sharing.modal_heading')}
            submit={t('record_emails.actions.manage_sharing.submit')}
            width="xl"
            busy={isBusy || sharing === null}
            onSubmit={() => void save()}
            onClose={onClose}
        >
            {!sharing && <Skeleton rows={6} />}
            {sharing && (
                <>
                    <Part icon={<Globe />} title={whoSees}>
                        <LevelCards label={whoSees} levels={sharing.tiers} value={sharing.tier} error={errors.tier} onChange={(tier) => setSharing({ ...sharing, tier })} />
                    </Part>
                    <Part icon={<Users />} title={t('record_emails.fields.shares.label')} text={t('emails.sharing.fields.shares.description')}>
                        {sharing.shares.map((share, index) => (
                            <ShareRow
                                key={index}
                                share={share}
                                others={sharing.shares.filter((other) => other !== share)}
                                sharing={sharing}
                                errors={{ tier: errors[`shares.${index}.tier`], people: errors[`shares.${index}.shared_with`] }}
                                onChange={(changed) => changeShares((shares) => shares.map((other) => (other === share ? changed : other)))}
                                onRemove={() => changeShares((shares) => shares.filter((other) => other !== share))}
                            />
                        ))}
                        {sharing.shares.length < sharing.tiers.length && (
                            <Button variant="outline" tabIndex={0} className="self-center max-sm:h-11 max-sm:text-base" onClick={() => changeShares((shares) => [...shares, { tier: null, shared_with: [] }])}>
                                <Plus />
                                {t('emails.sharing.fields.shares.add_action_label')}
                            </Button>
                        )}
                    </Part>
                </>
            )}
        </Dialog>
    );
}

function Part({ icon, title, text, children }: { icon: ReactNode; title: string; text?: string; children: ReactNode }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <div>
                <h3 id={id} className="flex items-center gap-2 text-sm font-semibold max-sm:text-base [&>svg]:size-4 [&>svg]:text-muted-foreground">
                    {icon}
                    {title}
                </h3>
                {text && <p className="mt-0.5 text-sm text-muted-foreground">{text}</p>}
            </div>
            {children}
        </section>
    );
}

type RowProps = { share: Share; others: Share[]; sharing: Sharing; errors: { tier?: string; people?: string }; onChange: (share: Share) => void; onRemove: () => void };

function ShareRow({ share, others, sharing: { tiers, teammates }, errors, onChange, onRemove }: RowProps) {
    const t = useStrings();
    const id = useId();
    const label = t('record_emails.fields.shared_with.label');
    const taken = others.flatMap((other) => other.shared_with);

    return (
        <div role="group" aria-label={tiers.find(({ value }) => value === share.tier)?.label ?? t('emails.sharing.fields.shares.new_item')} className="flex items-start gap-3 rounded-xl border p-3 max-sm:flex-col">
            <div className="w-40 shrink-0 max-sm:w-full">
                <Choice
                    label={t('record_emails.fields.tier.label')}
                    value={share.tier}
                    error={errors.tier}
                    required
                    choices={tiers.map(({ value, label, icon }) => ({ value, label, icon, disabled: others.some((other) => other.tier === value) }))}
                    onChange={(tier) => onChange({ ...share, tier })}
                />
            </div>
            <Field data-invalid={errors.people ? true : undefined} className="min-w-0 flex-1">
                <FieldLabel id={`${id}-label`} htmlFor={id}>
                    <Required>{label}</Required>
                </FieldLabel>
                <Picker
                    id={id}
                    label={label}
                    isMultiple
                    options={teammates.filter((teammate) => !taken.includes(teammate.id))}
                    chosen={teammates.filter((teammate) => share.shared_with.includes(teammate.id))}
                    placeholder={t('emails.sharing.fields.shared_with.placeholder')}
                    searchLabel={t('form.search')}
                    invalid={errors.people !== undefined}
                    describedBy={errors.people && `${id}-error`}
                    onChange={(chosen) => onChange({ ...share, shared_with: chosen.map((teammate) => teammate.id) })}
                />
                {errors.people && <FieldError id={`${id}-error`}>{errors.people}</FieldError>}
            </Field>
            <Button variant="ghost" size="icon-lg" tabIndex={0} aria-label={t('composer.remove_recipient')} title={t('composer.remove_recipient')} className="text-muted-foreground sm:mt-5.5 max-sm:h-11 max-sm:w-full" onClick={onRemove}>
                <Trash2 />
            </Button>
        </div>
    );
}
