import { cn } from 'cn';
import { Funnel, X } from 'lucide-react';
import { useId, useRef, useState, type FormEvent, type Ref } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Picker } from '../form/Picker';
import { Panel } from '../Panel';
import { SearchBox } from '../record/listing';
import type { DeletedMode } from '../table/types';
import type { NoteFilters, Notes } from './useNotes';

const NO_FILTERS: NoteFilters = { sources: [], deleted: null };

export function NoteTools({ notes }: { notes: Notes }) {
    const t = useStrings();
    const { asked, sources, ask, clearSearch } = notes;
    const picked = sources.filter(({ id }) => asked.sources.includes(id)).map(({ label }) => label);

    const active = [
        ...(asked.search ? [{ label: `${t('cards.search.indicator')}: ${asked.search}`, remove: () => clearSearch() }] : []),
        ...(picked.length > 0 ? [{ label: `${t('resource.filters.creation_source.label')}: ${joined(picked)}`, remove: () => ask({ sources: [] }) }] : []),
        ...(asked.deleted ? [{ label: t(deletedLabel(asked.deleted)), remove: () => ask({ deleted: null }) }] : []),
    ];

    return (
        <>
            <div className="flex shrink-0 items-center justify-between gap-2.5 border-b px-4 py-2 sm:py-2.5 lg:px-6">
                <SearchBox key={notes.searchKey} search={asked.search} placeholder={t('cards.search.placeholder')} onSearch={(search) => ask({ search })} />
                <Filters notes={notes} count={active.length - (asked.search ? 1 : 0)} />
            </div>
            {active.length > 0 && (
                <div className="flex shrink-0 items-start justify-between gap-3 border-b bg-gray-50 px-3 py-1.5 lg:px-6 dark:bg-white/5">
                    <div role="group" aria-label={t('cards.filters.indicator')} className="flex min-w-0 gap-x-3 gap-y-1 max-sm:flex-col">
                        <span className="text-sm/6 font-medium whitespace-nowrap">{t('cards.filters.indicator')}</span>
                        <ul className="flex min-w-0 flex-wrap gap-1.5">
                            {active.map(({ label, remove }) => (
                                <li key={label} className="flex min-w-0">
                                    <button type="button" aria-label={`${t('cards.filters.actions.remove.label')}: ${label}`} className={chipLook} onClick={remove}>
                                        <span className="truncate">{label}</span>
                                        <X className="size-3 shrink-0 opacity-60" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                    <Button
                        variant="ghost"
                        size="icon-xs"
                        aria-label={t('cards.filters.actions.remove_all.label')}
                        title={t('cards.filters.actions.remove_all.tooltip')}
                        className="relative text-muted-foreground after:absolute after:-inset-2.5 sm:after:hidden"
                        onClick={() => clearSearch(NO_FILTERS)}
                    >
                        <X className="size-5" />
                    </Button>
                </div>
            )}
        </>
    );
}

function Filters({ notes, count }: { notes: Notes; count: number }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const first = useRef<HTMLDivElement>(null);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger
                aria-haspopup="dialog"
                aria-label={t('cards.open_filters')}
                title={t('cards.open_filters')}
                render={<Button variant="ghost" size="icon" className="relative -mr-1.5 text-muted-foreground max-sm:size-11" />}
            >
                <Funnel className="size-5" />
                <span className={cn(countLook, count === 0 && 'max-sm:hidden')}>{count}</span>
            </PopoverTrigger>
            <Panel title={t('cards.open_filters')} label={t('cards.filters.heading')} role="dialog" align="end" initialFocus={() => first.current?.querySelector('button') ?? true} className="w-80 max-sm:w-auto" onClose={() => setIsOpen(false)}>
                <FilterForm notes={notes} first={first} onClose={() => setIsOpen(false)} />
            </Panel>
        </Popover>
    );
}

function FilterForm({ notes, first, onClose }: { notes: Notes; first: Ref<HTMLDivElement>; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const { asked, sources, ask } = notes;
    const [draft, setDraft] = useState<NoteFilters>({ sources: asked.sources, deleted: asked.deleted });

    const apply = (event: FormEvent) => {
        event.preventDefault();
        ask(draft);
        onClose();
    };

    const reset = () => {
        setDraft(NO_FILTERS);
        ask(NO_FILTERS);
    };

    return (
        <form className="flex flex-col gap-5 p-6" onSubmit={apply}>
            <div className="flex items-center justify-between max-sm:justify-end">
                <h2 className="text-base font-semibold max-sm:sr-only">{t('cards.filters.heading')}</h2>
                <Button variant="link" className="h-6 px-0 text-danger-600 max-sm:h-11 dark:text-danger-400" onClick={reset}>
                    {t('cards.filters.actions.reset.label')}
                </Button>
            </div>
            <div ref={first} className="flex flex-col gap-2">
                <Label id={`${id}-sources-label`} htmlFor={`${id}-sources`}>
                    {t('resource.filters.creation_source.label')}
                </Label>
                <Picker
                    id={`${id}-sources`}
                    label={t('resource.filters.creation_source.label')}
                    options={sources}
                    chosen={sources.filter((source) => draft.sources.includes(source.id))}
                    placeholder={t('cards.filters.multi_select.placeholder')}
                    searchLabel={t('ui.search')}
                    isMultiple
                    onChange={(chosen) => setDraft({ ...draft, sources: chosen.map((source) => source.id) })}
                />
            </div>
            <div className="flex flex-col gap-2">
                <Label htmlFor={`${id}-deleted`}>{t('cards.filters.trashed.label')}</Label>
                <NativeSelect
                    id={`${id}-deleted`}
                    className="w-full [&>select]:h-9 max-sm:[&>select]:h-12 max-sm:[&>select]:text-base"
                    value={draft.deleted ?? ''}
                    onChange={(event) => setDraft({ ...draft, deleted: (event.target.value || null) as DeletedMode })}
                >
                    {([null, 'included', 'only'] as const).map((mode) => (
                        <NativeSelectOption key={mode} value={mode ?? ''}>
                            {t(deletedLabel(mode))}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </div>
            <Button type="submit" className="self-start max-sm:h-11">
                {t('cards.filters.actions.apply.label')}
            </Button>
        </form>
    );
}

const deletedLabel = (mode: DeletedMode) => `cards.filters.trashed.${mode === null ? 'without' : mode === 'only' ? 'only' : 'with'}_trashed`;

const joined = (labels: string[]) => [labels.slice(0, -1).join(', '), labels.at(-1)].filter(Boolean).join(' & ');

const countLook =
    'absolute -top-1 left-full flex tablet:top-0.5 tablet:left-9.5 h-4 min-w-4 -translate-x-1/2 items-center justify-center rounded-md bg-primary-50 px-0.5 text-xs font-medium text-primary-600 ring-1 ring-primary-600/10 dark:bg-gray-900 dark:text-primary-400 dark:ring-primary-400/30';

const chipLook =
    'touch-target relative inline-flex min-w-0 items-center gap-1 rounded-md bg-primary-50 px-2 text-xs/6 font-medium text-primary-700 ring-1 ring-primary-600/10 outline-none ring-inset hover:bg-primary-100 focus-visible:ring-2 focus-visible:ring-ring max-sm:after:absolute max-sm:after:-inset-y-2.5 max-sm:after:inset-x-0 dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/30 dark:hover:bg-primary-400/20';
