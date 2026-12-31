import { DetailsContent, Details, DetailsSummary } from '@tiptap/extension-details';
import Highlight from '@tiptap/extension-highlight';
import Image from '@tiptap/extension-image';
import { TaskItem, TaskList } from '@tiptap/extension-list';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import { TableKit } from '@tiptap/extension-table';
import TextAlign from '@tiptap/extension-text-align';
import StarterKit from '@tiptap/starter-kit';
import type { Translate } from '../../lib/strings';

// Blocks the caret can type its way out of. After any other block at the end the document gets an empty line.
const OPEN_BLOCKS = ['paragraph', 'heading', 'bulletList', 'orderedList', 'taskList', 'blockquote', 'customBlock'];

const attribute = (name: string, stored: string) => ({
    default: null,
    parseHTML: (element: HTMLElement) => element.getAttribute(stored),
    renderHTML: (attributes: Record<string, string | null>) => (attributes[name] ? { [stored]: attributes[name] } : {}),
});

// `data-id` names the stored file. The address beside it expires, and the server drops it on save.
export const StoredImage = Image.extend({
    addAttributes() {
        return { ...this.parent?.(), id: attribute('id', 'data-id'), width: attribute('width', 'width'), height: attribute('height', 'height') };
    },
});

// The names and attributes match what the server's own renderer knows, so a saved document reads the same everywhere.
export const richTextExtensions = (hasChecklists: boolean, t: Translate) => [
    StarterKit.configure({
        link: { openOnClick: false, autolink: true, HTMLAttributes: { target: null, rel: null } },
        trailingNode: { notAfter: OPEN_BLOCKS },
    }),
    Details,
    DetailsSummary,
    DetailsContent,
    Highlight,
    StoredImage.configure({ inline: true }),
    Subscript,
    Superscript,
    TableKit.configure({ table: { resizable: true } }),
    TextAlign.configure({ types: ['heading', 'paragraph'], alignments: ['start', 'center', 'end', 'justify', 'left', 'right'] }),
    ...(hasChecklists
        ? [TaskList, TaskItem.configure({ nested: false, a11y: { checkboxLabel: (node) => (node.textContent ? t('form.writing.checklist.item', { item: node.textContent }) : t('form.writing.checklist.empty_item')) } })]
        : []),
];
