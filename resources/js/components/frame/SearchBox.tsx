import { cn } from 'cn';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { useWindowKey } from '../../lib/window-event';
import { PathIcon } from '../PathIcon';
import { modifier } from './SidebarToggle';

const TYPING_PAUSE = 300;
export const LONGEST_QUERY = 1000;

type Result = { name: string; image: string | null; icon: string | null; isRound: boolean; url: string };
type Found = { groups: { label: string; results: Result[] }[]; message: string };

export function SearchBox({ onLeave }: { onLeave: () => void }) {
    const t = useStrings();
    const root = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLInputElement>(null);
    const [query, setQuery] = useState('');
    const [isOpen, setIsOpen] = useState(false);
    const found = useFound(query.trim());

    useWindowKey((event) => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            field.current?.focus();
            field.current?.select();
        }
    });

    const press = (event: KeyboardEvent) => {
        if (event.key === 'Escape' && isOpen && found) {
            event.preventDefault();
            event.stopPropagation();
            field.current?.focus();
            setIsOpen(false);
        }

        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
            return;
        }

        const stops = [field.current, ...(root.current?.querySelectorAll('a') ?? [])];
        const at = stops.indexOf(document.activeElement as HTMLAnchorElement);

        event.preventDefault();
        stops[(at + (event.key === 'ArrowDown' ? 1 : -1) + stops.length) % stops.length]?.focus();
    };

    return (
        <div
            ref={root}
            role="search"
            aria-label={t('search.field.label')}
            className="relative min-w-0 flex-1"
            onKeyDown={press}
            onFocus={() => setIsOpen(true)}
            onBlur={(event) => !event.currentTarget.contains(event.relatedTarget) && setIsOpen(false)}
        >
            <label className="flex h-8 cursor-text tablet:h-11 items-center gap-2 rounded-lg bg-white pr-1.5 pl-2.5 shadow-xs ring-1 ring-gray-950/10 focus-within:ring-2 focus-within:ring-primary-600 dark:bg-white/5 dark:ring-white/10 dark:focus-within:ring-primary-500">
                <Search className="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                <input
                    ref={field}
                    type="search"
                    autoComplete="off"
                    maxLength={LONGEST_QUERY}
                    value={query}
                    placeholder={t('search.field.placeholder')}
                    aria-label={t('search.field.label')}
                    className="min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-foreground shadow-none outline-none placeholder:text-gray-500 focus:ring-0 lg:text-sm dark:placeholder:text-gray-400 [&::-webkit-search-cancel-button]:hidden"
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setIsOpen(true);
                    }}
                    onClick={() => setIsOpen(true)}
                />
                <kbd className="rounded-md bg-gray-50 px-1.5 py-px font-sans text-[0.6875rem]/[1.125rem] font-medium text-gray-500 ring-1 ring-gray-950/6 dark:bg-white/10 dark:text-gray-400 dark:ring-white/10">{modifier}K</kbd>
            </label>
            {isOpen && found && (
                <div tabIndex={-1} className="absolute inset-x-0 top-full z-30 mt-2 max-h-[min(24rem,70dvh)] overflow-y-auto rounded-menu popover-surface">
                    <p role="status" className={cn(found.groups.length > 0 ? 'sr-only' : 'px-4 py-4 text-sm text-muted-foreground')}>
                        {found.message}
                    </p>
                    {found.groups.map(({ label, results }) => (
                        <section key={label} aria-label={label}>
                            <h3 className="sticky top-0 border-b border-(--border-subtle) bg-gray-50 px-4 py-2 text-sm font-semibold text-foreground capitalize dark:bg-gray-800">{label}</h3>
                            <ul className="divide-y divide-(--border-subtle)">
                                {results.map((result) => (
                                    <li key={result.url}>
                                        <a
                                            href={result.url}
                                            className="flex items-center gap-2 px-4 py-4 text-sm font-medium text-foreground outline-none hover:bg-muted focus-visible:bg-muted"
                                            onClick={() => {
                                                setQuery('');
                                                setIsOpen(false);
                                                onLeave();
                                            }}
                                        >
                                            <ResultIcon result={result} />
                                            <span className="min-w-0 wrap-anywhere">{result.name}</span>
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            )}
        </div>
    );
}

function ResultIcon({ result: { image, icon, isRound } }: { result: Result }) {
    if (image) {
        return <img src={image} alt="" className={cn('size-5 shrink-0 object-cover', isRound ? 'rounded-full' : 'rounded-[5px]')} />;
    }

    return (
        icon && (
            <span className={cn('flex size-5 shrink-0 items-center justify-center bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400', isRound ? 'rounded-full' : 'rounded-[5px]')}>
                <PathIcon d={icon} className="size-3" />
            </span>
        )
    );
}

function useFound(query: string) {
    const { url } = useFrame();
    const [found, setFound] = useState<Found | null>(null);

    useEffect(() => {
        if (!query) {
            setFound(null);

            return;
        }

        const reading = new AbortController();
        const read = async () => {
            try {
                setFound(await request<Found>(`${url}/search?q=${encodeURIComponent(query)}`, { signal: reading.signal }));
            } catch {
                if (!reading.signal.aborted) {
                    tellFailure();
                }
            }
        };
        const pause = setTimeout(() => void read(), TYPING_PAUSE);

        return () => {
            clearTimeout(pause);
            reading.abort();
        };
    }, [query, url]);

    return found;
}
