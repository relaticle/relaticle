import { X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { cn } from 'cn';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Sheet, SheetClose, SheetContent, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Refused, request } from '../../lib/http';
import { FORM_REQUESTED, type Card, type FormEntity, type FormRequest } from '../../lib/record-form';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { FormControl } from './Control';
import type { FormField, FormOption, FormValues, RecordFormData } from './types';

const ATTRIBUTE = 'custom_attributes.';
const footerButton = 'max-sm:h-12 max-sm:rounded-xl max-sm:text-base';

// A record made on a board goes to the column whose plus was pressed, or else to the one the form names.
const isAsked = (card: Card | undefined, field: FormField) => !(card?.isFixed && field.name === ATTRIBUTE + card.field);

const isErrorOf = (field: FormField, name: string) => name === field.name || name.startsWith(`${field.name}.`);

// Forms of a record: `openForm()` opens one from anywhere on the page.
export function RecordForm({ url, onSaved, onClose }: { url: string; onSaved: () => void; onClose?: () => void }) {
    const [asked, setAsked] = useState<FormRequest | null>(null);

    useWindowEvent<FormRequest>(FORM_REQUESTED, setAsked);

    const close = () => {
        setAsked(null);
        onClose?.();
    };

    return <FormSheet asked={asked} url={url} onSaved={onSaved} onClose={close} />;
}

type SheetProps = {
    asked: FormRequest | null;
    url: string;
    // Opened from a field of another form, which takes the one record made here.
    isNested?: boolean;
    onSaved: (record: FormOption) => void;
    onClose: () => void;
};

function FormSheet({ asked, url, isNested = false, onSaved, onClose }: SheetProps) {
    const t = useStrings();
    const [loaded, setLoaded] = useState<{ asked: FormRequest; data: RecordFormData } | null>(null);
    const [isLeaving, setIsLeaving] = useState(false);
    const [round, setRound] = useState(0);
    const isEdited = useRef(false);
    // The form stays drawn while its sheet slides away.
    const opened = asked === null || loaded?.asked === asked ? loaded : null;

    useEffect(() => {
        if (asked === null) {
            return;
        }

        const load = new AbortController();

        isEdited.current = false;
        request<RecordFormData>(addressOf(url, asked), { signal: load.signal })
            .then((data) => setLoaded({ asked, data }))
            .catch(() => {
                if (!load.signal.aborted) {
                    onClose();
                    tellFailure();
                }
            });

        return () => load.abort();
    }, [asked]);

    const close = () => {
        setIsLeaving(false);
        onClose();
    };
    const leave = () => (isPhone() && isEdited.current ? setIsLeaving(true) : close());

    const saved = (record: FormOption, startsAnother: boolean) => {
        isEdited.current = false;
        showToast({ status: 'success', title: opened?.data.text.saved ?? '' });
        onSaved(record);

        if (startsAnother) {
            setRound((count) => count + 1);
        } else {
            close();
        }
    };

    return (
        <Sheet open={asked !== null} onOpenChange={(open) => !open && leave()}>
            <SheetContent
                showCloseButton={false}
                aria-busy={opened === null}
                className={cn('gap-0 data-[side=right]:max-sm:border-l-0 max-sm:top-(--visible-top,0px)! max-sm:bottom-(--keyboard-height,0px)! max-sm:h-auto! data-[side=right]:w-full', isNested ? 'data-[side=right]:sm:max-w-lg' : 'data-[side=right]:sm:max-w-4xl')}
            >
                <SheetHeader className="h-12 flex-row items-center justify-between border-b py-0 pr-2 sm:px-6 sm:pr-4">
                    <SheetTitle className="truncate text-sm font-semibold max-sm:text-base">{opened?.data.text.heading}</SheetTitle>
                    <SheetClose render={<Button variant="ghost" size="icon" tabIndex={-1} aria-label={t('ui.close')} className="text-muted-foreground max-sm:size-11" />}>
                        <X className="size-5" />
                    </SheetClose>
                </SheetHeader>
                {opened ? (
                    <Fields key={round} data={opened.data} asked={opened.asked} url={url} isNested={isNested} onEdit={() => (isEdited.current = true)} onSaved={saved} />
                ) : (
                    <div aria-hidden="true" className="flex flex-col gap-6 px-4 py-5 sm:px-6">
                        {[0, 1, 2, 3].map((row) => (
                            <div key={row} className="flex animate-pulse flex-col gap-2">
                                <div className="h-4 w-24 rounded bg-muted" />
                                <div className="h-9 rounded-lg bg-muted max-sm:h-12" />
                            </div>
                        ))}
                    </div>
                )}
                <AlertDialog open={isLeaving} onOpenChange={setIsLeaving}>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>{t('form.discard_title')}</AlertDialogTitle>
                            <AlertDialogDescription>{t('form.discard_body')}</AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel className={footerButton}>{t('form.discard_keep')}</AlertDialogCancel>
                            <AlertDialogAction variant="destructive" className={footerButton} onClick={close}>
                                {t('form.discard')}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </SheetContent>
        </Sheet>
    );
}

const addressOf = (url: string, { entity, record }: FormRequest) => `${url}/forms/${entity}${record ? `/${record}` : ''}`;

type FieldsProps = { data: RecordFormData; asked: FormRequest; url: string; isNested: boolean; onEdit: () => void; onSaved: (record: FormOption, startsAnother: boolean) => void };
type Creating = { asked: FormRequest | null; take: (record: FormOption) => void };

