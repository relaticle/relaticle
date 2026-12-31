import { KeyRound, Search } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { useIsNarrow } from '../../../lib/screen';
import { useStrings } from '../../../lib/strings';
import { Message } from '../../record/Message';
import { SearchBox } from '../../record/listing';
import { ActiveFilters, FilterForm, FilterMenu, FilterSelect } from '../../table/FilterTools';
import { ToneBadge } from '../../ToneBadge';
import { ListTable } from '../lists/ListTable';
import { RequestActions } from './RequestActions';
import type { RequestRow } from './types';
import type { AccessRequests } from './useAccessRequests';

// What the columns of the table need to stand beside each other.
const TABLE_WIDTH = 900;

const SENT = 'outgoing';

export function RequestList({ requests }: { requests: AccessRequests }) {
    const t = useStrings();
    const { place, isNarrow } = useIsNarrow<HTMLDivElement>(TABLE_WIDTH);
    const { page, shown, change } = requests;
    const text = (key: string) => t(`requests.${key}`);
    const isList = page.allSentUrl === null;

    return (
        <div ref={place} className="overflow-hidden bg-white max-sm:-mx-4 sm:rounded-xl sm:shadow-sm sm:ring-1 sm:ring-gray-950/5 dark:bg-gray-900 dark:sm:ring-white/10">
            {isList && <Tools requests={requests} />}
            <ListTable<RequestRow>
                lists={requests}
                label={text('navigation_label')}
                nameOf={({ person }) => person}
                columns={[
                    { name: 'person', label: text(shown.isSent ? 'columns.sent_to' : 'columns.requested_by'), cell: ({ person }) => person },
                    {
                        name: 'email',
                        label: text('columns.email'),
                        className: 'w-full min-w-60 whitespace-normal wrap-anywhere',
                        cell: ({ subject, context }) => (
                            <>
                                <span className="block leading-6">{subject}</span>
                                {context && <span className="block leading-6 text-muted-foreground">{context}</span>}
                            </>
                        ),
                    },
                    {
                        name: 'access',
                        label: text('columns.access'),
                        cell: ({ access, warning }) => (
                            <>
                                <ToneBadge tone="primary">{access}</ToneBadge>
                                {warning && <span className="mt-1 block max-w-48 whitespace-normal text-muted-foreground">{warning}</span>}
                            </>
                        ),
                    },
                    { name: 'status', label: text('filters.status'), cell: ({ status }) => <ToneBadge tone={status.tone}>{status.label}</ToneBadge> },
                    { name: 'created_at', label: text('columns.requested'), isSortable: isList, cell: ({ requested }) => requested.text },
                ]}
                tools={(row) => <RequestActions row={row} change={change} className="flex-nowrap justify-end" />}
                isNarrow={isNarrow}
                phone={(row) => ({
                    lines: [],
                    date: row.requested.phone,
                    below: (
                        <div className="-mt-2 flex flex-col gap-1 pr-4 pb-2 text-sm/5 text-muted-foreground">
                            <p className="wrap-anywhere text-gray-700 dark:text-gray-200">{row.subject}</p>
                            {row.context && <p className="wrap-anywhere">{row.context}</p>}
                            <p>
                                {row.access}
                                <span className="mx-1.5">·</span>
                                {row.status.label}
                            </p>
                            {row.warning && <p>{row.warning}</p>}
                            <RequestActions row={row} change={change} />
                        </div>
                    ),
                })}
                empty={<NoRequests requests={requests} />}
            />
        </div>
    );
}

function Tools({ requests }: { requests: AccessRequests }) {
    const t = useStrings();
    const { shown, page, ask, clearSearch } = requests;
    const status = page.statuses.find(({ id }) => id === shown.status)?.label;

    const filters = [
        ...(shown.search ? [{ label: `${t('filtering.search.indicator')}: ${shown.search}`, remove: () => clearSearch() }] : []),
        // The list always goes in one direction, and `Incoming` is where it starts.
        { label: t(shown.isSent ? 'requests.filters.outgoing' : 'requests.filters.incoming'), remove: shown.isSent ? () => ask({ isSent: false }) : undefined },
        ...(status ? [{ label: `${t('requests.filters.status')}: ${status}`, remove: () => ask({ status: null }) }] : []),
    ];

    return (
        <>
            <div className="flex items-center gap-3 border-b px-4 py-2 sm:justify-end sm:pr-7 tablet:py-1">
                <SearchBox key={requests.searchKey} search={requests.asked.search} placeholder={t('requests.search.placeholder')} className="min-w-0 sm:w-66" onSearch={(search) => ask({ search })} />
                <FilterMenu count={status ? 2 : 1}>{(close) => <Filters requests={requests} onClose={close} />}</FilterMenu>
            </div>
            <ActiveFilters filters={filters} onClear={() => clearSearch({ isSent: false, status: null })} />
        </>
    );
}

function Filters({ requests: { shown, page, ask }, onClose }: { requests: AccessRequests; onClose: () => void }) {
    const t = useStrings();
    const id = useId();
    const [isSent, setIsSent] = useState(shown.isSent);
    const [status, setStatus] = useState(shown.status ?? '');

    const apply = () => {
        ask({ isSent, status: status || null });
        onClose();
    };

    const reset = () => {
        setIsSent(false);
        setStatus('');
        ask({ isSent: false, status: null });
    };

    return (
        <FilterForm onApply={apply} onReset={reset}>
            <FilterSelect
                id={`${id}-direction`}
                label={t('requests.filters.direction')}
                value={isSent ? SENT : ''}
                options={[
                    { id: '', label: t('requests.filters.incoming') },
                    { id: SENT, label: t('requests.filters.outgoing') },
                ]}
                onChange={(direction) => setIsSent(direction === SENT)}
            />
            <FilterSelect id={`${id}-status`} label={t('requests.filters.status')} value={status} options={[{ id: '', label: t('filtering.filters.select.placeholder') }, ...page.statuses]} onChange={setStatus} />
        </FilterForm>
    );
}

function NoRequests({ requests: { page, shown, ask, clearSearch } }: { requests: AccessRequests }) {
    const t = useStrings();
    const text = (key: string) => t(`requests.empty.${key}`);
    const { search, status, isSent } = shown;
    const icon = <KeyRound className="size-5" />;

    if (page.allSentUrl !== null) {
        return <Message icon={icon} heading={text('unavailable')} />;
    }

    if (search) {
        return (
            <Message icon={<Search className="size-5" />} heading={t('no_results', { search })}>
                <Again onClick={() => clearSearch()}>{t('clear_search')}</Again>
            </Message>
        );
    }

    if (status) {
        return (
            <Message icon={icon} heading={text(`filtered_heading.${status}`)} text={text('filtered_description')}>
                <Again onClick={() => ask({ status: null })}>{text('show_all')}</Again>
            </Message>
        );
    }

    return isSent ? (
        <Message icon={icon} heading={text('outgoing_heading')} text={text('outgoing_description')} />
    ) : (
        <Message icon={icon} heading={text('incoming_heading')} text={text('incoming_description')}>
            <Again onClick={() => ask({ isSent: true })}>{text('show_sent')}</Again>
        </Message>
    );
}

const Again = ({ onClick, children }: { onClick: () => void; children: string }) => (
    <Button variant="outline" className="max-sm:h-11" onClick={onClick}>
        {children}
    </Button>
);
