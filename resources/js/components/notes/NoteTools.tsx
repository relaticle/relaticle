import { useId, useState } from 'react';
import { Label } from '@/components/ui/label';
import { useStrings } from '../../lib/strings';
import { Picker } from '../form/Picker';
import { SearchBox } from '../record/listing';
import { ActiveFilters, FilterForm, FilterMenu, FilterSelect } from '../table/FilterTools';
import type { DeletedMode } from '../table/types';
import type { NoteFilters, Notes } from './useNotes';

const NO_FILTERS: NoteFilters = { sources: [], deleted: null };

export function NoteTools({ notes }: { notes: Notes }) {
    const t = useStrings();
    const { asked, sources, ask, clearSearch } = notes;
    const picked = sources.filter(({ id }) => asked.sources.includes(id)).map(({ label }) => label);

    const active = [
        ...(asked.search ? [{ label: `${t('filtering.search.indicator')}: ${asked.search}`, remove: () => clearSearch() }] : []),
        ...(picked.length > 0 ? [{ label: `${t('resource.filters.creation_source.label')}: ${joined(picked)}`, remove: () => ask({ sources: [] }) }] : []),
        ...(asked.deleted ? [{ label: t(deletedLabel(asked.deleted)), remove: () => ask({ deleted: null }) }] : []),
    ];

    return (
        <>
            <div className="flex shrink-0 items-center justify-between gap-2.5 border-b px-4 py-2 sm:py-2.5 lg:px-6">
                <SearchBox key={notes.searchKey} search={asked.search} placeholder={t('filtering.search.placeholder')} className="min-w-0 sm:w-66" onSearch={(search) => ask({ search })} />
                <FilterMenu count={active.length - (asked.search ? 1 : 0)}>{(close) => <Filters notes={notes} onClose={close} />}</FilterMenu>
            </div>
            <ActiveFilters filters={active} onClear={() => clearSearch(NO_FILTERS)} />
        </>
    );
}

function Filters({ notes, onClose }: { notes: Notes; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const { asked, sources, ask } = notes;
    const [draft, setDraft] = useState<NoteFilters>({ sources: asked.sources, deleted: asked.deleted });

    const apply = () => {
        ask(draft);
        onClose();
    };

    const reset = () => {
        setDraft(NO_FILTERS);
        ask(NO_FILTERS);
    };

    return (
        <FilterForm onApply={apply} onReset={reset}>
            <div className="flex flex-col gap-2">
                <Label id={`${id}-sources-label`} htmlFor={`${id}-sources`}>
                    {t('resource.filters.creation_source.label')}
                </Label>
                <Picker
                    id={`${id}-sources`}
                    label={t('resource.filters.creation_source.label')}
                    options={sources}
                    chosen={sources.filter((source) => draft.sources.includes(source.id))}
                    placeholder={t('filtering.filters.multi_select.placeholder')}
                    searchLabel={t('ui.search')}
                    isMultiple
                    onChange={(chosen) => setDraft({ ...draft, sources: chosen.map((source) => source.id) })}
                />
            </div>
            <FilterSelect
                id={`${id}-deleted`}
                label={t('filtering.filters.trashed.label')}
                value={draft.deleted ?? ''}
                options={([null, 'included', 'only'] as const).map((mode) => ({ id: mode ?? '', label: t(deletedLabel(mode)) }))}
                onChange={(mode) => setDraft({ ...draft, deleted: (mode || null) as DeletedMode })}
            />
        </FilterForm>
    );
}

const deletedLabel = (mode: DeletedMode) => `filtering.filters.trashed.${mode === null ? 'without' : mode === 'only' ? 'only' : 'with'}_trashed`;

const joined = (labels: string[]) => [labels.slice(0, -1).join(', '), labels.at(-1)].filter(Boolean).join(' & ');
