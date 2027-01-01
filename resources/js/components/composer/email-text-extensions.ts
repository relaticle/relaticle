import { mergeAttributes, Node } from '@tiptap/core';
import Placeholder from '@tiptap/extension-placeholder';
import Suggestion, { type SuggestionProps } from '@tiptap/suggestion';
import type { Signature } from '../../lib/composer';
import type { Translate } from '../../lib/strings';
import { richTextExtensions, StoredImage } from '../form/rich-text-extensions';

export type VariableMenu = { query: string; anchor: () => DOMRect | null; pick: (name: string) => void };
type VariableOptions = { variables: Record<string, string>; show: (menu: VariableMenu | null) => void; onKey: (event: KeyboardEvent) => boolean };

export const variableContent = (name: string) => [
    { type: 'mergeTag', attrs: { id: name } },
    { type: 'text', text: ' ' },
];

// Both nodes carry the names and attributes of the server's own renderer, which fills them in when the email is sent.
const variableNode = Node.create<VariableOptions>({
    name: 'mergeTag',
    group: 'inline',
    inline: true,
    atom: true,

    addOptions: () => ({ variables: {}, show: () => undefined, onKey: () => false }),
    addAttributes: () => ({ id: { default: null, parseHTML: (element) => element.getAttribute('data-id'), renderHTML: ({ id }) => ({ 'data-id': id }) } }),
    parseHTML: () => [{ tag: 'span[data-type=mergeTag]' }],

    renderHTML({ node, HTMLAttributes }) {
        return ['span', mergeAttributes({ 'data-type': 'mergeTag' }, HTMLAttributes), this.options.variables[node.attrs.id as string] ?? node.attrs.id];
    },

    renderText({ node }) {
        return `{{ ${node.attrs.id} }}`;
    },

    addProseMirrorPlugins() {
        const { show, onKey } = this.options;
        const open = ({ query, clientRect, command }: SuggestionProps<string, string>) => show({ query, anchor: () => clientRect?.() ?? null, pick: command });

        return [
            Suggestion<string, string>({
                editor: this.editor,
                char: '{{',
                allowedPrefixes: null,
                command: ({ editor, range, props: name }) => void editor.chain().focus().insertContentAt(range, variableContent(name)).run(),
                render: () => ({
                    onStart: open,
                    onUpdate: open,
                    onExit: () => show(null),
                    onKeyDown: ({ event }) => {
                        if (event.key !== 'Escape') {
                            return onKey(event);
                        }

                        // The Escape that closes this list must not close the email around it.
                        event.stopPropagation();

                        return true;
                    },
                }),
            }),
        ];
    },
});

// Swapped and removed with the menu below the text, so the keys pass it by.
const signatureNode = Node.create<{ find: (id: string) => Signature | undefined }>({
    name: 'customBlock',
    group: 'block',
    atom: true,
    selectable: false,
    isolating: true,

    addOptions: () => ({ find: () => undefined }),

    addAttributes: () => ({
        id: { default: null, parseHTML: (element) => element.getAttribute('data-id'), renderHTML: ({ id }) => ({ 'data-id': id }) },
        config: { default: null, parseHTML: (element) => element.getAttribute('data-config'), renderHTML: ({ config }) => ({ 'data-config': config }) },
    }),

    parseHTML: () => [{ tag: 'div[data-type=customBlock]' }],
    renderHTML: ({ HTMLAttributes }) => ['div', mergeAttributes({ 'data-type': 'customBlock' }, HTMLAttributes)],

    addNodeView() {
        return ({ node }) => {
            const { signature_id: id = '' } = JSON.parse((node.attrs.config as string | null) ?? '{}') as { signature_id?: string };
            const dom = document.createElement('div');

            Object.assign(dom.dataset, { type: 'customBlock', id: node.attrs.id as string });
            dom.className = 'not-prose';
            dom.contentEditable = 'false';
            // The server has cleaned this HTML.
            dom.innerHTML = this.options.find(id)?.html ?? '';

            return { dom };
        };
    },
});

export const emailTextExtensions = ({ t, find, placeholder, ...variables }: VariableOptions & { t: Translate; find: (id: string) => Signature | undefined; placeholder: string }) => [
    ...richTextExtensions(false, t).filter(({ name }) => name !== StoredImage.name),
    StoredImage.configure({ inline: true, resize: { enabled: true, alwaysPreserveAspectRatio: true } }),
    variableNode.configure(variables),
    signatureNode.configure({ find }),
    Placeholder.configure({ placeholder }),
];
