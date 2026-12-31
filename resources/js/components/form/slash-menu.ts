import { Extension, type Editor, type Range } from '@tiptap/core';
import Suggestion, { type SuggestionProps } from '@tiptap/suggestion';
import { Code2, Heading1, Heading2, Heading3, Image, List, ListChecks, ListCollapse, ListOrdered, Minus, Pilcrow, Quote, Table, type LucideIcon } from 'lucide-react';

export type Block = { name: string; group: 'text' | 'lists' | 'insert'; icon: LucideIcon; shortcut?: string; run?: (editor: Editor) => void };
export type SlashMenuState = { blocks: Block[]; query: string; range: Range; anchor: () => DOMRect | null; choose: (block: Block) => void };

const TABLE = { rows: 3, cols: 3, withHeaderRow: true };

export const IMAGE_BLOCK = 'attachFiles';

export const BLOCKS: Block[] = [
    { name: 'h1', group: 'text', icon: Heading1, shortcut: '#', run: (editor) => editor.chain().focus().toggleHeading({ level: 1 }).run() },
    { name: 'h2', group: 'text', icon: Heading2, shortcut: '##', run: (editor) => editor.chain().focus().toggleHeading({ level: 2 }).run() },
    { name: 'h3', group: 'text', icon: Heading3, shortcut: '###', run: (editor) => editor.chain().focus().toggleHeading({ level: 3 }).run() },
    { name: 'paragraph', group: 'text', icon: Pilcrow, run: (editor) => editor.chain().focus().setParagraph().run() },
    { name: 'blockquote', group: 'text', icon: Quote, shortcut: '>', run: (editor) => editor.chain().focus().toggleBlockquote().run() },
    { name: 'bulletList', group: 'lists', icon: List, shortcut: '-', run: (editor) => editor.chain().focus().toggleBulletList().run() },
    { name: 'orderedList', group: 'lists', icon: ListOrdered, shortcut: '1.', run: (editor) => editor.chain().focus().toggleOrderedList().run() },
    { name: 'taskList', group: 'lists', icon: ListChecks, shortcut: '[ ]', run: (editor) => editor.chain().focus().toggleTaskList().run() },
    { name: 'codeBlock', group: 'insert', icon: Code2, run: (editor) => editor.chain().focus().toggleCodeBlock().run() },
    { name: 'table', group: 'insert', icon: Table, run: (editor) => editor.chain().focus().insertTable(TABLE).run() },
    { name: 'details', group: 'insert', icon: ListCollapse, run: (editor) => editor.chain().focus().setDetails().run() },
    { name: 'horizontalRule', group: 'insert', icon: Minus, shortcut: '---', run: (editor) => editor.chain().focus().setHorizontalRule().run() },
    { name: IMAGE_BLOCK, group: 'insert', icon: Image },
];

type Options = { find: (query: string) => Block[]; show: (state: SlashMenuState | null) => void; onKey: (event: KeyboardEvent) => boolean };

export const slashMenu = ({ find, show, onKey }: Options) =>
    Extension.create({
        name: 'slashMenu',

        addProseMirrorPlugins() {
            const open = (props: SuggestionProps<Block, Block>) => show({ blocks: props.items, query: props.query, range: props.range, anchor: () => props.clientRect?.() ?? null, choose: props.command });

            return [
                Suggestion<Block, Block>({
                    editor: this.editor,
                    char: '/',
                    items: ({ query }) => find(query.toLowerCase()),
                    command: ({ editor, range, props: block }) => {
                        editor.chain().focus().deleteRange(range).run();
                        block.run?.(editor);
                    },
                    render: () => ({
                        onStart: open,
                        onUpdate: open,
                        onKeyDown: ({ event }) => onKey(event),
                        onExit: () => show(null),
                    }),
                }),
            ];
        },
    });
