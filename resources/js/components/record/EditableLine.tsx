import { Check, Lock, Pencil, Plus } from 'lucide-react';
import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Hint } from '@/components/ui/tooltip';
import { fieldUrl, openField, type OpenedField } from '../../lib/record-field';
import { useStrings } from '../../lib/strings';
import { tellProblem } from '../../lib/toast';
import type { Palettes } from '../table/types';
import { DetailValue, isEmpty, Line } from './Entry';
import { FieldEditor } from './FieldEditor';
import type { Detail, RecordPage } from './types';

const SAVED_FOR = 2000;

const cornerLook = 'absolute top-0.5 right-0.5';

type Props = { detail: Detail; palettes: Palettes; page: Pick<RecordPage, 'record' | 'urls'> };

// A detail the member edits where it stands: a click on the value, or its pencil, opens the editor of that field alone.
export function EditableLine({ detail, palettes, page: { record, urls } }: Props) {
    const t = useStrings();
    const row = useRef<HTMLDivElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const wasOpen = useRef(false);
    const [opened, setOpened] = useState<OpenedField | null>(null);
    const [isOpening, setIsOpening] = useState(false);
    const [isSaved, setIsSaved] = useState(false);
    const { label, icon, field } = detail;

    useEffect(() => {
        if (!isSaved) {
            return;
        }

        const timer = setTimeout(() => setIsSaved(false), SAVED_FOR);

        return () => clearTimeout(timer);
    }, [isSaved]);

    useEffect(() => {
        // A member who already went on to something else keeps the focus there.
        if (wasOpen.current && !opened && document.activeElement === document.body) {
            opener.current?.focus({ preventScroll: true });
        }

        wasOpen.current = opened !== null;
    }, [opened]);

    if (!field) {
        return (
            <Line label={label} icon={icon}>
                <div className={cn('relative', detail.isLocked && 'pr-7')}>
                    <DetailValue detail={detail} palettes={palettes} isFolded />
                    {detail.isLocked && <LockedMark />}
                </div>
            </Line>
        );
    }

    const url = fieldUrl(record.url, field);

    const open = async () => {
        if (opened || isOpening) {
            return;
        }

        setIsOpening(true);
        setIsSaved(false);

        try {
            setOpened(await openField(url));
        } catch (failure) {
            tellProblem(failure);
        } finally {
            setIsOpening(false);
        }
    };

    // A link, a button and a text the member marks keep what they do.
    const clicked = ({ target, currentTarget }: MouseEvent<HTMLDivElement>) => {
        if (target instanceof Element && currentTarget.contains(target) && !target.closest('a, button') && window.getSelection()?.isCollapsed !== false) {
            void open();
        }
    };

    const done = (hasSaved: boolean) => {
        setOpened(null);
        setIsSaved(hasSaved);
    };

    const isPrompt = isEmpty(detail);

    return (
        <Line label={label} icon={icon}>
            <div
                ref={row}
                data-editable={field}
                aria-busy={isOpening}
                className={cn('group/edit relative -mx-1.5 -my-1 min-h-7 cursor-pointer rounded-md px-1.5 py-1 tablet:-my-3 tablet:min-h-11 tablet:py-3', !opened && 'hover:bg-(--surface-row-hover-bg)')}
                onClick={clicked}
            >
                <div className={cn('pr-7', opened && 'invisible')}>
                    {isPrompt ? (
                        <button ref={opener} type="button" tabIndex={0} className="touch-target relative flex max-w-full items-center gap-1 rounded-sm text-muted-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring" onClick={() => void open()}>
                            <Plus className="size-4 shrink-0" />
                            <span className="truncate">{t('record.inline_edit.add', { field: label })}</span>
                        </button>
                    ) : (
                        <DetailValue detail={detail} palettes={palettes} isFolded />
                    )}
                </div>
                {!opened && isSaved && <Check aria-hidden="true" className={cn(cornerLook, 'm-1 size-4 text-success-600 dark:text-success-400')} />}
                {!opened && !isPrompt && (
                    <Button
                        ref={opener}
                        variant="ghost"
                        size="icon-xs"
                        aria-label={t('record.inline_edit.edit', { field: label })}
                        className={cn(cornerLook, 'touch-target text-muted-foreground opacity-0 group-hover/edit:opacity-100 focus-visible:opacity-100 tablet:top-2.5 tablet:opacity-100', isSaved && 'opacity-0! focus-visible:opacity-0!')}
                        onClick={() => void open()}
                    >
                        <Pencil />
                    </Button>
                )}
                <span role="status" className="sr-only">
                    {isSaved && t('record.inline_edit.saved')}
                </span>
                {opened && (
                    <FieldEditor
                        opened={opened}
                        url={url}
                        urls={{ options: `${urls.list}/options`, conflicts: `${urls.list}/conflicts`, images: `${urls.list}/images` }}
                        record={record.id}
                        anchor={row}
                        onDone={done}
                    />
                )}
            </div>
        </Line>
    );
}

function LockedMark() {
    const t = useStrings();
    const reason = t('record.inline_edit.read_only');

    return (
        <Hint text={reason}>
            <Button variant="ghost" size="icon-xs" aria-label={reason} className="touch-target absolute -top-0.5 right-0.5 text-muted-foreground">
                <Lock />
            </Button>
        </Hint>
    );
}
