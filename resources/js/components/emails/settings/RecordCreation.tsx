import { cn } from 'cn';
import { useId, useState } from 'react';
import { Switch } from '@/components/ui/switch';
import { useStrings } from '../../../lib/strings';
import { PathIcon } from '../../PathIcon';
import { SectionForm } from '../../settings/Section';
import { LevelCards } from '../LevelCards';
import { Part } from './Part';
import type { RecordCreationPage } from './types';
import { useSave } from './useSave';

const NO_RECORDS = 'none';

type Props = Pick<RecordCreationPage, 'creation' | 'modes' | 'companyIcon'>;

// Which people and companies the email of the workspace adds by itself.
export function RecordCreation({ creation, modes, companyIcon }: Props) {
    const t = useStrings();
    const text = (key: string) => t(`privacy.record_creation.${key}`);
    const [{ mode, createsCompanies }, setValues] = useState(creation);
    const { busy, errors, submit } = useSave(['creation'], ['mode']);

    return (
        <SectionForm submit={t('privacy.actions.save')} isBusy={busy} isAside onSubmit={() => void submit('record-creation', { method: 'PUT', body: { mode, creates_companies: createsCompanies } })}>
            <Part heading={text('heading')} description={text('description')}>
                <LevelCards
                    label={text('heading')}
                    levels={modes}
                    value={mode}
                    error={errors.mode}
                    onChange={(next) => setValues((current) => ({ mode: next, createsCompanies: next !== NO_RECORDS && current.createsCompanies }))}
                />
                <Companies icon={companyIcon} isOn={createsCompanies} isDisabled={mode === NO_RECORDS} onChange={(isOn) => setValues((current) => ({ ...current, createsCompanies: isOn }))} />
            </Part>
        </SectionForm>
    );
}

function Companies({ icon, isOn, isDisabled, onChange }: { icon: string; isOn: boolean; isDisabled: boolean; onChange: (isOn: boolean) => void }) {
    const t = useStrings();
    const id = useId();

    return (
        <label
            htmlFor={id}
            className={cn(
                'group/companies mt-2 flex items-start gap-3 rounded-xl border p-4 dark:bg-white/5 has-data-checked:border-primary has-data-checked:bg-primary/5 dark:has-data-checked:bg-primary/10',
                isDisabled ? 'opacity-60' : 'cursor-pointer not-has-data-checked:hover:bg-gray-50 dark:not-has-data-checked:hover:bg-white/10',
            )}
        >
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground group-has-data-checked/companies:bg-primary/10 group-has-data-checked/companies:text-primary dark:group-has-data-checked/companies:text-primary-400">
                <PathIcon d={icon} className="size-5" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block text-sm font-medium group-has-data-checked/companies:text-primary max-sm:text-base dark:group-has-data-checked/companies:text-primary-400">{t('privacy.record_creation.companies.label')}</span>
                <span id={`${id}-hint`} className="mt-0.5 block text-sm text-gray-600 dark:text-gray-400">
                    {t('privacy.record_creation.companies.description')}
                </span>
            </span>
            <Switch id={id} checked={isOn} disabled={isDisabled} aria-label={t('privacy.record_creation.companies.label')} aria-describedby={`${id}-hint`} className="mt-1" onCheckedChange={onChange} />
        </label>
    );
}
