import type { Editor } from '@tiptap/core';
import { EditorContent, useEditor } from '@tiptap/react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { cn } from 'cn';
import type { Signature } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { CaretPanel } from '../form/CaretPanel';
import { EditorToolbar } from '../form/EditorToolbar';
import { IMAGES, useImages } from '../form/images';
import { emailTextExtensions, type VariableMenu } from './email-text-extensions';
import { SELECTION_TOOLS, TextTools } from './TextTools';

type Props = {
    label: string;
    placeholder?: string;
    value: string;
    // Goes up when `value` was changed by something else than typing here.
    round?: number;
    variables?: Record<string, string>;
    signatures?: Signature[];
    imagesUrl?: string;
    autoFocus?: boolean;
    isPlain?: boolean;
    hasLink?: boolean;
    className?: string;
    onChange: (html: string) => void;
    onUploading?: (isUploading: boolean) => void;
};

export function EmailText({ label, placeholder = '', value, round = 0, variables = {}, signatures = [], imagesUrl, autoFocus = false, isPlain, hasLink, className, onChange, onUploading }: Props) {
    const t = useStrings();
    const [menu, setMenu] = useState<VariableMenu | null>(null);
    const [active, setActive] = useState(0);
    const { editor: written, take, isUploading } = useImages(imagesUrl ?? '');
    const picker = useRef<HTMLInputElement>(null);
    const known = useRef(signatures);
    const keys = useRef<(event: KeyboardEvent) => boolean>(() => false);
    const takeImages = (files: FileList | null | undefined, position?: number) => imagesUrl !== undefined && take(files, position);

    known.current = signatures;

    const [extensions] = useState(() =>
        emailTextExtensions({
            t,
            placeholder,
            variables,
            find: (id) => known.current.find((signature) => signature.id === id),
            show: (state) => {
                setMenu(state);
                setActive(0);
            },
            onKey: (event) => keys.current(event),
        }),
    );

    const editor: Editor = useEditor({
        extensions,
        content: value,
        autofocus: autoFocus && 'start',
        onUpdate: ({ editor }) => onChange(editor.getHTML()),
        editorProps: {
            attributes: { role: 'textbox', 'aria-multiline': 'true', 'aria-label': label, class: 'ei-email-text prose prose-sm max-w-none outline-none max-sm:text-base dark:prose-invert' },
            handlePaste: (_view, event) => takeImages(event.clipboardData?.files),
            handleDrop: (view, event, _slice, isMoved) => !isMoved && takeImages(event.dataTransfer?.files, view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos),
        },
    });

    written.current = editor;

    const shown = useRef(round);

    useEffect(() => {
        if (shown.current !== round) {
            shown.current = round;
            editor.commands.setContent(value, { emitUpdate: false });
        }
    }, [editor, round, value]);

    const tellUploading = useEffectEvent((isUploading: boolean) => onUploading?.(isUploading));

    useEffect(() => tellUploading(isUploading), [isUploading]);

    const needle = menu?.query.trim().toLowerCase() ?? '';
    const found = Object.entries(variables).filter(([name, title]) => `${name} ${title}`.toLowerCase().includes(needle));

    keys.current = ({ key }) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[key];
        const variable = found[active];

        if (!menu || !variable) {
            return false;
        }

        if (step) {
            setActive((active + step + found.length) % found.length);
        } else if (key === 'Enter' || key === 'Tab') {
            menu.pick(variable[0]);
        } else {
            return false;
        }

        return true;
    };

    return (
        <div className={cn('email-composer-body flex flex-col', className)}>
            <TextTools editor={editor} isPlain={isPlain} hasLink={hasLink} variables={variables} onImage={imagesUrl === undefined ? undefined : () => picker.current?.click()} />
            {isUploading && (
                <p role="status" className="pt-2 text-xs text-gray-500 dark:text-gray-400">
                    {t('form.uploading')}
                </p>
            )}
            <EditorContent editor={editor} className="flex flex-1 flex-col py-3 in-data-inline-composer:min-h-44" />
            <EditorToolbar editor={editor} tools={isPlain ? SELECTION_TOOLS.slice(0, 3) : SELECTION_TOOLS} />
            {menu && found.length > 0 && (
                <CaretPanel near={editor.view.dom} anchor={menu.anchor} label={t('composer.actions.variable')} active={active} className="w-56">
                    {found.map(([name, title], index) => (
                        <button
                            key={name}
                            type="button"
                            role="option"
                            tabIndex={-1}
                            aria-selected={index === active}
                            className="flex h-8 w-full items-center rounded-md px-2 text-left text-sm aria-selected:bg-accent max-sm:h-11 max-sm:text-base"
                            onMouseDown={(event) => {
                                event.preventDefault();
                                menu.pick(name);
                            }}
                            onMouseMove={() => setActive(index)}
                        >
                            {title}
                        </button>
                    ))}
                </CaretPanel>
            )}
            <input
                ref={picker}
                type="file"
                accept={IMAGES}
                multiple
                hidden
                onChange={(event) => {
                    takeImages(event.target.files);
                    event.target.value = '';
                }}
            />
        </div>
    );
}
