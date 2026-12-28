import type { JSONContent } from '@tiptap/core';

// The same grammar AutofillSetting::VARIABLE reads on the server.
const VARIABLE = /\{\{\s*([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)?)\s*(?:\|([^{}|]*))?\}\}/;

export const holdsVariable = (text: string) => VARIABLE.test(text);

export const cleanFallback = (fallback = '') => fallback.replace(/[{}|]/g, '').trim();

export const variableText = (path: string, fallback?: string) => {
    const clean = cleanFallback(fallback);

    return clean ? `{{${path}|${clean}}}` : `{{${path}}}`;
};

export const toText = (document: JSONContent) =>
    (document.content ?? []).map((line) => (line.content ?? []).map(({ text, attrs }) => text ?? variableText(attrs?.path, attrs?.fallback)).join('')).join('\n');

export const toDocument = (text: string): JSONContent => ({
    type: 'doc',
    content: text.split('\n').map((line) => {
        const content: JSONContent[] = [];
        let last = 0;

        for (const match of line.matchAll(new RegExp(VARIABLE, 'g'))) {
            if (match.index > last) {
                content.push({ type: 'text', text: line.slice(last, match.index) });
            }

            content.push({ type: 'variable', attrs: { path: match[1], fallback: cleanFallback(match[2]) } });
            last = match.index + match[0].length;
        }

        if (last < line.length) {
            content.push({ type: 'text', text: line.slice(last) });
        }

        return { type: 'paragraph', content };
    }),
});
