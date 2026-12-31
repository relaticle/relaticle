import { useEffect, useEffectEvent, useRef, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { SheetClose, SheetFooter } from '@/components/ui/sheet';
import { useFrame } from '../../../lib/frame';
import { request } from '../../../lib/http';
import { useStrings } from '../../../lib/strings';
import { fieldErrors, showToast, tellFailure, tellProblem, type Toast } from '../../../lib/toast';
import { EmailStrings } from '../../composer/EmailStrings';
import { templateBody, TemplateFields, type Template } from '../../composer/TemplateFields';
import { fieldsLook, footerButton, footerLook, FormSheet } from '../../form/FormSheet';
import type { EmailLists } from './useEmailLists';

type Saved = Template & { canShare: boolean };
type Props = { id: string | null; isOpen: boolean; lists: EmailLists; onClose: () => void };

const EMPTY: Saved = { name: '', subject: '', text: '', isShared: false, canShare: true };

// A template on its own, away from an email.
export default function TemplateSheet({ id, isOpen, lists, onClose }: Props) {
    const t = useStrings();
    const url = `${useFrame().url}/composer/templates`;
    const [loaded, setLoaded] = useState(id === null ? EMPTY : null);
    const [round, setRound] = useState(0);
    const isEdited = useRef(false);
    const opening = useRef(0);

    // A slow save belongs to the opening it was started in.
    useEffect(() => () => void opening.current++, [isOpen, id]);

    const onFailed = useEffectEvent(() => {
        onClose();
        tellFailure();
    });

    // Somebody else may have changed the template since it was opened here last.
    useEffect(() => {
        if (!isOpen) {
            return;
        }

        isEdited.current = false;

        if (id === null) {
            setRound((count) => count + 1);

            return;
        }

        const load = new AbortController();

        setLoaded(null);
        request<Saved>(`${url}/${id}`, { signal: load.signal })
            .then(setLoaded)
            .catch(() => load.signal.aborted || onFailed());

        return () => load.abort();
    }, [isOpen, id, url]);

    const save = async (template: Template, startsAnother: boolean) => {
        const body = templateBody(template);
        const asked = opening.current;

        try {
            if (id === null) {
                showToast((await request<{ notice: Toast }>(url, { method: 'POST', body })).notice);
            } else {
                showToast(await request<Toast>(`${url}/${id}`, { method: 'PUT', body }));
            }

            lists.refresh();
        } catch (failure) {
            if (asked === opening.current) {
                throw failure;
            }

            tellProblem(failure);
        }

        if (asked !== opening.current) {
            return;
        }

        isEdited.current = false;

        if (startsAnother) {
            setRound((count) => count + 1);
        } else {
            onClose();
        }
    };

    return (
        <FormSheet isOpen={isOpen} heading={t(id === null ? 'template.actions.create.label' : 'template.actions.edit.label')} isEdited={isEdited} onClose={onClose}>
            {loaded && <TemplateForm key={round} saved={loaded} isNew={id === null} lists={lists} onEdit={() => (isEdited.current = true)} onSave={save} />}
        </FormSheet>
    );
}

type FormProps = { saved: Saved; isNew: boolean; lists: EmailLists; onEdit: () => void; onSave: (template: Template, startsAnother: boolean) => Promise<void> };

function TemplateForm({ saved, isNew, lists: { page }, onEdit, onSave }: FormProps) {
    const t = useStrings();
    const [template, setTemplate] = useState<Template>(saved);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const form = useRef<HTMLFormElement>(null);

    useEffect(() => form.current?.querySelector('input')?.select(), []);
    useEffect(() => form.current?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus(), [errors]);

    const save = async (startsAnother: boolean) => {
        setBusy(true);

        try {
            await onSave(template, startsAnother);
        } catch (failure) {
            setErrors(fieldErrors(failure, ['name', 'subject', 'body_html']));
        }

        setBusy(false);
    };

    // The link form of the text tools passes its events up to this one.
    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (event.target === form.current && !busy) {
            void save(false);
        }
    };

    return (
        <form ref={form} className="flex min-h-0 flex-1 flex-col" onSubmit={submit}>
            <div className={fieldsLook}>
                <EmailStrings client={{ form: page.strings.form }}>
                    <TemplateFields
                        template={template}
                        variables={page.variables}
                        errors={errors}
                        canShare={saved.canShare}
                        onChange={(changed) => {
                            onEdit();
                            setTemplate((current) => ({ ...current, ...changed }));
                        }}
                    />
                </EmailStrings>
            </div>
            <SheetFooter className={footerLook}>
                <SheetClose render={<Button variant="outline" className="max-sm:hidden" />}>{t('ui.cancel')}</SheetClose>
                {isNew && (
                    <Button variant="outline" disabled={busy} focusableWhenDisabled className={footerButton} onClick={() => form.current?.reportValidity() && void save(true)}>
                        {t('ui.create_another')}
                    </Button>
                )}
                <Button type="submit" disabled={busy} focusableWhenDisabled className={`${footerButton} max-sm:flex-1`}>
                    {t(isNew ? 'ui.create' : 'ui.save')}
                </Button>
            </SheetFooter>
        </form>
    );
}
