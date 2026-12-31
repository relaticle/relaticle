import { mergeAttributes, Node } from '@tiptap/core';
import { NodeViewWrapper, ReactNodeViewRenderer, type ReactNodeViewProps } from '@tiptap/react';
import { ArrowLeftRight, Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTitle, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { cleanFallback, variableText } from './prompt-text';
import type { Variable } from './types';
import { VariablePicker } from './VariablePicker';

type Options = { variables: Variable[]; maxFallback: number };

const nameOf = (variables: Variable[], path: string) => {
    const [parent, child] = path.split('.');
    const variable = variables.find((other) => other.path === parent);

    if (!child || !variable) {
        return variable?.label;
    }

    const nested = variable.children?.find((other) => other.path === path);

    return nested && `${variable.label} › ${nested.label}`;
};

export const variableNode = Node.create<Options>({
    name: 'variable',
    group: 'inline',
    inline: true,
    atom: true,

    addOptions: () => ({ variables: [], maxFallback: 0 }),

    addAttributes: () => ({
        path: { default: null, parseHTML: (element) => element.getAttribute('data-variable-path') },
        fallback: { default: '', parseHTML: (element) => cleanFallback(element.getAttribute('data-variable-fallback') ?? '') },
    }),

    parseHTML: () => [{ tag: 'span[data-variable-path]' }],

    renderHTML: ({ node: { attrs }, HTMLAttributes }) => ['span', mergeAttributes(HTMLAttributes, { 'data-variable-path': attrs.path, 'data-variable-fallback': attrs.fallback }), variableText(attrs.path, attrs.fallback)],

    renderText: ({ node: { attrs } }) => variableText(attrs.path, attrs.fallback),

    addNodeView: () => ReactNodeViewRenderer(VariableChip, { as: 'span' }),
});

function VariableChip({ node, extension, editor, selected, updateAttributes, deleteNode }: ReactNodeViewProps) {
    const t = useStrings();
    const id = useId();
    const [isOpen, setIsOpen] = useState(false);
    const [query, setQuery] = useState<string | null>(null);
    const keys = useRef<(event: KeyboardEvent) => boolean>(() => false);
    const { variables, maxFallback } = extension.options as Options;
    const { path, fallback } = node.attrs as { path: string; fallback: string };
    const name = nameOf(variables, path);
    const warning = !name ? t('autofill.variable.unknown') : cleanFallback(fallback) ? null : t('autofill.variable.no_fallback');

    const change = (open: boolean) => {
        setIsOpen(open);
        setQuery(null);
    };

    return (
        <NodeViewWrapper as="span">
            <Popover open={isOpen} onOpenChange={change}>
                <PopoverTrigger
                    data-variable-path={path}
                    title={[name ?? path, warning].filter(Boolean).join('. ')}
                    className={cn(
                        'mx-px rounded-md bg-muted px-1 py-px text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring',
                        warning && (name ? 'bg-warning-100 text-warning-800 dark:bg-warning-400/15 dark:text-warning-300' : 'bg-destructive/10 text-danger-700 line-through dark:text-danger-300'),
                        selected && 'ring-2 ring-ring',
                    )}
                >
                    {`{ ${name ?? path} }`}
                </PopoverTrigger>
                <PopoverContent align="start" className="w-80 max-w-[calc(100vw-1rem)]" finalFocus={() => editor.view.dom}>
                    {query === null ? (
                        <>
                            <PopoverTitle>{t('autofill.variable.settings')}</PopoverTitle>
                            <Label htmlFor={id} className="text-xs text-muted-foreground">
                                {t('autofill.variable.fallback')}
                            </Label>
                            <Input
                                id={id}
                                value={fallback}
                                maxLength={maxFallback}
                                placeholder={t('autofill.variable.example')}
                                className="max-sm:h-12 max-sm:text-base"
                                onChange={(event) => updateAttributes({ fallback: event.target.value })}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        change(false);
                                    }
                                }}
                            />
                            <div className="flex items-center justify-between">
                                <Button variant="outline" size="sm" className="max-sm:h-11" onClick={() => setQuery('')}>
                                    <ArrowLeftRight />
                                    {t('autofill.variable.change')}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={t('autofill.variable.remove')}
                                    className="text-muted-foreground max-sm:size-11"
                                    onClick={() => {
                                        deleteNode();
                                        editor.commands.focus();
                                    }}
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </>
                    ) : (
                        <>
                            <Input
                                autoFocus
                                type="search"
                                value={query}
                                placeholder={t('autofill.search_variables')}
                                aria-label={t('autofill.search_variables')}
                                className="max-sm:h-12 max-sm:text-base"
                                onChange={(event) => setQuery(event.target.value)}
                                onKeyDown={(event) => {
                                    if (keys.current(event.nativeEvent)) {
                                        event.preventDefault();
                                        event.stopPropagation();
                                    }
                                }}
                            />
                            <div role="listbox" aria-label={t('autofill.variable.change')} className="-mx-1.5 -mb-1.5 max-h-72 overflow-y-auto">
                                <VariablePicker
                                    variables={variables}
                                    query={query}
                                    keys={keys}
                                    onPick={(next) => {
                                        updateAttributes({ path: next });
                                        change(false);
                                    }}
                                />
                            </div>
                        </>
                    )}
                </PopoverContent>
            </Popover>
        </NodeViewWrapper>
    );
}
