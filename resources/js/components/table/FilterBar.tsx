import { Check, Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, type FocusEvent } from 'react';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import { chipLabel, isComplete } from './chips';
import { FieldPicker } from './FieldPicker';
import { FilterChip } from './FilterChip';
import type { Panels } from './open-panel';
import { PhoneTools } from './PhoneTools';
import { SortControl } from './SortControl';
import type { DeletedMode } from './types';
import { useChips } from './useChips';
import type { CompaniesTable } from './useCompaniesTable';

const FADE_WIDTH = 32;

type Props = { table: CompaniesTable; panels: Panels; onSelect?: () => void };

export function FilterBar({ table, panels, onSelect }: Props) {
    const t = useStrings();
    const strip = useRef<HTMLDivElement>(null);
    const { state, shown, sorts, page } = table;
    const { chips, context, flush, ...edit } = useChips(table);
    const complete = chips.filter((chip) => isComplete(chip, context));
    const fields = page.fields.map(({ key, label, icon }) => ({ key, label, icon }));

    const fade = () => {
        const scroller = strip.current;

        if (scroller?.parentElement) {
            const { scrollWidth, clientWidth, scrollLeft } = scroller;

            scroller.parentElement.toggleAttribute('data-fade-start', scrollLeft > 1);
            scroller.parentElement.toggleAttribute('data-fade-end', scrollWidth - clientWidth - Math.abs(scrollLeft) > 1);
        }
    };

    useEffect(fade);

    useEffect(() => {
        const observer = new ResizeObserver(fade);

        if (strip.current) {
            observer.observe(strip.current);
        }

        return () => observer.disconnect();
    }, []);

    const reveal = (event: FocusEvent<HTMLElement>) => {
        const scroller = strip.current;

        if (!scroller || !event.target.matches(':focus-visible') || event.target.closest('[data-popover]')) {
            return;
        }

        const chip = event.target.closest<HTMLElement>('.fi-filter-chip');
        const shownPart = chip && chip.offsetWidth <= scroller.clientWidth - FADE_WIDTH * 2 ? chip : event.target;
        const bounds = scroller.getBoundingClientRect();
        const box = shownPart.getBoundingClientRect();

        scroller.scrollLeft += Math.max(0, box.right - (bounds.right - FADE_WIDTH)) - Math.max(0, bounds.left + FADE_WIDTH - box.left);
    };

    const close = (id: number) => {
        flush();
        panels.close(id);
    };

    return (
        <div className="fi-filter-bar" data-filter-bar data-filtered={complete.length > 0 || state.deleted !== null || undefined}>
            <div className="fi-filter-bar-scroll">
                <div ref={strip} role="group" aria-label={t('filters.bar')} className="fi-filter-bar-start" onScroll={fade} onFocus={reveal}>
                    <PhoneTools table={table} panels={panels} filterCount={complete.length + (state.deleted ? 1 : 0)} onSelect={onSelect} />
                    <SortControl
                        columns={shown.filter((column) => column.sortable)}
                        sorts={sorts}
                        helpUrl={page.urls.sortHelp}
                        isOpen={panels.isOpen('sort')}
                        onToggle={() => panels.toggle('sort')}
                        onClose={() => panels.close('sort')}
                        onBack={panels.backToTools}
                        onChange={table.sortBy}
                    />
                    <span className="fi-filter-sep" aria-hidden="true" />
                    {chips.map((chip) => (
                        <FilterChip
                            key={chip.id}
                            chip={chip}
                            context={context}
                            fields={fields}
                            optionsUrl={`${page.urls.list}/table/options`}
                            open={panels.partOf(chip.id)}
                            onOpen={(part) => panels.show(chip.id, part)}
                            onClose={() => close(chip.id)}
                            onBack={panels.isFromTools ? () => panels.show('add') : undefined}
                            onField={(key) => {
                                edit.setField(chip.id, key);
                                panels.show(chip.id, 'condition');
                            }}
                            onCondition={(condition) => {
                                edit.setCondition(chip, condition);

                                if (condition.takesValue) {
                                    panels.show(chip.id, 'value');
                                } else {
                                    panels.close(chip.id);
                                }
                            }}
                            onChange={(patch, now = false) => edit.edit(chip.id, patch, now)}
                            onRemove={() => {
                                panels.close(chip.id);
                                edit.remove(chip.id);
                                focusSoon('[data-filter-add]');
                            }}
                            onDone={() => {
                                close(chip.id);
                                focusSoon(`[data-chip-id="${chip.id}"] [data-filter-segment="value"]`);
                            }}
                        />
                    ))}
                    {state.deleted && <DeletedChip mode={state.deleted} panels={panels} onChange={(deleted) => table.change({ deleted })} />}
                    <div className="fi-filter-part">
                        <button
                            type="button"
                            tabIndex={0}
                            data-pop-trigger
                            data-filter-add
                            aria-haspopup="listbox"
                            aria-expanded={panels.isOpen('add')}
                            aria-label={t('filters.add_label')}
                            className={`fi-filter-ghost ${panels.isOpen('add') ? 'fi-open' : ''}`}
                            onClick={() => panels.toggle('add')}
                        >
                            <Plus className="fi-icon fi-size-md" />
                            {chips.length === 0 && <span>{t('filters.add')}</span>}
                        </button>
                        {panels.isOpen('add') && (
                            <FieldPicker
                                items={fields}
                                label={t('filters.add_label')}
                                placeholder={t('filters.find_field')}
                                marksChosen={false}
                                active={complete.map((chip) => ({ id: chip.id, label: chipLabel(chip, context) }))}
                                onOpenChip={(id) => {
                                    const chip = chips.find((candidate) => candidate.id === id);

                                    panels.show(id, chip && context.conditionOf(chip)?.takesValue ? 'value' : 'condition');
                                }}
                                extra={
                                    state.deleted
                                        ? undefined
                                        : {
                                              label: t('filters.deleted_records'),
                                              onPick: () => {
                                                  panels.close('add');
                                                  table.change({ deleted: 'included' });
                                              },
                                          }
                                }
                                onPick={(item) => panels.show(edit.add(item.key), 'condition')}
                                onClose={() => panels.close('add')}
                                onBack={panels.backToTools}
                            />
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}

const MODES = ['included', 'only'] as const;

function DeletedChip({ mode, panels, onChange }: { mode: 'included' | 'only'; panels: Panels; onChange: (mode: DeletedMode) => void }) {
    const t = useStrings();
    const isOpen = panels.isOpen('deleted');

    return (
        <div className="fi-filter-chip" role="group" aria-label={t('filters.deleted_mode_for', { mode: t(`filters.deleted_${mode}`) })}>
            <span className="fi-filter-seg fi-filter-field">
                <Trash2 className="fi-icon fi-size-md" />
                <span>{t('filters.deleted_records')}</span>
            </span>
            <div className="fi-filter-part">
                <button type="button" tabIndex={0} data-pop-trigger aria-haspopup="menu" aria-expanded={isOpen} className={`fi-filter-seg fi-filter-val ${isOpen ? 'fi-open' : ''}`} onClick={() => panels.toggle('deleted')}>
                    <span>{t(`filters.deleted_${mode}`)}</span>
                </button>
                {isOpen && (
                    <Popover title={t('filters.deleted_records')} label={t('filters.deleted_records')} role="menu" className="fi-filter-pop" onClose={() => panels.close('deleted')}>
                        {MODES.map((option) => (
                            <button
                                key={option}
                                type="button"
                                tabIndex={0}
                                role="menuitemradio"
                                aria-checked={mode === option}
                                className="fi-filter-item"
                                data-pop-item
                                onClick={() => {
                                    panels.close('deleted');
                                    onChange(option);
                                }}
                            >
                                <span>{t(`filters.deleted_${option}`)}</span>
                                {mode === option && <Check className="fi-menu-check fi-icon fi-size-md" />}
                            </button>
                        ))}
                    </Popover>
                )}
            </div>
            <div className="fi-filter-part">
                <button
                    type="button"
                    tabIndex={0}
                    aria-label={t('filters.deleted_remove')}
                    className="fi-filter-seg fi-filter-more"
                    onClick={() => {
                        onChange(null);
                        focusSoon('[data-filter-add]');
                    }}
                >
                    <X className="fi-icon fi-size-md" />
                </button>
            </div>
        </div>
    );
}
