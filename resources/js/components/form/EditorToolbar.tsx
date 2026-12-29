import type { Editor } from '@tiptap/core';
import { useEditorState } from '@tiptap/react';
import { BubbleMenu } from '@tiptap/react/menus';
import {
    BetweenHorizontalEnd,
    BetweenHorizontalStart,
    BetweenVerticalEnd,
    BetweenVerticalStart,
    Bold,
    Code,
    Columns2,
    Highlighter,
    Italic,
    Link,
    PanelTop,
    Rows2,
    Square,
    Strikethrough,
    TableCellsMerge,
    TableCellsSplit,
    Trash2,
    Underline,
    type LucideIcon,
} from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useStrings } from '../../lib/strings';
import { BLOCKS } from './slash-menu';

export type Tool = { name: string; label: string; icon: LucideIcon; run: (editor: Editor) => void; isActive?: (editor: Editor) => boolean };

const STYLES = ['paragraph', 'h1', 'h2', 'h3'];

export const MARKS: Tool[] = [
    { name: 'bold', label: 'bold', icon: Bold, run: (editor) => editor.chain().focus().toggleBold().run() },
    { name: 'italic', label: 'italic', icon: Italic, run: (editor) => editor.chain().focus().toggleItalic().run() },
    { name: 'underline', label: 'underline', icon: Underline, run: (editor) => editor.chain().focus().toggleUnderline().run() },
    { name: 'strike', label: 'strike', icon: Strikethrough, run: (editor) => editor.chain().focus().toggleStrike().run() },
    { name: 'code', label: 'code', icon: Code, run: (editor) => editor.chain().focus().toggleCode().run() },
    { name: 'highlight', label: 'highlight', icon: Highlighter, run: (editor) => editor.chain().focus().toggleHighlight().run() },
];

const TABLE_TOOLS: Tool[] = [
    { name: 'columnBefore', label: 'table_add_column_before', icon: BetweenVerticalEnd, run: (editor) => editor.chain().focus().addColumnBefore().run() },
    { name: 'columnAfter', label: 'table_add_column_after', icon: BetweenVerticalStart, run: (editor) => editor.chain().focus().addColumnAfter().run() },
    { name: 'deleteColumn', label: 'table_delete_column', icon: Columns2, run: (editor) => editor.chain().focus().deleteColumn().run() },
    { name: 'rowBefore', label: 'table_add_row_before', icon: BetweenHorizontalEnd, run: (editor) => editor.chain().focus().addRowBefore().run() },
    { name: 'rowAfter', label: 'table_add_row_after', icon: BetweenHorizontalStart, run: (editor) => editor.chain().focus().addRowAfter().run() },
    { name: 'deleteRow', label: 'table_delete_row', icon: Rows2, run: (editor) => editor.chain().focus().deleteRow().run() },
    { name: 'merge', label: 'table_merge_cells', icon: TableCellsMerge, run: (editor) => editor.chain().focus().mergeCells().run() },
    { name: 'split', label: 'table_split_cell', icon: TableCellsSplit, run: (editor) => editor.chain().focus().splitCell().run() },
    { name: 'headerRow', label: 'table_toggle_header_row', icon: PanelTop, run: (editor) => editor.chain().focus().toggleHeaderRow().run() },
    { name: 'headerCell', label: 'table_toggle_header_cell', icon: Square, run: (editor) => editor.chain().focus().toggleHeaderCell().run() },
    { name: 'deleteTable', label: 'table_delete', icon: Trash2, run: (editor) => editor.chain().focus().deleteTable().run() },
];

const hasTextTools = (editor: Editor) => {
    const { from, to, empty } = editor.state.selection;

    return !empty && !editor.isActive('codeBlock') && editor.state.doc.textBetween(from, to).trim() !== '';
};

const styleOf = (editor: Editor) => STYLES.find((style) => editor.isActive('heading', { level: Number(style[1]) })) ?? 'paragraph';

