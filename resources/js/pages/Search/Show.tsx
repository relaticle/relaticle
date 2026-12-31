import { Head, router, usePage } from '@inertiajs/react';
import { MessagesSquare, Search, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { LONGEST_QUERY } from '../../components/frame/SearchBox';
import { barButton, TopbarSlot } from '../../components/PageHeading';
import { LastOpened, PageColumn, PageRow, PageSection, type RecordRow } from '../../components/PageRows';
import { useStrings } from '../../lib/strings';

const TYPING_PAUSE = 250;

type SearchPage = {
    query: string;
    groups: { label: string; rows: RecordRow[] }[];
    lastOpened: RecordRow[];
    chatUrl: string;
};

export default function Show() {
    const t = useStrings();
    const { query: answered, groups, lastOpened, chatUrl } = usePage<SearchPage>().props;
    const field = useRef<HTMLInputElement>(null);
    const [text, setText] = useState(answered);
    const query = text.trim();
    const title = t('phone.search');
    const name = t('assistant');

    useEffect(() => field.current?.focus({ preventScroll: true }), []);

    // Async, so a search that is still on its way never stops the page the member just opened.
    useEffect(() => {
        if (query === answered) {
            return;
        }

        let cancel = () => {};
        const pause = setTimeout(
            () =>
                router.get(window.location.pathname, query ? { q: query } : {}, {
                    only: ['query', 'groups'],
                    async: true,
                    replace: true,
                    preserveState: true,
                    preserveScroll: true,
                    showProgress: false,
                    onCancelToken: (token) => (cancel = token.cancel),
                }),
            TYPING_PAUSE,
        );

        return () => {
            clearTimeout(pause);
            cancel();
        };
    }, [query, answered]);

    return (
        <PageColumn>
            <Head title={title} />
            <TopbarSlot>
                <h1 className="min-w-0 truncate">{title}</h1>
            </TopbarSlot>
            <div
                role="search"
                aria-label={title}
                className="mb-2 flex h-12 items-center gap-2 rounded-xl bg-white pl-3 ring-1 ring-gray-950/10 focus-within:ring-2 focus-within:ring-primary-500 dark:bg-white/5 dark:ring-white/15"
            >
                <Search aria-hidden="true" className="size-5 shrink-0 text-muted-foreground" />
                <input
                    ref={field}
                    type="search"
                    inputMode="search"
                    enterKeyHint="search"
                    autoComplete="off"
                    maxLength={LONGEST_QUERY}
                    value={text}
                    placeholder={t('phone.search_records')}
                    aria-label={t('phone.search_records')}
                    className="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-foreground outline-none placeholder:text-gray-500 focus:ring-0 dark:placeholder:text-gray-400 [&::-webkit-search-cancel-button]:hidden"
                    onChange={(event) => setText(event.target.value)}
                />
                {query && (
                    <Button
                        variant="ghost"
                        aria-label={t('phone.clear')}
                        className={barButton}
                        onClick={() => {
                            setText('');
                            field.current?.focus();
                        }}
                    >
                        <X />
                    </Button>
                )}
            </div>
            {query && answered ? (
                <>
                    <div className="-mx-4 sm:mx-0">
                        <PageRow href={`${chatUrl}?prompt=${encodeURIComponent(query)}`} icon={<MessagesSquare />} hasMore>
                            {t('phone.ask', { name, query })}
                        </PageRow>
                    </div>
                    <div aria-live="polite">
                        {groups.map(({ label, rows }) => (
                            <PageSection key={label} heading={label} rows={rows} />
                        ))}
                        {groups.length === 0 && <Note>{t('phone.none', { name, query: answered })}</Note>}
                    </div>
                </>
            ) : lastOpened.length > 0 ? (
                <LastOpened rows={lastOpened} />
            ) : (
                <Note>{t('phone.hint')}</Note>
            )}
        </PageColumn>
    );
}

const Note = ({ children }: { children: string }) => <p className="py-8 text-center text-sm wrap-anywhere text-muted-foreground">{children}</p>;
