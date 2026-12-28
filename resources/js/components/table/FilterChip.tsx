import { Check, ChevronRight, EllipsisVertical, Trash2, X } from 'lucide-react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Popover } from '../Popover';
import { Button } from '../ui';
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

    const segment = (part: ChipPart, className: string) => ({
        type: 'button' as const,
        tabIndex: 0,
        'data-pop-trigger': true,
        'data-filter-segment': part,
        'aria-expanded': open === part,
        className: `fi-filter-seg ${className} ${open === part ? 'fi-open' : ''}`,
        onClick: () => (open === part ? onClose() : onOpen(part)),
    });

    return (
        <div className={`fi-filter-chip ${complete ? '' : 'fi-pending'}`} role="group" aria-label={label} data-chip-id={chip.id}>
            {complete && (
                <>
                    <button type="button" tabIndex={0} className="fi-phone-chip sm:hidden" aria-haspopup="dialog" onClick={() => onOpen(condition?.takesValue ? 'value' : 'condition')}>
                        {label}
                    </button>
                    <button type="button" tabIndex={0} className="fi-phone-chip-remove sm:hidden" aria-label={`${t('filters.remove')}: ${label}`} onClick={onRemove}>
                        <X className="fi-icon fi-size-md" />
                    </button>
                </>
            )}

            <div className="fi-filter-part">
                <button {...segment('field', 'fi-filter-field')} aria-haspopup="listbox" aria-label={t('filters.change_field_for', { chip: label })}>
                    {field && <PathIcon d={field.icon} />}
                    <span>{field?.label}</span>
                </button>
                {open === 'field' && (
                    <FieldPicker
                        items={fields}
                        chosen={chip.field}
                        label={t('filters.change_field_for', { chip: label })}
                        placeholder={t('filters.find_field')}
                        onPick={(item) => onField(item.key)}
                        onClose={onClose}
                        onBack={onBack}
                    />
                )}
            </div>

            <div className="fi-filter-part">
                <button {...segment('condition', `fi-filter-cond ${condition ? '' : 'fi-placeholder'}`)} aria-haspopup="listbox">
                    <span>{condition?.label ?? t('filters.select_condition')}</span>
                </button>
                {open === 'condition' && field && (
                    <Popover title={field.label} className="fi-filter-pop" role="listbox" label={t('filters.conditions_for', { chip: field.label })} onClose={onClose} onBack={onBack}>
                        {field.conditions.map((item) => (
                            <button key={item.value} type="button" tabIndex={0} role="option" className="fi-filter-item" data-pop-item aria-selected={item.value === chip.condition} onClick={() => onCondition(item)}>
                                <span>{item.label}</span>
                                {item.value === chip.condition && <Check className="fi-menu-check fi-icon fi-size-md" />}
                            </button>
                        ))}
                    </Popover>
                )}
            </div>

            {condition?.takesValue && (
                <div className="fi-filter-part">
                    <button {...segment('value', `fi-filter-val ${complete ? '' : 'fi-placeholder'}`)} aria-haspopup="dialog" title={complete ? chip.display : undefined}>
                        {marks.shown.length === 0 ? (
                            <span>{complete ? chip.display : t('filters.select_value')}</span>
                        ) : (
                            <span className="fi-filter-values">
                                {marks.shown.map((option, index) => (
                                    <span key={option.id} className="fi-filter-value">
                                        <FilterMark option={option} />
                                        <span className="fi-filter-value-label">{option.label}</span>
                                        {index < marks.shown.length - 1 && <span aria-hidden="true">,</span>}
                                    </span>
                                ))}
                                {marks.hidden > 0 && <span className="fi-filter-more-values">+{marks.hidden}</span>}
                            </span>
                        )}
                    </button>
                    {open === 'value' && (
                        <Popover title={field?.label ?? ''} className="fi-filter-pop" role="dialog" label={t('filters.value_for', { chip: label })} onClose={onClose} onBack={onBack}>
                            <button type="button" tabIndex={0} className="fi-filter-item fi-phone-condition sm:hidden" onClick={() => onOpen('condition')}>
                                <span>{condition.label}</span>
                                <ChevronRight className="fi-icon fi-size-md ms-auto" />
                            </button>
                            <FilterValueEditor
                                key={`${chip.id}.${chip.field}.${chip.condition}`}
                                chip={chip}
                                context={context}
                                label={condition.shape === 'list' ? t('filters.value_for', { chip: label }) : label}
                                optionsUrl={optionsUrl}
                                onChange={onChange}
                                onDone={onDone}
                            />
                            <div className="fi-sheet-footer">
                                <Button tone="primary" className="w-full" onClick={onDone}>
                                    {t('phone.show_results')}
                                </Button>
                            </div>
                        </Popover>
                    )}
                </div>
            )}

            <div className="fi-filter-part">
                <button {...segment('more', 'fi-filter-more')} aria-haspopup="menu" aria-label={t('filters.more_for', { chip: label })}>
                    <EllipsisVertical className="fi-icon fi-size-md" />
                </button>
                {open === 'more' && (
                    <Popover title={label} className="fi-filter-pop" role="menu" align="end" label={t('filters.menu_for', { chip: label })} onClose={onClose}>
                        <button type="button" tabIndex={0} role="menuitem" className="fi-filter-item fi-danger" data-pop-item onClick={onRemove}>
                            <Trash2 className="fi-icon fi-size-md" />
                            {t('filters.remove')}
                        </button>
                    </Popover>
                )}
            </div>
        </div>
    );
}
