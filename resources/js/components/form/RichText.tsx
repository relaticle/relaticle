import type { Editor } from '@tiptap/core';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { cn } from 'cn';
import { Refused, request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure } from '../../lib/toast';
import { CaretPanel } from './CaretPanel';
import { EditorToolbar } from './EditorToolbar';
import { richTextExtensions } from './rich-text-extensions';
import { BLOCKS, IMAGE_BLOCK, slashMenu, type SlashMenuState } from './slash-menu';
import type { ControlProps } from './types';

const IMAGES = 'image/png,image/jpeg,image/gif,image/webp';
const EMPTY = '<p></p>';

type Props = ControlProps<string | null> & { imagesUrl: string; onUploading: (change: 1 | -1) => void };

export default function RichText({ id, field, value, error, imagesUrl, onChange, onUploading }: Props) {
    const t = useStrings();
    const [menu, setMenu] = useState<SlashMenuState | null>(null);
    const [active, setActive] = useState(0);
    const [uploads, setUploads] = useState(0);
    const picker = useRef<HTMLInputElement>(null);
    const keys = useRef<(event: KeyboardEvent) => boolean>(() => false);
    const saveImages = useRef<(files: File[], position?: number) => boolean>(() => false);
    const label = (name: string) => t(`form.writing.slash_menu.items.${name}.label`);

    const extensions = useMemo(() => {
        const blocks = BLOCKS.filter((block) => field.checklists || block.name !== 'taskList').map((block) => (block.name === IMAGE_BLOCK ? { ...block, run: () => picker.current?.click() } : block));

        return [
            ...richTextExtensions(field.checklists ?? false, t),
            slashMenu({
                find: (query) => blocks.filter((block) => block.name.toLowerCase().includes(query) || label(block.name).toLowerCase().replace(/\s/g, '').includes(query)),
                show: (state) => {
                    setMenu(state);
                    setActive(0);
                },
                onKey: (event) => keys.current(event),
            }),
        ];
    }, []);

    const editor = useEditor({
        extensions,
        content: value ?? '',
        editable: !field.readOnly,
        onUpdate: ({ editor }) => {
            const html = editor.getHTML();

            onChange(html === EMPTY ? null : html);
        },
        editorProps: {
            attributes: {
                id,
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': `${id}-label`,
                class: 'prose prose-sm dark:prose-invert max-w-none flex-1 outline-none text-[0.9375rem]/[1.65] max-sm:text-base',
            },
            handlePaste: (_view, event) => saveImages.current([...(event.clipboardData?.files ?? [])]),
            handleDrop: (view, event, _slice, isMoved) => !isMoved && saveImages.current([...(event.dataTransfer?.files ?? [])], view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos),
        },
    });

    const upload = async (file: File, position?: number) => {
        const body = new FormData();

        body.append('image', file);
        setUploads((count) => count + 1);

        try {
            const { id: stored, url } = await request<{ id: string; url: string }>(imagesUrl, { method: 'POST', body });

            if (!editor.isDestroyed) {
                editor
                    .chain()
                    .focus()
                    .insertContentAt(position ?? editor.state.selection, { type: 'image', attrs: { id: stored, src: url, alt: file.name } })
                    .run();
            }
        } catch (failure) {
            if (failure instanceof Refused) {
                showToast({ status: 'danger', title: Object.values(failure.errors)[0] ?? '' });
            } else {
                tellFailure();
            }
        } finally {
            setUploads((count) => count - 1);
        }
    };

    saveImages.current = (files, position) => {
        const images = files.filter((file) => IMAGES.split(',').includes(file.type));

        images.forEach((file) => void upload(file, position));

        return images.length > 0;
    };

    keys.current = (event) => {
        if (!menu) {
            return false;
        }

        if (event.key === 'Escape') {
            event.stopPropagation();
            setMenu(null);

            return true;
        }

        const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
        const block = menu.blocks[active];

        if (step && block) {
            setActive((active + step + menu.blocks.length) % menu.blocks.length);

            return true;
        }

        if ((event.key === 'Enter' || event.key === 'Tab') && block) {
            menu.choose(block);

            return true;
        }

        return false;
    };

    const isUploading = uploads > 0;

    useEffect(() => {
        if (isUploading) {
            onUploading(1);

            return () => onUploading(-1);
        }
    }, [isUploading, onUploading]);

    const isBlank = useEditorState({ editor, selector: ({ editor }) => editor.state.doc.childCount === 1 && editor.state.doc.firstChild?.type.name === 'paragraph' && editor.state.doc.firstChild.content.size === 0 });

    return (
        <div
            data-rich-text
            className={cn('relative flex min-h-40 flex-1 flex-col rounded-xl bg-(--surface-input-bg) px-4 py-3.5', !field.document && 'border border-input', error && 'ring-1 ring-destructive')}
            aria-describedby={error && `${id}-error`}
        >
            {isBlank && <Hint />}
            <EditorContent editor={editor} className="flex flex-1 flex-col" />
            {!field.readOnly && <EditorToolbar editor={editor} />}
            {menu && <BlockMenu editor={editor} menu={menu} active={active} label={label} onActive={setActive} />}
            {isUploading && (
                <p role="status" className="pt-2 text-sm text-muted-foreground">
                    {t('form.uploading')}
                </p>
            )}
            <input
                ref={picker}
                type="file"
                accept={IMAGES}
                multiple
                hidden
                onChange={(event) => {
                    saveImages.current([...(event.target.files ?? [])]);
                    event.target.value = '';
                }}
            />
        </div>
    );
}

