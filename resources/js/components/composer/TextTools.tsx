import type { Editor } from '@tiptap/core';
import { useEditorState } from '@tiptap/react';
import {
    Braces,
    ChevronDown,
    Heading1,
    Heading2,
    Heading3,
    Link,
    List,
    ListOrdered,
    MessageSquareText,
    Paperclip,
    Pilcrow,
    Redo2,
    SquareCode,
    TextAlignCenter,
    TextAlignEnd,
    TextAlignJustify,
    TextAlignStart,
    Undo2,
} from 'lucide-react';
import { useState, type ComponentProps, type ReactNode } from 'react';
import { cn } from 'cn';
import { DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { LinkEditor, MARKS, type Tool } from '../form/EditorToolbar';
import { variableContent } from './email-text-extensions';
import { ToolbarMenu } from './ToolbarMenu';

const heading = (level: 1 | 2 | 3, icon: Tool['icon']): Tool => ({
    name: `h${level}`,
    label: `h${level}`,
    icon,
    run: (editor) => editor.chain().focus().toggleHeading({ level }).run(),
    isActive: (editor) => editor.isActive('heading', { level }),
});

const alignment = (name: string, icon: Tool['icon']): Tool => ({
    name,
    label: `align_${name}`,
    icon,
    run: (editor) => editor.chain().focus().setTextAlign(name).run(),
    isActive: (editor) => editor.isActive({ textAlign: name }),
});

const TEXT_MARKS = MARKS.slice(0, 4);
const STYLES: Tool[] = [{ name: 'paragraph', label: 'paragraph', icon: Pilcrow, run: (editor) => editor.chain().focus().setParagraph().run() }, heading(1, Heading1), heading(2, Heading2), heading(3, Heading3)];
const ALIGNMENTS = [
    { ...alignment('start', TextAlignStart), isActive: (editor: Editor) => !['center', 'end', 'justify'].some((textAlign) => editor.isActive({ textAlign })) },
    alignment('center', TextAlignCenter),
    alignment('end', TextAlignEnd),
    alignment('justify', TextAlignJustify),
];
const LISTS: Tool[] = [
    { name: 'bulletList', label: 'bullet_list', icon: List, run: (editor) => editor.chain().focus().toggleBulletList().run() },
    { name: 'orderedList', label: 'ordered_list', icon: ListOrdered, run: (editor) => editor.chain().focus().toggleOrderedList().run() },
];
const QUOTE: Tool = { name: 'blockquote', label: 'blockquote', icon: MessageSquareText, run: (editor) => editor.chain().focus().toggleBlockquote().run() };
const CODE: Tool = { name: 'codeBlock', label: 'code_block', icon: SquareCode, run: (editor) => editor.chain().focus().toggleCodeBlock().run() };
const HISTORY: Tool[] = [
    { name: 'undo', label: 'undo', icon: Undo2, run: (editor) => editor.chain().focus().undo().run() },
    { name: 'redo', label: 'redo', icon: Redo2, run: (editor) => editor.chain().focus().redo().run() },
];

// What stands over a selection.
export const SELECTION_TOOLS = [...TEXT_MARKS, ...LISTS, QUOTE];

const isOn = (editor: Editor, { name, isActive }: Tool) => (isActive ? isActive(editor) : editor.isActive(name));

const look =
    'flex h-8 min-w-8 tablet:h-11 tablet:min-w-11 items-center justify-center gap-0.5 rounded-lg text-gray-700 transition outline-none hover:bg-gray-50 focus-visible:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-gray-50 aria-pressed:text-primary-600 disabled:pointer-events-none disabled:opacity-50 data-on:bg-gray-50 data-on:text-primary-600 max-sm:size-11 max-sm:shrink-0 dark:text-gray-200 dark:hover:bg-white/5 dark:focus-visible:bg-white/5 dark:aria-pressed:bg-white/5 dark:aria-pressed:text-primary-400 dark:data-on:bg-white/5 dark:data-on:text-primary-400 [&>svg]:size-5';

// The caret stays in the text while a tool is pressed.
const Press = ({ label, className, ...button }: ComponentProps<'button'> & { label: string }) => (
    <button type="button" aria-label={label} title={label} className={cn(look, className)} onMouseDown={(event) => event.preventDefault()} {...button} />
);

type Props = { editor: Editor; isPlain?: boolean; hasLink?: boolean; variables: Record<string, string>; onImage?: () => void };

// The row above the text. A signature is plain: it takes marks and a link.
export function TextTools({ editor, isPlain = false, hasLink = false, variables, onImage }: Props) {
    const t = useStrings();
    const { isLinked, isEmpty, ...can } = useEditorState({
        editor,
        selector: ({ editor }) => ({ isLinked: editor.isActive('link'), isEmpty: editor.state.selection.empty, undo: editor.can().undo(), redo: editor.can().redo() }),
    });
    const active = useEditorState({ editor, selector: ({ editor }) => [...TEXT_MARKS, ...STYLES, ...ALIGNMENTS, ...LISTS, QUOTE, CODE].filter((tool) => isOn(editor, tool)).map(({ name }) => name) });

    const button = (tool: Tool, disabled = false) => (
        <Press key={tool.name} label={t(`form.tools.${tool.label}`)} aria-pressed={active.includes(tool.name)} disabled={disabled} onClick={() => tool.run(editor)}>
            <tool.icon />
        </Press>
    );

    return (
        <div role="toolbar" aria-label={t('composer.actions.formatting')} className="ei-composer-format flex flex-wrap gap-x-3 gap-y-1 border-b border-gray-100 py-2 dark:border-white/5">
            <Group>
                {(isPlain ? TEXT_MARKS.slice(0, 3) : TEXT_MARKS).map((tool) => button(tool))}
                {hasLink && <LinkMenu editor={editor} isOn={isLinked} disabled={isEmpty && !isLinked} />}
                {onImage && (
                    <Press label={t('form.tools.attach_files')} onClick={onImage}>
                        <Paperclip />
                    </Press>
                )}
            </Group>
            {!isPlain && (
                <>
                    <ToolMenu editor={editor} label={t('composer.toolbar.paragraph')} tools={STYLES} active={active} />
                    <ToolMenu editor={editor} label={t('composer.toolbar.alignment')} tools={ALIGNMENTS} active={active} />
                    <Group>{[QUOTE, CODE].map((tool) => button(tool))}</Group>
                    <ToolMenu editor={editor} label={t('composer.toolbar.lists')} tools={LISTS} active={active} />
                    <Group>{HISTORY.map((tool) => button(tool, !can[tool.name as keyof typeof can]))}</Group>
                    <VariableMenu editor={editor} variables={variables} />
                </>
            )}
        </div>
    );
}

const Group = ({ children }: { children: ReactNode }) => <div className="flex gap-x-1">{children}</div>;

// A menu gives the caret back to the text instead of its button.
const toText = (editor: Editor) => () => {
    editor.commands.focus();

    return false;
};

function ToolMenu({ editor, label, tools, active }: { editor: Editor; label: string; tools: Tool[]; active: string[] }) {
    const t = useStrings();
    const chosen = tools.find(({ name }) => active.includes(name));
    const Icon = (chosen ?? tools[0]!).icon;

    return (
        <ToolbarMenu
            label={label}
            className="min-w-44"
            finalFocus={toText(editor)}
            trigger={
                <button type="button" data-on={chosen ? '' : undefined} className={cn(look, 'px-1 max-sm:w-auto max-sm:px-2')}>
                    <Icon />
                    <ChevronDown className="size-3! text-gray-400 dark:text-gray-500" />
                </button>
            }
        >
            <DropdownMenuRadioGroup value={chosen?.name ?? ''}>
                {tools.map((tool) => (
                    <DropdownMenuRadioItem key={tool.name} value={tool.name} closeOnClick onClick={() => tool.run(editor)}>
                        <tool.icon />
                        {t(`form.tools.${tool.label}`)}
                    </DropdownMenuRadioItem>
                ))}
            </DropdownMenuRadioGroup>
        </ToolbarMenu>
    );
}

function VariableMenu({ editor, variables }: { editor: Editor; variables: Record<string, string> }) {
    const label = useStrings()('composer.actions.variable');

    return (
        <ToolbarMenu label={label} finalFocus={toText(editor)} trigger={<button type="button" className={look} children={<Braces />} />}>
            {Object.entries(variables).map(([name, title]) => (
                <DropdownMenuItem key={name} onClick={() => editor.chain().focus().insertContent(variableContent(name)).run()}>
                    {title}
                </DropdownMenuItem>
            ))}
        </ToolbarMenu>
    );
}

function LinkMenu({ editor, isOn, disabled }: { editor: Editor; isOn: boolean; disabled: boolean }) {
    const label = useStrings()('form.tools.link');
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger aria-label={label} title={label} data-on={isOn ? '' : undefined} disabled={disabled} className={look}>
                <Link />
            </PopoverTrigger>
            <PopoverContent aria-label={label} className="w-auto p-1" finalFocus={false}>
                <LinkEditor editor={editor} onDone={() => setIsOpen(false)} />
            </PopoverContent>
        </Popover>
    );
}
