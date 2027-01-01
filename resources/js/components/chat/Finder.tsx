import { Dialog as DialogPrimitive } from '@base-ui/react/dialog';
import { cn } from 'cn';
import { MessageSquare, Search } from 'lucide-react';
import { useEffect, type Ref } from 'react';
import { useChat } from '../../lib/chat';

type Props = {
    name: string;
    isOpen: boolean;
    title: string;
    label: string;
    placeholder: string;
    results: string;
    input: Ref<HTMLInputElement>;
    query: string;
    onQuery: (query: string) => void;
    note: { text: string; isError?: boolean } | null;
    items: { key: string; text: string; isLong?: boolean; onPick: () => void }[];
    active: number;
    onActive: (index: number) => void;
    onClose: () => void;
};

// A search window over the chat. It stays inside the chat, whose own keys move through the rows and open one.
export function Finder({ name, isOpen, title, label, placeholder, results, input, query, onQuery, note, items, active, onActive, onClose }: Props) {
    const chat = useChat();
    const optionId = (index: number) => `${name}-option-${index}`;
    const activeId = optionId(active);

    useEffect(() => {
        if (isOpen) {
            document.getElementById(activeId)?.scrollIntoView({ block: 'nearest' });
        }
    }, [isOpen, activeId]);

    return (
        <DialogPrimitive.Root open={isOpen} onOpenChange={(next) => !next && onClose()}>
            <DialogPrimitive.Portal container={chat.$refs.root}>
                <DialogPrimitive.Popup
                    aria-label={title}
                    finalFocus={false}
                    className="chat-dialog-backdrop outline-none motion-safe:transition-opacity motion-safe:duration-150 motion-safe:ease-out data-ending-style:opacity-0 data-ending-style:duration-100 data-starting-style:opacity-0"
                    onClick={(event) => event.target === event.currentTarget && onClose()}
                >
                    <div className="chat-dialog">
                        <div className="flex items-center gap-2 border-b border-(--border-subtle) px-3 py-2.5">
                            <Search aria-hidden="true" className="size-4 shrink-0 text-gray-400" />
                            <input
                                ref={input}
                                type="search"
                                role="combobox"
                                aria-expanded="true"
                                aria-controls={`${name}-options`}
                                aria-activedescendant={items.length > 0 ? optionId(active) : undefined}
                                aria-label={label}
                                placeholder={placeholder}
                                value={query}
                                className="w-full border-0 bg-transparent p-0 text-sm text-gray-900 placeholder-gray-400 focus:ring-0 focus:outline-none max-sm:text-base dark:text-white"
                                onChange={(event) => onQuery(event.target.value)}
                            />
                            <kbd className="chat-kbd">Esc</kbd>
                        </div>
                        <div className="max-h-80 overflow-y-auto py-1">
                            {note && (
                                <p role="status" className={cn('px-3 py-3 text-xs', note.isError ? 'text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400')}>
                                    {note.text}
                                </p>
                            )}
                            <div id={`${name}-options`} role="listbox" aria-label={results} className="p-1">
                                {items.map(({ key, text, isLong = false, onPick }, index) => (
                                    <button
                                        key={key}
                                        type="button"
                                        role="option"
                                        id={optionId(index)}
                                        aria-selected={index === active}
                                        className={cn('chat-menu-row', isLong && 'items-start', index === active && 'bg-(--surface-row-hover-bg)')}
                                        onMouseEnter={() => onActive(index)}
                                        onClick={onPick}
                                    >
                                        <MessageSquare aria-hidden="true" className={cn('size-4 shrink-0 text-gray-400', isLong && 'mt-0.5')} />
                                        <span title={isLong ? undefined : text} className={isLong ? 'line-clamp-2 [overflow-wrap:anywhere]' : 'truncate'}>
                                            {text}
                                        </span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                </DialogPrimitive.Popup>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