function Hint() {
    const t = useStrings();
    const [before, after] = t('form.writing.placeholder', { key: '\0' }).split('\0');

    return (
        <p aria-hidden="true" className="pointer-events-none absolute text-[0.9375rem]/[1.65] text-gray-400 max-sm:text-base dark:text-gray-500">
            {before}
            <kbd className="inline-flex h-5 min-w-5 items-center justify-center rounded border border-gray-200 bg-gray-50 px-1 align-baseline font-sans text-xs text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">/</kbd>
            {after}
        </p>
    );
}

type BlockMenuProps = { editor: Editor; menu: SlashMenuState; active: number; label: (name: string) => string; onActive: (index: number) => void };

function BlockMenu({ editor, menu, active, label, onActive }: BlockMenuProps) {
    const t = useStrings();

    return (
        <CaretPanel editor={editor} anchor={menu.anchor} label={t('form.tools.custom_blocks')} active={active}>
            {menu.blocks.length === 0 && <p className="px-2.5 py-3 text-center text-xs text-muted-foreground">{t('form.writing.slash_menu.no_results', { query: menu.query })}</p>}
            {menu.blocks.map((block, index) => (
                <div key={block.name}>
                    {block.group !== menu.blocks[index - 1]?.group && <p className="px-2 pt-2 pb-1 text-xs text-muted-foreground">{t(`form.writing.slash_menu.groups.${block.group}`)}</p>}
                    <button
                        type="button"
                        role="option"
                        tabIndex={-1}
                        aria-selected={index === active}
                        title={t(`form.writing.slash_menu.items.${block.name}.description`)}
                        className="flex h-8 w-full items-center gap-2.5 rounded-md px-2 text-sm aria-selected:bg-accent max-sm:h-11 max-sm:text-base"
                        onMouseDown={(event) => {
                            event.preventDefault();
                            menu.choose(block);
                        }}
                        onMouseMove={() => onActive(index)}
                    >
                        <block.icon className="size-4 shrink-0 text-muted-foreground" />
                        <span className="flex-1 truncate text-left">{label(block.name)}</span>
                        {block.shortcut && <kbd className="rounded border bg-muted px-1 font-sans text-[0.6875rem] text-muted-foreground">{block.shortcut}</kbd>}
                    </button>
                </div>
            ))}
        </CaretPanel>
    );
}
