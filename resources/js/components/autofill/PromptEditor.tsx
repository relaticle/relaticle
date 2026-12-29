import { Extension, type Editor } from '@tiptap/core';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Suggestion, { type SuggestionProps } from '@tiptap/suggestion';
import { Variable as VariableIcon } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';
import { CaretPanel } from '../form/CaretPanel';
import { holdsVariable, toDocument, toText } from './prompt-text';
import type { Settings } from './types';
import { variableNode } from './VariableChip';
import { VariablePicker } from './VariablePicker';

const OPENS_PICKER = '{';

// What a prompt has besides variables is plain lines of text.
const plainText = StarterKit.configure({
    blockquote: false,
    bold: false,
    bulletList: false,
    code: false,
    codeBlock: false,
    hardBreak: false,
    heading: false,
    horizontalRule: false,
    italic: false,
    link: false,
    listItem: false,
    listKeymap: false,
    orderedList: false,
    strike: false,
    trailingNode: false,
    underline: false,
});

type Picker = { query: string; anchor: () => DOMRect | null; pick: (path: string) => void };
type Props = Pick<Settings, 'variables' | 'limits'> & { id: string; value: string; placeholder: string; invalid: boolean; describedBy: string; onChange: (value: string) => void };

export default function PromptEditor({ id, value, variables, limits, placeholder, invalid, describedBy, onChange }: Props) {
    const t = useStrings();
    const [picker, setPicker] = useState<Picker | null>(null);
    const keys = useRef<(event: KeyboardEvent) => boolean>(() => false);

    const extensions = useMemo(() => {
        const show = ({ query, clientRect, command }: SuggestionProps<string, string>) => setPicker({ query, anchor: () => clientRect?.() ?? null, pick: command });

        return [
            plainText,
            variableNode.configure({ variables, maxFallback: limits.fallback }),
            Extension.create({
                name: 'variablePicker',
                addProseMirrorPlugins() {
                    return [
                        Suggestion<string, string>({
                            editor: this.editor,
                            char: OPENS_PICKER,
                            allowSpaces: true,
                            allowedPrefixes: null,
                            command: ({ editor, range, props: path }) => {
                                editor
                                    .chain()
                                    .focus()
                                    .insertContentAt(range, [{ type: 'variable', attrs: { path } }])
                                    .run();
                            },
                            render: () => ({
                                onStart: show,
                                onUpdate: show,
                                onKeyDown: ({ event }) => {
                                    if (event.key !== 'Escape') {
                                        return keys.current(event);
                                    }

                                    // The Escape that closes this list must not close the panel around the prompt.
                                    event.stopPropagation();

                                    return true;
                                },
                                onExit: () => setPicker(null),
                            }),
                        }),
                    ];
                },
            }),
        ];
    }, []);

    const editor: Editor = useEditor({
        extensions,
        content: toDocument(value),
        // "Use variable" writes at the caret, which would else stand before the first word.
        onCreate: ({ editor }) => editor.commands.setTextSelection(editor.state.doc.content.size),
        onUpdate: ({ editor }) => onChange(toText(editor.getJSON())),
        editorProps: {
            attributes: {
                id,
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': `${id}-label`,
                'aria-describedby': describedBy,
                class: 'min-h-18 px-2.5 py-2 text-sm/6 whitespace-pre-wrap outline-none max-sm:text-base',
            },
            handlePaste: (_view, event) => {
                const text = event.clipboardData?.getData('text/plain') ?? '';

                if (!holdsVariable(text)) {
                    return false;
                }

                const lines = toDocument(text).content ?? [];

                return editor
                    .chain()
                    .focus()
                    .insertContent(lines.length === 1 ? (lines[0]?.content ?? []) : lines)
                    .run();
            },
        },
    });

    return (
        <div className={cn('relative rounded-lg border border-input focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50 dark:bg-input/30', invalid && 'border-destructive ring-3 ring-destructive/20')}>
            {value === '' && (
                <p aria-hidden="true" className="pointer-events-none absolute px-2.5 py-2 text-sm/6 text-muted-foreground max-sm:text-base">
                    {placeholder}
                </p>
            )}
            <EditorContent editor={editor} />
            <div className="border-t p-1">
                <Button variant="ghost" size="xs" className="text-muted-foreground max-sm:h-11 max-sm:text-sm" onMouseDown={(event) => event.preventDefault()} onClick={() => editor.chain().focus().insertContent(OPENS_PICKER).run()}>
                    <VariableIcon />
                    {t('autofill.use_variable')}
                </Button>
            </div>
            {picker && (
                <CaretPanel near={editor.view.dom} anchor={picker.anchor} label={t('autofill.use_variable')} active={picker}>
                    <VariablePicker variables={variables} query={picker.query} keys={keys} onPick={picker.pick} />
                </CaretPanel>
            )}
        </div>
    );
}
