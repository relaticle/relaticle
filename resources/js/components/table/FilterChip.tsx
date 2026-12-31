import { ChevronRight, EllipsisVertical, Trash2, X } from 'lucide-react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { chipLabel, isComplete, markedValues, type Chip, type ChipContext } from './chips';
import { FieldPicker } from './FieldPicker';
import { FilterMark } from './FilterMark';
import { FilterValueEditor } from './FilterValueEditor';
import type { Condition } from './types';

export type ChipPart = 'field' | 'condition' | 'value' | 'more';

type Props = {
    chip: Chip;
    context: ChipContext;
    fields: { key: string; label: string; icon: string }[];
    optionsUrl: string;
    open: ChipPart | null;
    onOpen: (part: ChipPart) => void;
    onClose: () => void;
    onBack?: () => void;
    onField: (key: string) => void;
    onCondition: (condition: Condition) => void;
    onChange: (patch: Partial<Chip>, now?: boolean) => void;
    onRemove: () => void;
    onDone: () => void;
};

export function FilterChip({ chip, context, fields, optionsUrl, open, onOpen, onClose, onBack, onField, onCondition, onChange, onRemove, onDone }: Props) {
    const t = useStrings();
    const field = context.fieldOf(chip);
    const condition = context.conditionOf(chip);
    const label = chipLabel(chip, context);
    const complete = isComplete(chip, context);
    const marks = markedValues(chip, context);

    const changed = (part: ChipPart, back = onBack) => ({ open: open === part, onOpenChange: whenChanged({ onOpen: () => onOpen(part), onClose, onBack: back }) });
    const removeLabel = `${t('filters.remove')}: ${label}`;

    return (
        <div role="group" aria-label={label} data-filter-chip="" data-chip-id={chip.id} className={cn(chipLook, complete ? phoneChipLook : 'ring-primary-600 max-sm:contents dark:ring-primary-400')}>
            {complete && (
                <>
                    <button type="button" tabIndex={0} aria-haspopup="dialog" className={cn(phonePartLook, 'max-w-[70vw] truncate rounded-l-full pl-3.5')} onClick={() => onOpen(condition?.takesValue ? 'value' : 'condition')}>
                        {label}
                    </button>
                    <button type="button" tabIndex={0} aria-label={removeLabel} className={cn(phonePartLook, 'flex w-11 items-center justify-center rounded-r-full')} onClick={onRemove}>
                        <X className="size-4" />
                    </button>
                </>
            )}

            <Popover {...changed('field')}>
                <PopoverTrigger data-filter-segment="field" aria-haspopup="listbox" aria-label={t('filters.change_field_for', { chip: label })} className={cn(partLook, 'rounded-l-lg font-medium text-gray-700 dark:text-gray-200')}>
                    {field && <PathIcon d={field.icon} className="text-muted-foreground" />}
                    <span className="truncate">{field?.label}</span>
                </PopoverTrigger>
                <FieldPicker
                    items={fields}
                    chosen={chip.field}
                    label={t('filters.change_field_for', { chip: label })}
                    placeholder={t('filters.find_field')}
                    onPick={(item) => onField(item.key)}
                    onClose={onClose}
                    onBack={onBack}
                />
            </Popover>

            <Popover {...changed('condition')}>
                <PopoverTrigger data-filter-segment="condition" aria-haspopup="listbox" className={cn(partLook, 'text-muted-foreground')}>
                    <span className="truncate">{condition?.label ?? t('filters.select_condition')}</span>
                </PopoverTrigger>
                {field && (
                    <Panel title={field.label} role="listbox" label={t('filters.conditions_for', { chip: field.label })} sideOffset={6} onClose={onClose} onBack={onBack}>
                        {field.conditions.map((item) => (
                            <PanelItem key={item.value} role="option" aria-selected={item.value === chip.condition} isChosen={item.value === chip.condition} onClick={() => onCondition(item)}>
                                {item.label}
                            </PanelItem>
                        ))}
                    </Panel>
                )}
            </Popover>

            {condition?.takesValue && (
                <Popover {...changed('value')}>
                    <PopoverTrigger data-filter-segment="value" title={complete ? chip.display : undefined} className={cn(partLook, complete ? 'font-medium' : 'text-muted-foreground')}>
                        {marks.shown.length === 0 ? (
                            <span className="truncate">{complete ? chip.display : t('filters.select_value')}</span>
                        ) : (
                            <span className="flex min-w-0 items-center gap-1">
                                {marks.shown.map((option, index) => (
                                    <span key={option.id} className="flex shrink-0 items-center gap-1 first:min-w-0 first:shrink">
                                        <FilterMark option={option} isSmall />
                                        <span className="truncate">{option.label}</span>
                                        {index < marks.shown.length - 1 && (
                                            <span aria-hidden="true" className="-ml-1">
                                                ,
                                            </span>
                                        )}
                                    </span>
                                ))}
                                {marks.hidden > 0 && <span className="shrink-0">+{marks.hidden}</span>}
                            </span>
                        )}
                    </PopoverTrigger>
                    <Panel title={field?.label ?? ''} role="dialog" label={t('filters.value_for', { chip: label })} sideOffset={6} className="overflow-hidden" onClose={onClose} onBack={onBack}>
                        <PanelItem className="border-b text-muted-foreground sm:hidden" onClick={() => onOpen('condition')}>
                            {condition.label}
                            <ChevronRight className="ml-auto" />
                        </PanelItem>
                        <FilterValueEditor
                            key={`${chip.id}.${chip.field}.${chip.condition}`}
                            chip={chip}
                            context={context}
                            label={condition.shape === 'list' ? t('filters.value_for', { chip: label }) : label}
                            optionsUrl={optionsUrl}
                            onChange={onChange}
                            onDone={onDone}
                        />
                        <Button className="mx-2 my-1 h-11 shrink-0 sm:hidden" onClick={onDone}>
                            {t('phone.show_results')}
                        </Button>
                    </Panel>
                </Popover>
            )}

            <DropdownMenu modal={false} {...changed('more')}>
                <DropdownMenuTrigger tabIndex={0} aria-label={t('filters.more_for', { chip: label })} className={cn(partLook, 'rounded-r-lg border-r-0 px-1 text-muted-foreground')}>
                    <EllipsisVertical />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" sideOffset={6} aria-label={t('filters.menu_for', { chip: label })} heading={<SheetBar title={label} onClose={onClose} />}>
                    <DropdownMenuItem variant="destructive" onClick={onRemove}>
                        <Trash2 />
                        {t('filters.remove')}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}

export const chipLook = 'inline-flex h-7 tablet:h-11 shrink-0 items-stretch rounded-lg bg-background text-sm ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/15';
export const phoneChipLook = 'max-sm:h-9 max-sm:rounded-full max-sm:bg-primary-50 max-sm:ring-primary-600/15 max-sm:dark:bg-primary-400/10 max-sm:dark:ring-primary-400/20';
export const partLook =
    'inline-flex max-w-64 tablet:min-w-11 tablet:justify-center cursor-pointer items-center gap-1.5 border-r px-2 whitespace-nowrap outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-muted max-sm:hidden [&_svg]:size-4 [&_svg]:shrink-0';

// The chip is 36px tall on a phone and its buttons reach 4px past it.
const phonePartLook =
    'relative text-sm font-medium text-primary-700 outline-none after:absolute after:inset-x-0 after:-inset-y-1 focus-visible:ring-2 focus-visible:ring-ring sm:hidden dark:text-primary-300';
