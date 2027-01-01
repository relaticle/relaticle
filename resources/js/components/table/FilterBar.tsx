import { Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, type FocusEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import { DropdownMenu, DropdownMenuContent, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { whenChanged } from '../Panel';
import { SheetBar } from '../SheetBar';
import { chipLabel, isComplete } from './chips';
import { FieldPicker } from './FieldPicker';
import { chipLook, FilterChip, partLook } from './FilterChip';
import { GroupControl } from './GroupControl';
import type { Panels } from './open-panel';
import { PhoneTools, type Tool } from './PhoneTools';
import { ghostLook, SortControl } from './SortControl';
import type { DeletedMode } from './types';
import { useChips } from './useChips';
import type { RecordTable } from './useRecordTable';

const FADE_WIDTH = 32;

type Props = { table: RecordTable; panels: Panels; tools?: Tool[]; end?: ReactNode; onSelect?: () => void };

export function FilterBar({ table, panels, tools, end, onSelect }: Props) {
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

    const reveal = (target: HTMLElement | null | undefined) => {
        const scroller = strip.current;

        if (!target || !scroller?.contains(target)) {
            return;
        }

        const chip = target.closest<HTMLElement>('[data-filter-chip]');
        const shownPart = chip && chip.offsetWidth <= scroller.clientWidth - FADE_WIDTH * 2 ? chip : target;
        const bounds = scroller.getBoundingClientRect();
        const box = shownPart.getBoundingClientRect();

        scroller.scrollLeft += Math.max(0, box.right - (bounds.right - FADE_WIDTH)) - Math.max(0, bounds.left + FADE_WIDTH - box.left);
    };

    const openFields = () => {
        panels.show('add');
        reveal(strip.current?.querySelector<HTMLElement>('[data-filter-add]'));
    };

    const close = (id: number) => {
        flush();
        panels.close(id);
    };

    return (
        <div className={cn('flex items-center gap-3 px-4 max-sm:hidden sm:min-h-11 sm:border-b sm:py-2 lg:px-6', (complete.length > 0 || state.deleted !== null) && 'max-sm:flex max-sm:py-2')}>
            <div className={fadeLook}>
                <div
                    ref={strip}
                    role="group"
                    aria-label={t('filters.bar')}
                    className="-m-0.5 flex items-center gap-1.5 overflow-x-auto overscroll-x-contain p-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                    onScroll={fade}
                    onFocus={({ target }: FocusEvent<HTMLElement>) => target.matches(':focus-visible') && reveal(target)}
                >
                    <PhoneTools table={table} panels={panels} filterCount={complete.length + (state.deleted ? 1 : 0)} tools={tools} onSelect={onSelect} />
                    <SortControl
                        columns={shown.filter((column) => column.sortable)}
                        sorts={sorts}
                        helpUrl={page.urls.sortHelp}
                        isOpen={panels.isOpen('sort')}
                        onOpen={() => panels.show('sort')}
                        onClose={() => panels.close('sort')}
                        onBack={panels.backToTools}
                        onChange={table.sortBy}
                    />
                    {page.groups.length > 0 && (
                        <GroupControl table={table} isOpen={panels.isOpen('group')} onOpen={() => panels.show('group')} onClose={() => panels.close('group')} onBack={panels.backToTools} />
                    )}
                    <span aria-hidden="true" className="mx-0.5 h-5 w-px shrink-0 bg-border max-sm:hidden" />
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
                                if (key === chip.field) {
                                    panels.close(chip.id);

                                    return;
                                }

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
                    <Popover open={panels.isOpen('add')} onOpenChange={whenChanged({ onOpen: openFields, onClose: () => panels.close('add'), onBack: panels.backToTools })}>
                        <PopoverTrigger data-filter-add="" aria-haspopup="listbox" aria-label={t('filters.add_label')} className={ghostLook}>
                            <Plus />
                            {chips.length === 0 && t('filters.add')}
                        </PopoverTrigger>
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
                                state.deleted || table.layout === 'board'
                                    ? undefined
                                    : {
                                          label: t('filters.deleted_records'),
                                          onPick: () => {
                                              table.change({ deleted: 'included' });
                                              panels.show('deleted');
                                          },
                                      }
                            }
                            onPick={(item) => panels.show(edit.add(item.key), 'condition')}
                            onClose={() => panels.close('add')}
                            onBack={panels.backToTools}
                        />
                    </Popover>
                </div>
            </div>
            {end}
        </div>
    );
}

const MODES = ['included', 'only'] as const;

function DeletedChip({ mode, panels, onChange }: { mode: 'included' | 'only'; panels: Panels; onChange: (mode: DeletedMode) => void }) {
    const t = useStrings();
    const isOpen = panels.isOpen('deleted');

    return (
        <div data-filter-chip="" role="group" aria-label={t('filters.deleted_mode_for', { mode: t(`filters.deleted_${mode}`) })} className={cn(chipLook, 'max-sm:h-9 max-sm:rounded-full max-sm:bg-primary-50 max-sm:ring-primary-600/15 max-sm:dark:bg-primary-400/10 max-sm:dark:ring-primary-400/20')}>
            <span className={cn(partLook, phoneLook, 'cursor-default font-medium text-gray-700 hover:bg-transparent dark:text-gray-200')}>
                <Trash2 className="text-muted-foreground" />
                {t('filters.deleted_records')}
            </span>
            <DropdownMenu modal={false} open={isOpen} onOpenChange={whenChanged({ onOpen: () => panels.show('deleted'), onClose: () => panels.close('deleted') })}>
                <DropdownMenuTrigger tabIndex={0} className={cn(partLook, phoneLook, 'font-medium')}>
                    {t(`filters.deleted_${mode}`)}
                </DropdownMenuTrigger>
                <DropdownMenuContent sideOffset={6} aria-label={t('filters.deleted_records')} heading={<SheetBar title={t('filters.deleted_records')} onClose={() => panels.close('deleted')} />}>
                    <DropdownMenuRadioGroup value={mode} onValueChange={onChange}>
                        {MODES.map((option) => (
                            <DropdownMenuRadioItem key={option} value={option} closeOnClick>
                                {t(`filters.deleted_${option}`)}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            <button
                type="button"
                tabIndex={0}
                aria-label={t('filters.deleted_remove')}
                className={cn(partLook, phoneLook, 'rounded-r-lg border-r-0 px-1 text-muted-foreground')}
                onClick={() => {
                    onChange(null);
                    focusSoon('[data-filter-add]');
                }}
            >
                <X />
            </button>
        </div>
    );
}

const phoneLook = 'max-sm:inline-flex max-sm:border-r-0 max-sm:text-primary-700 max-sm:dark:text-primary-300';

const fadeLook =
    "relative min-w-0 flex-1 before:pointer-events-none before:absolute before:inset-y-0 before:left-0 before:z-10 before:w-8 before:bg-linear-to-r before:from-background before:to-transparent before:opacity-0 before:transition-opacity after:pointer-events-none after:absolute after:inset-y-0 after:right-0 after:z-10 after:w-8 after:bg-linear-to-l after:from-background after:to-transparent after:opacity-0 after:transition-opacity data-fade-start:before:opacity-100 data-fade-end:after:opacity-100";
