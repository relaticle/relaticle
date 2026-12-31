import { ChevronLeft, Info, X } from 'lucide-react';
import { Suspense, useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Popover, PopoverContent, PopoverTitle } from '@/components/ui/popover';
import { Refused, request } from '../../lib/http';
import { part } from '../../lib/part';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { Choice } from '../form/Choice';
import { holdsVariable } from './prompt-text';
import type { Setting, Settings } from './types';

const PROMPT = 'autofill-prompt';
const PromptEditor = part(() => import('./PromptEditor'));

type Props = { url: string; header: HTMLElement; onSaved: () => void; onBack: () => void; onClose: () => void };

export function AutofillSettings({ url, header, onSaved, onBack, onClose }: Props) {
    const t = useStrings();
    const [settings, setSettings] = useState<Settings | null>(null);
    const latestClose = useRef(onClose);

    latestClose.current = onClose;

    useEffect(() => {
        const load = new AbortController();

        request<Settings>(url, { signal: load.signal }).then(setSettings, () => {
            if (!load.signal.aborted) {
                tellFailure();
                latestClose.current();
            }
        });

        return () => load.abort();
    }, [url]);

    return (
        settings && (
            <Popover open onOpenChange={(open) => !open && onClose()}>
                <PopoverContent
                    anchor={header}
                    align="start"
                    className="w-88 gap-0 p-0"
                    initialFocus={() => document.querySelector<HTMLElement>('[data-autofill-settings] [data-slot=select-trigger]')}
                    finalFocus={() => header.querySelector<HTMLElement>('[data-column-menu-trigger]')}
                >
                    <div className="flex h-10 shrink-0 items-center gap-1 border-b px-1.5 max-sm:h-12">
                        <Button variant="ghost" size="icon-sm" aria-label={t('autofill.variable.back')} className="text-muted-foreground max-sm:size-11" onClick={onBack}>
                            <ChevronLeft />
                        </Button>
                        <PopoverTitle className="flex-1 max-sm:text-base">{t('autofill.settings')}</PopoverTitle>
                        <Button variant="ghost" size="icon" aria-label={t('ui.close')} className="text-muted-foreground max-sm:size-11 sm:hidden" onClick={onClose}>
                            <X />
                        </Button>
                    </div>
                    <Fields url={url} settings={settings} onSaved={onSaved} onClose={onClose} />
                </PopoverContent>
            </Popover>
        )
    );
}

function Fields({ url, settings: { setting, types, variables, limits }, onSaved, onClose }: { url: string; settings: Settings } & Pick<Props, 'onSaved' | 'onClose'>) {
    const t = useStrings();
    const [draft, setDraft] = useState<Setting>({ confidence: true, new_options: false, ...setting });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const type = types.find(({ value }) => value === draft.type) ?? types[0];
    const prompt = draft.prompt ?? '';
    const readsEveryAttribute = draft.every_attribute === true && !holdsVariable(prompt);
    const change = (changed: Setting) => setDraft({ ...draft, ...changed });

    const save = async () => {
        if (busy) {
            return;
        }

        setBusy(true);

        try {
            const toast = await request<Toast>(url, {
                method: 'PUT',
                body: { type: type?.value, prompt, confidence: draft.confidence, new_options: draft.new_options, ...(readsEveryAttribute && { every_attribute: true }) },
            });

            showToast(toast);
            onSaved();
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

    const submit = (event: FormEvent) => {
        event.preventDefault();
        void save();
    };

    const saveOnShortcut = (event: KeyboardEvent) => {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            void save();
        }
    };

    return (
        <form data-autofill-settings className="flex min-h-0 flex-col" onSubmit={submit} onKeyDownCapture={saveOnShortcut}>
            <div className="flex flex-col gap-4 overflow-y-auto p-3 max-sm:p-4">
                <Choice label={t('autofill.type')} value={type?.value ?? null} error={errors.type} choices={types} onChange={(value) => change({ type: value as Setting['type'] })} />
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
                                value={prompt}
                                variables={variables}
                                limits={limits}
                                placeholder={type.placeholder}
                                invalid={errors.prompt !== undefined}
                                describedBy={`${PROMPT}-note`}
                                onChange={(value) => setDraft((current) => ({ ...current, prompt: value }))}
                            />
                        </Suspense>
                        {errors.prompt ? <FieldError id={`${PROMPT}-note`}>{errors.prompt}</FieldError> : readsEveryAttribute && <FieldDescription id={`${PROMPT}-note`}>{t('autofill.reads_every_attribute')}</FieldDescription>}
                    </Field>
                )}
                {type?.value === 'web_agent' && <Tick label={t('autofill.show_confidence')} checked={draft.confidence === true} onChange={(confidence) => change({ confidence })} />}
                {type?.value === 'classify' && <Tick label={t('autofill.new_options')} checked={draft.new_options === true} onChange={(new_options) => change({ new_options })} />}
            </div>
            <div className="flex shrink-0 justify-end gap-2 border-t p-2 max-sm:p-4">
                <Button variant="outline" size="sm" className="max-sm:h-11 max-sm:flex-1 max-sm:text-base" onClick={onClose}>
                    {t('ui.cancel')}
                </Button>
                <Button type="submit" size="sm" disabled={busy} focusableWhenDisabled className="max-sm:h-11 max-sm:flex-1 max-sm:text-base">
                    {t('ui.save')}
                </Button>
            </div>
        </form>
    );
}

const Tick = ({ label, checked, onChange }: { label: string; checked: boolean; onChange: (checked: boolean) => void }) => (
    <label className="flex items-center gap-2 text-sm max-sm:min-h-11 max-sm:text-base">
        <Checkbox checked={checked} onCheckedChange={onChange} />
        {label}
    </label>
);
