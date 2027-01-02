import { useEffect, useEffectEvent, useId, useRef, useState, type FocusEvent, type KeyboardEvent, type RefObject } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Popover, PopoverContent } from '@/components/ui/popover';
import { errorOf, Refused, Told } from '../../lib/http';
import { answerOf, saveField, type OpenedField } from '../../lib/record-field';
import { useStrings } from '../../lib/strings';
import { tellProblem } from '../../lib/toast';
import { Boundary } from '../Boundary';
import { Dialog } from '../Dialog';
import { FormControl } from '../form/Control';
import type { FormField, PhoneNumber } from '../form/types';

const PICKED = ['select', 'status', 'members', 'multi-select', 'records', 'record', 'relationship', 'date'];
const SWITCHED = ['toggle', 'checkbox'];
const TYPED = ['text', 'number', 'currency'];
const ADDRESSES = ['email', 'phone', 'link', 'domain'];

// Nothing more can follow the choice, so it saves at once.
const takesOne = ({ type, multiple }: FormField) => [...SWITCHED, 'toggle-buttons'].includes(type) || (PICKED.includes(type) && type !== 'multi-select' && !multiple);

const surfaceOf = ({ type }: FormField) => {
    if (type === 'rich-editor') {
        return 'window';
    }

    return [...PICKED, ...SWITCHED, ...TYPED].includes(type) ? 'row' : 'box';
};

const isFilled = (row: string | PhoneNumber) => (typeof row === 'string' ? row : row.number) !== '';

// A line left blank and a number typed again are no change.
const plain = (value: unknown) => JSON.stringify(Array.isArray(value) ? value.filter(isFilled) : typeof value === 'number' ? String(value) : value || null);

const rowLook = 'pointer-fine:**:data-[slot=combobox-trigger]:min-h-7 pointer-fine:**:data-[slot=combobox-trigger]:py-0 pointer-fine:**:data-[slot=input]:h-7 pointer-fine:**:data-[slot=input-group]:h-7 pointer-fine:**:data-[slot=popover-trigger]:h-7';

const CONTROLS = '[role=switch], [role=checkbox], [role=radio], input, textarea, button';

type Props = {
    opened: OpenedField;
    url: string;
    urls: { options: string; conflicts: string; images: string };
    record: string;
    anchor: RefObject<HTMLElement | null>;
    onDone: (isSaved: boolean) => void;
};

