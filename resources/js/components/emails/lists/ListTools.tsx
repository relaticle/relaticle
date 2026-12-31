import { cn } from 'cn';
import { Plus, SquarePen } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../../lib/ask';
import { openComposer } from '../../../lib/composer';
import { useStrings } from '../../../lib/strings';
import { SearchBox } from '../../record/listing';
import { ActiveFilters, FilterForm, FilterMenu, FilterSelect } from '../../table/FilterTools';
import { SelectionStrip } from '../../table/SelectionStrip';
import type { EmailLists } from './useEmailLists';

const buttonLook = 'max-sm:h-11 max-lg:pointer-coarse:h-11';

export const ComposeButton = () => {
    const t = useStrings();

    return (
        <Button title={t('compose.tooltip')} className={buttonLook} onClick={() => openComposer()}>
            <SquarePen />
            {t('compose.label')}
        </Button>
    );
};

export const NewTemplateButton = ({ onClick }: { onClick: () => void }) => {
    const t = useStrings();

    return (
        <Button className={buttonLook} onClick={onClick}>
            <Plus />
            {t('template.actions.create.label')}
        </Button>
    );
};

// Under a finger on a tablet everything in the bar is 44px high, and the bar keeps its height.
const touchLook = 'max-lg:pointer-coarse:py-1 max-lg:pointer-coarse:[&>*]:min-h-11 max-lg:pointer-coarse:[&>button]:min-w-11';

// What stands over the rows: the search, the filter, the main button, and what is narrowed down or ticked.
export function ListTools({ lists, button }: { lists: EmailLists; button?: ReactNode }) {
    const t = useStrings();
    const { shown, page, selection, list, firstStatus } = lists;
    const status = page.statuses.find(({ id }) => id === shown.status)?.label ?? '';
    const isOutbox = shown.tab === 'outbox';

    const filters = [
        ...(shown.search ? [{ label: `${t('filtering.search.indicator')}: ${shown.search}`, remove: () => lists.clearSearch() }] : []),
        ...(isOutbox ? [{ label: t('outbox.filters.status_indicator', { status }), remove: shown.status === firstStatus ? undefined : () => lists.ask({ status: firstStatus }) }] : []),
    ];

    return (
        <>
            <div className={cn('flex items-center gap-2.5 border-b px-4 py-2 sm:py-2.5 lg:px-6', touchLook)}>
                <SearchBox key={lists.searchKey} search={lists.asked.search} placeholder={t('filtering.search.placeholder')} className="min-w-0 sm:w-66" onSearch={(search) => lists.ask({ search })} />
                <span className="flex-1 max-sm:hidden" />
                {isOutbox && <FilterMenu count={1}>{(close) => <StatusFilter lists={lists} onClose={close} />}</FilterMenu>}
                {button}
            </div>
            <SelectionStrip className="border-t-0 px-4 lg:px-6" selection={selection} total={list.total} onSelectAll={lists.selectAll}>
                <BulkButton lists={lists} />
            </SelectionStrip>
            <ActiveFilters filters={filters} onClear={() => lists.clearSearch({ status: firstStatus })} />
        </>
    );
}

function StatusFilter({ lists, onClose }: { lists: EmailLists; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const { shown, page, firstStatus } = lists;
    const [status, setStatus] = useState(shown.status);

    const apply = () => {
        lists.ask({ status });
        onClose();
    };

    const reset = () => {
        setStatus(firstStatus);
        lists.ask({ status: firstStatus });
    };

    return (
        <FilterForm onApply={apply} onReset={reset}>
            <FilterSelect id={id} label={t('outbox.filters.status')} value={status} options={page.statuses} onChange={setStatus} />
        </FilterForm>
    );
}

const BULK = {
    drafts: { label: 'emails.drafts.actions.delete_selected', submit: 'ui.delete', keep: 'ui.cancel', path: 'email-drafts' },
    // Beside "Cancel selected" a button "Cancel" could mean both.
    outbox: { label: 'outbox.actions.bulk_cancel', submit: 'ui.confirm', keep: 'ui.close', path: 'outbox' },
    templates: { label: 'ui.delete_selected', submit: 'ui.delete', keep: 'ui.cancel', path: 'composer/templates' },
};

function BulkButton({ lists: { shown, selection, change } }: { lists: EmailLists }) {
    const t = useStrings();
    const { label, submit, keep, path } = BULK[shown.tab];
    const { ids } = selection;

    const askFirst = () =>
        ask({
            title: t(label),
            submit: t(submit),
            keep: t(keep),
            tone: 'danger',
            run: () => change(ids, path, { method: 'DELETE', body: { ids } }),
        });

    return (
        <Button variant="destructive" size="sm" className="max-sm:h-11 max-sm:text-sm" onClick={askFirst}>
            {t(label)}
        </Button>
    );
}