// The tools over a selection. A text that brings its own tools gets those and a link, and no headings or tables.
export function EditorToolbar({ editor, tools }: { editor: Editor; tools?: Tool[] }) {
    const t = useStrings();
    const [isLinking, setIsLinking] = useState(false);
    const state = useEditorState({
        editor,
        selector: ({ editor }) => ({
            hasText: hasTextTools(editor),
            isInTable: !tools && editor.isActive('table'),
            style: styleOf(editor),
            active: [...(tools ?? MARKS).map((mark) => mark.name), 'link'].filter((name) => editor.isActive(name)),
        }),
    });
    const tool = ({ name, label, icon: Icon, run }: Tool) => (
        <Button key={name} variant="ghost" size="icon-sm" title={t(`form.tools.${label}`)} aria-label={t(`form.tools.${label}`)} aria-pressed={state.active.includes(name)} className="aria-pressed:bg-muted max-sm:size-11" onClick={() => run(editor)}>
            <Icon />
        </Button>
    );

    return (
        <BubbleMenu
            editor={editor}
            options={{ placement: 'top', offset: 8, onHide: () => setIsLinking(false) }}
            shouldShow={({ editor, element }) => (editor.isFocused || element.contains(document.activeElement)) && (hasTextTools(editor) || (!tools && editor.isActive('table')))}
            role="toolbar"
            aria-label={t(tools ? 'composer.actions.formatting' : 'form.writing.selection_toolbar.text_style')}
            className="z-40 flex max-w-[calc(100vw-2rem)] items-center gap-0.5 overflow-x-auto rounded-lg bg-popover p-1 text-popover-foreground shadow-md ring-1 ring-foreground/10"
        >
            {isLinking ? (
                <LinkEditor editor={editor} onDone={() => setIsLinking(false)} />
            ) : (
                <>
                    {state.hasText && (
                        <>
                            {!tools && (
                                <select
                                    aria-label={t('form.writing.selection_toolbar.text_style')}
                                    value={state.style}
                                    className="h-7 rounded-md bg-transparent px-1.5 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:h-11 max-sm:text-base"
                                    onChange={(event) => {
                                        if (event.target.value !== state.style) {
                                            BLOCKS.find((block) => block.name === event.target.value)?.run?.(editor);
                                        }
                                    }}
                                >
                                    {STYLES.map((style) => (
                                        <option key={style} value={style}>
                                            {t(`form.writing.slash_menu.items.${style}.label`)}
                                        </option>
                                    ))}
                                </select>
                            )}
                            {(tools ?? MARKS).map(tool)}
                            {tool({ name: 'link', label: 'link', icon: Link, run: () => setIsLinking(true) })}
                        </>
                    )}
                    {state.isInTable && TABLE_TOOLS.map(tool)}
                </>
            )}
        </BubbleMenu>
    );
}

export function LinkEditor({ editor, onDone }: { editor: Editor; onDone: () => void }) {
    const t = useStrings();
    const link = editor.getAttributes('link') as { href?: string; target?: string | null };
    const [url, setUrl] = useState(link.href ?? '');
    const [opensNewTab, setOpensNewTab] = useState(link.target === '_blank');

    const save = () => {
        const marked = editor.chain().focus().extendMarkRange('link');

        (url.trim() === '' ? marked.unsetLink() : marked.setLink({ href: url.trim(), target: opensNewTab ? '_blank' : null })).run();
        onDone();
    };

    const typed = (event: KeyboardEvent) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            save();
        }

        if (event.key === 'Escape') {
            event.stopPropagation();
            onDone();
            editor.commands.focus();
        }
    };

    return (
        <div className="flex flex-wrap items-center gap-2 p-1" onKeyDown={typed}>
            <Input autoFocus inputMode="url" aria-label={t('form.link_url')} placeholder={t('form.link_url')} value={url} className="w-60 max-sm:h-11" onChange={(event) => setUrl(event.target.value)} />
            <Label className="font-normal">
                <Checkbox checked={opensNewTab} onCheckedChange={setOpensNewTab} />
                {t('form.link_new_tab')}
            </Label>
            <Button className="max-sm:h-11" onClick={save}>
                {t('form.tools.link')}
            </Button>
        </div>
    );
}