function Fields({ data, asked, url, isNested, onEdit, onSaved }: FieldsProps) {
    const t = useStrings();
    const { text, originals, countries } = data;
    const { card } = asked;
    const fields = data.fields.filter((field) => isAsked(card, field));
    const [values, setValues] = useState<FormValues>(() => ({ ...Object.fromEntries(fields.map(({ name }) => [name, valueOf(data, name)])), ...(card && !card.isFixed && card.column && { [ATTRIBUTE + card.field]: card.column }) }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [confirmed, setConfirmed] = useState<string[]>([]);
    const [uploads, setUploads] = useState(0);
    const [isSaving, setIsSaving] = useState(false);
    const [creating, setCreating] = useState<Creating | null>(null);
    const form = useRef<HTMLFormElement>(null);
    const isBusy = isSaving || uploads > 0;

    useEffect(() => {
        const first = form.current?.querySelector<HTMLElement>('input, button, textarea');

        first?.focus();

        if (first instanceof HTMLInputElement) {
            first.select();
        }
    }, []);

    useEffect(() => form.current?.querySelector<HTMLElement>('[aria-invalid=true]')?.focus(), [errors]);

    const context = {
        urls: { options: `${url}/options`, conflicts: `${url}/conflicts`, images: `${url}/images` },
        record: asked.record,
        countries,
        onConfirm: (id: string) => setConfirmed((ids) => [...ids, id]),
        onCreate: (entity: FormEntity, take: Creating['take']) => setCreating({ asked: { entity }, take }),
        onUploading: useCallback((change: 1 | -1) => setUploads((count) => count + change), []),
    };

    const save = async (startsAnother: boolean) => {
        setIsSaving(true);

        try {
            const record = await request<FormOption>(card ? `${url}/board/cards` : addressOf(url, asked), {
                method: asked.record ? 'PUT' : 'POST',
                body: { ...answers(fields, values, confirmed), ...(card && { view: card.view, column: card.isFixed ? card.column : null }), ...(asked.record ? { originals } : { owner: asked.owner && { entity: asked.owner.entity, id: asked.owner.id } }) },
            });
            onSaved(record, startsAnother);
        } catch (failure) {
            if (failure instanceof Refused) {
                const homeless = Object.entries(failure.errors).find(([name]) => !fields.some((field) => isErrorOf(field, name)));

                setErrors(failure.errors);

                if (homeless) {
                    showToast({ status: 'danger', title: homeless[1] });
                }
            } else {
                tellFailure();
            }
        } finally {
            setIsSaving(false);
        }
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        // The pickers draw in a layer of their own, yet React passes their events up to this form.
        if (event.target === form.current && !isBusy) {
            void save(false);
        }
    };

    const control = (field: FormField) => (
        <FormControl
            key={field.name}
            id={`${isNested ? 'nested-' : ''}field-${field.name.replace('.', '-')}`}
            field={field}
            value={values[field.name]}
            errors={errors}
            context={context}
            onChange={(value) => {
                onEdit();
                setValues((current) => ({ ...current, [field.name]: value }));
            }}
        />
    );
    const last = fields.at(-1);
    const writing = last?.document ? last : undefined;

    return (
        <form ref={form} className="flex min-h-0 flex-1 flex-col" onSubmit={submit}>
            <div className="flex min-h-0 flex-1 scroll-py-6 flex-col gap-5 overflow-y-auto overscroll-contain px-4 py-5 sm:px-6">
                <div className="grid gap-x-6 gap-y-5 sm:grid-cols-6">{fields.filter((field) => field !== writing).map(control)}</div>
                {writing && control(writing)}
            </div>
            <SheetFooter className="mt-0 flex-row justify-end border-t py-4 max-sm:pt-3 max-sm:pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-6">
                <SheetClose render={<Button variant="outline" className={text.submit ? 'max-sm:hidden' : `${footerButton} max-sm:flex-1`} />}>{t(text.submit ? 'ui.cancel' : 'ui.close')}</SheetClose>
                {text.submitAnother && !isNested && (
                    <Button variant="outline" disabled={isBusy} focusableWhenDisabled className={footerButton} onClick={() => form.current?.reportValidity() && void save(true)}>
                        {text.submitAnother}
                    </Button>
                )}
                {text.submit && (
                    <Button type="submit" disabled={isBusy} focusableWhenDisabled className={`${footerButton} max-sm:flex-1`}>
                        {text.submit}
                    </Button>
                )}
            </SheetFooter>
            {creating && <FormSheet asked={creating.asked} url={url} isNested onSaved={creating.take} onClose={() => setCreating({ ...creating, asked: null })} />}
        </form>
    );
}

const valueOf = ({ values }: RecordFormData, name: string) => (name.startsWith(ATTRIBUTE) ? values.custom_attributes[name.slice(ATTRIBUTE.length)] : values[name]);

function answers(fields: FormField[], values: FormValues, confirmed: string[]) {
    const attributes: FormValues = {};
    const answer: FormValues = { custom_attributes: attributes };

    fields
        .filter((field) => !field.readOnly)
        .forEach(({ name, asksBeforeMoving }) => {
            const value = values[name] ?? null;
            const moved = asksBeforeMoving && Array.isArray(value) ? confirmed.filter((id) => value.includes(id)) : [];
            const sent = moved.length > 0 ? { ids: value, confirmed: moved } : value;

            if (name.startsWith(ATTRIBUTE)) {
                attributes[name.slice(ATTRIBUTE.length)] = sent;
            } else {
                answer[name] = sent;
            }
        });

    return answer;
}
