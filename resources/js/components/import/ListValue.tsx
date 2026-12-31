import { ChevronDown, GripVertical, Plus, TriangleAlert, X } from 'lucide-react';
import { useRef, useState, type KeyboardEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { Hint } from '@/components/ui/tooltip';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Panel } from '../Panel';
import { itemLook, triggerLook, wrongLook } from './ChoiceValue';
import { itemsOf } from './items';
import { Warning } from './parts';
import { useDraft, type ValueProps } from './ReviewRow';

const SHOWN = 3;
const LINKS = { email: 'mailto:', tel: 'tel:', url: null, text: null };

// Email addresses, phone numbers, links or tags: every one is a line that can be taken out, and more can be added.
export function ListValue({ row, column, onSave }: ValueProps) {
    const t = useStrings();
    const { value: items, save } = useDraft(itemsOf(row.value), (next) => onSave(next.join(', ')));
    const [isOpen, setIsOpen] = useState(false);
    const [typed, setTyped] = useState('');
    const list = useRef<HTMLDivElement>(null);
    const { order, start } = useDragOrder(items, save);
    const errors = row.itemErrors;
    const hidden = items.slice(SHOWN);
    const placeholder = t(`review.add_${column.input}`);
    const link = LINKS[column.input];

    const change = (open: boolean) => {
        setIsOpen(open);
        setTyped('');
    };

    const add = () => {
        const item = typed.trim();

        setTyped('');

        if (item !== '' && !items.includes(item)) {
            save([...items, item]);
        }
    };

    const move = (event: KeyboardEvent, item: string) => {
        const to = items.indexOf(item) + ({ ArrowUp: -1, ArrowDown: 1 }[event.key] ?? 0);

        if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (to >= 0 && to < items.length) {
            const next = items.filter((other) => other !== item);

            next.splice(to, 0, item);
            save(next);
            focusSoon(`[data-drag-key="${CSS.escape(item)}"] [data-grip]`);
        }
    };

    return (
        <>
            {row.hint && <Warning text={row.hint} className="ml-2" />}
            <Popover open={isOpen} onOpenChange={change}>
                <PopoverTrigger aria-haspopup="dialog" aria-label={[t('review.manage'), ...items].join(', ')} className={cn(triggerLook, 'hover:bg-gray-50 dark:hover:bg-gray-800/50')}>
                    <span className="flex min-w-0 flex-1 items-center gap-1.5 overflow-hidden">
                        {items.length === 0 && <span className="text-gray-500 dark:text-gray-400">{placeholder}</span>}
                        {items.slice(0, SHOWN).map((item) => (
                            <span key={item} title={errors[item] ?? item} className={cn(itemLook, 'max-w-30 max-sm:text-base max-sm:first:max-w-full', errors[item] ? wrongLook : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300')}>
                                {errors[item] && <TriangleAlert className="size-3 shrink-0" />}
                                <span className="truncate">{item}</span>
                            </span>
                        ))}
                        {hidden.length > 0 && <span className={cn('shrink-0 text-xs', hidden.some((item) => errors[item]) ? 'font-medium text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400')}>+{hidden.length}</span>}
                    </span>
                    <ChevronDown className={cn('size-4 shrink-0 text-gray-400 transition-transform duration-150 dark:text-gray-500', isOpen && 'rotate-180')} />
                </PopoverTrigger>
                <Panel title={placeholder.replace(/\.+$/, '')} label={t('review.manage')} role="dialog" sideOffset={4} initialFocus={() => list.current?.parentElement?.querySelector('input') ?? true} className="w-(--anchor-width) min-w-60 overflow-hidden p-0 max-sm:w-auto [&>[data-slot]]:m-0" onClose={() => change(false)}>
                    <div ref={list} className="max-h-60 divide-y divide-gray-100 overflow-y-auto dark:divide-gray-800">
                        {order.map((item) => (
                            <div key={item} data-drag-key={item} className="flex items-center gap-2 bg-popover px-3 py-2 tablet:min-h-12 max-sm:min-h-12">
                                {items.length > 1 && (
                                    <button type="button" data-grip="" aria-label={`${t('ui.move_option')}: ${item}`} className="touch-target relative shrink-0 cursor-grab touch-none max-sm:after:absolute max-sm:after:-inset-3.5 text-gray-300 outline-none hover:text-gray-400 focus-visible:text-primary-600 dark:text-gray-600 dark:hover:text-gray-500" onPointerDown={start(item)} onKeyDown={(event) => move(event, item)}>
                                        <GripVertical className="size-4" />
                                    </button>
                                )}
                                <span className="min-w-0 flex-1 truncate text-sm max-sm:text-base">
                                    {errors[item] ? (
                                        <Hint text={errors[item]}>
                                            <span className={cn(itemLook, wrongLook, 'cursor-help max-sm:text-sm')}>
                                                <TriangleAlert className="size-3 shrink-0" />
                                                <span className="truncate">{item}</span>
                                            </span>
                                        </Hint>
                                    ) : link === null ? (
                                        item
                                    ) : (
                                        <a href={link + item} className="text-primary-600 hover:underline dark:text-primary-400">
                                            {item}
                                        </a>
                                    )}
                                </span>
                                <Button variant="ghost" size="icon-xs" aria-label={t('review.delete', { value: item })} className="text-gray-400 hover:text-danger-500 max-sm:-mr-2 max-sm:size-11" onClick={() => save(items.filter((other) => other !== item))}>
                                    <X className="size-4" />
                                </Button>
                            </div>
                        ))}
                    </div>
                    <div className="flex items-center gap-2 bg-gray-50 px-3 py-2.5 max-sm:min-h-12 dark:bg-gray-800/50">
                        <Plus className="size-4 shrink-0 text-gray-400" />
                        <input
                            type="text"
                            inputMode={column.input}
                            autoCapitalize="off"
                            autoComplete="off"
                            value={typed}
                            placeholder={placeholder}
                            aria-label={t('review.add_new')}
                            className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-0 focus:outline-none tablet:min-h-11 max-sm:min-h-11 max-sm:text-base dark:text-gray-100 dark:placeholder:text-gray-500"
                            onChange={(event) => setTyped(event.target.value)}
                            onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    add();
                                }
                            }}
                        />
                        <Button variant="ghost" size="xs" aria-label={t('review.add_value')} disabled={typed.trim() === ''} className="text-primary-600 hover:text-primary-600 max-sm:h-11 max-sm:text-base dark:text-primary-400" onClick={add}>
                            {t('review.add')}
                        </Button>
                    </div>
                </Panel>
            </Popover>
        </>
    );
}
