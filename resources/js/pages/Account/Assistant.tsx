import { usePage } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Field, FieldDescription, FieldTitle } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Required } from '../../components/form/Required';
import { Section } from '../../components/settings/Section';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { tellProblem } from '../../lib/toast';
import { send } from '../../lib/send';

type WebSearch = { chosen: string; choices: { value: string; label: string }[]; isOpen: boolean; hint: string };

export default function Assistant() {
    const t = useStrings();
    const id = useId();
    const { url } = useFrame();
    const { chosen, choices, isOpen, hint } = usePage<{ webSearch: WebSearch }>().props.webSearch;
    // Shown at once, before the server has answered.
    const [picked, setPicked] = useState<string | null>(null);

    const pick = async (choice: string) => {
        setPicked(choice);
        await send('put', `${url}/account/assistant`, { web_search: choice }).catch(tellProblem);
        setPicked((current) => (current === choice ? null : current));
    };

    return (
        <AccountPage title={t('title')}>
            <Section heading={t('web_search')}>
                <Field data-disabled={!isOpen || undefined}>
                    <FieldTitle id={id}>
                        <Required>{t('question')}</Required>
                    </FieldTitle>
                    <RadioGroup aria-labelledby={id} aria-describedby={`${id}-hint`} value={picked ?? chosen} disabled={!isOpen} className="gap-0 sm:-my-2" onValueChange={(choice) => void pick(choice as string)}>
                        {choices.map(({ value, label }) => (
                            <Label key={value} className="h-10 gap-3 max-sm:h-12 max-sm:text-base">
                                <RadioGroupItem value={value} className="max-sm:size-5" />
                                {label}
                            </Label>
                        ))}
                    </RadioGroup>
                    <FieldDescription id={`${id}-hint`}>{hint}</FieldDescription>
                </Field>
            </Section>
        </AccountPage>
    );
}

Assistant.layout = accountLayout;