// The editor of one field, over the value it changes. Leaving it saves, and Escape gives the change up.
export function FieldEditor({ opened, url, urls, record, anchor, onDone }: Props) {
    const { field, countries } = opened;
    const t = useStrings();
    const id = useId();
    const box = useRef<HTMLDivElement>(null);
    const latest = useRef({ value: opened.value, confirmed: [] as string[] });
    const isOver = useRef(false);
    const [value, setValue] = useState(opened.value);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [isFailed, setIsFailed] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [uploads, setUploads] = useState(0);
    const surface = surfaceOf(field);
    const isInTrouble = isFailed || Object.keys(errors).length > 0;

    const close = (isSaved = false) => {
        isOver.current = true;
        onDone(isSaved);
    };

    const save = async () => {
        if (isOver.current) {
            return;
        }

        const { value: answer, confirmed } = latest.current;

        if (plain(answer) === plain(opened.value)) {
            close();

            return;
        }

        isOver.current = true;
        setIsSaving(true);
        setIsFailed(false);
        setErrors({});

        try {
            close((await saveField(url, answerOf(field, answer, confirmed), opened.seen)) !== null);
        } catch (failure) {
            isOver.current = false;
            setIsSaving(false);

            if (failure instanceof Refused && errorOf(failure.errors, field.name)) {
                setErrors(failure.errors);
            } else if (failure instanceof Refused) {
                tellProblem(failure);
            } else if (!(failure instanceof Told)) {
                setIsFailed(true);
            }
        }
    };

    const leave = () => {
        // A tag still being typed joins the others once its field loses the focus.
        if (document.activeElement instanceof HTMLElement && box.current?.contains(document.activeElement)) {
            document.activeElement.blur();
        }

        void save();
    };

    const change = (next: unknown) => {
        latest.current.value = next;
        setValue(next);

        if (takesOne(field)) {
            void save();
        }
    };

    const firstControl = () => box.current?.querySelector<HTMLElement>(CONTROLS) ?? null;

    const start = useEffectEvent(() => {
        // A list opens by itself and takes the focus.
        if (surface !== 'row' || PICKED.includes(field.type)) {
            return;
        }

        const control = firstControl();

        control?.focus();

        if (control instanceof HTMLInputElement) {
            control.select();
        }
    });

    useEffect(() => start(), []);

    useEffect(() => {
        if (isInTrouble && (document.activeElement === document.body || document.activeElement === null)) {
            box.current?.querySelector<HTMLElement>(CONTROLS)?.focus();
        }
    }, [isInTrouble, errors]);

    const pressed = (event: KeyboardEvent<HTMLDivElement>) => {
        // React also passes on what happens in a list that the control opened elsewhere on the page.
        if (!event.currentTarget.contains(event.target as Node)) {
            return;
        }

        if (event.key === 'Escape' && surface === 'row' && !event.defaultPrevented) {
            event.preventDefault();
            close();
        }

        const isSaved = event.metaKey || event.ctrlKey || (!event.defaultPrevented && event.target instanceof HTMLInputElement);

        if (event.key === 'Enter' && isSaved && !event.nativeEvent.isComposing) {
            event.preventDefault();
            leave();
        }
    };

    const left = ({ currentTarget, target, relatedTarget }: FocusEvent<HTMLDivElement>) => {
        const isInside = relatedTarget instanceof Element && (currentTarget.contains(relatedTarget) || relatedTarget.closest('[data-slot$=-content]'));

        // An open list tells by itself when it closes. Another window of the computer may take the focus for a moment.
        if (!isInside && currentTarget.contains(target) && document.hasFocus() && (!PICKED.includes(field.type) || isInTrouble)) {
            leave();
        }
    };

    const control = (
        <>
            <FormControl
                id={id}
                field={field}
                value={value}
                errors={errors}
                isLabelHidden
                context={{
                    urls,
                    record,
                    countries,
                    onConfirm: (confirmed) => latest.current.confirmed.push(confirmed),
                    onUploading: (by) => setUploads((count) => count + by),
                }}
                onChange={change}
                onShut={surface === 'row' ? (isCancelled) => (isCancelled ? close() : leave()) : undefined}
            />
            {isFailed && (
                <p role="alert" className="mt-1.5 flex items-center justify-between gap-2 text-sm text-destructive">
                    {t('record.inline_edit.failed')}
                    <Button variant="outline" size="xs" onClick={leave}>
                        {t('record.inline_edit.retry')}
                    </Button>
                </p>
            )}
        </>
    );

    if (surface === 'window') {
        return (
            <Boundary isWindow>
                <Dialog heading={field.label} submit={t('record.inline_edit.save')} isPinned width="3xl" busy={isSaving || uploads > 0} onSubmit={() => void save()} onClose={() => close()}>
                    {control}
                </Dialog>
            </Boundary>
        );
    }

    if (surface === 'box') {
        const isUnderRow = ADDRESSES.includes(field.type) && (field.max ?? 1) === 1;

        return (
            <Popover
                open
                onOpenChange={(_isOpen, { reason }) => {
                    if (reason === 'escape-key') {
                        close();
                    } else {
                        // The box hears of a lost focus before the tag field does, which still has a tag to add.
                        setTimeout(leave);
                    }
                }}
            >
                <PopoverContent
                    anchor={anchor}
                    align="start"
                    sideOffset={isUnderRow ? 4 : ({ anchor: row }) => -row.height}
                    aria-label={t('record.inline_edit.edit', { field: field.label })}
                    initialFocus={firstControl}
                    finalFocus={false}
                    className="w-(--anchor-width) min-w-64"
                >
                    <div ref={box} aria-busy={isSaving} className={cn(isSaving && 'pointer-events-none opacity-60')} onKeyDown={pressed}>
                        {control}
                    </div>
                </PopoverContent>
            </Popover>
        );
    }

    return (
        <div ref={box} aria-busy={isSaving} className={cn('absolute inset-x-0 top-0 z-10 rounded-lg bg-background', rowLook, isSaving && 'pointer-events-none opacity-60', SWITCHED.includes(field.type) && 'px-1.5 py-1')} onKeyDown={pressed} onBlur={left}>
            {control}
        </div>
    );
}
