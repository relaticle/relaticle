import { ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { useStrings } from '../lib/strings';
import { FrameLink } from './frame/FrameLink';
import { RecordChip } from './table/RecordChip';

export type RecordRow = { name: string; image: string | null; icon: string; isRound: boolean; end: string | null; url: string };

// The Search page and the Records page: one column of rows, from edge to edge on a phone.
export const PageColumn = ({ children }: { children: ReactNode }) => (
    <div className="px-4 py-3 sm:px-6 sm:py-6 lg:px-8">
        <div className="mx-auto max-w-2xl">{children}</div>
    </div>
);

export const PageList = ({ children }: { children: ReactNode }) => <ul className="-mx-4 divide-y divide-(--border-subtle) sm:mx-0">{children}</ul>;

export function PageRow({ href, icon, end, hasMore = false, children }: { href: string; icon?: ReactNode; end?: string | null; hasMore?: boolean; children: ReactNode }) {
    return (
        <FrameLink
            href={href}
            className="flex min-h-13 w-full items-center gap-3 px-4 py-2 text-base text-foreground outline-none active:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset dark:active:bg-white/5 [&>svg]:size-5 [&>svg]:shrink-0 [&>svg]:text-muted-foreground"
        >
            {icon}
            <span className="min-w-0 flex-1 truncate">{children}</span>
            {end && <span className="max-w-[40%] shrink-0 truncate text-sm text-muted-foreground tabular-nums">{end}</span>}
            {hasMore && <ChevronRight className="-mr-1 size-4! text-gray-400! dark:text-gray-500!" />}
        </FrameLink>
    );
}

export function PageSection({ heading, rows }: { heading: string; rows: RecordRow[] }) {
    return (
        <section aria-label={heading}>
            <h2 className="pt-6 pb-1 text-sm font-medium text-muted-foreground">{heading}</h2>
            <PageList>
                {rows.map(({ name, image, icon, isRound, end, url }) => (
                    <li key={url}>
                        <PageRow href={url} end={end}>
                            <RecordChip name={name} image={image} icon={icon} shape={isRound ? 'rounded-full' : 'rounded'} size="md" />
                        </PageRow>
                    </li>
                ))}
            </PageList>
        </section>
    );
}

export function LastOpened({ rows }: { rows: RecordRow[] }) {
    const t = useStrings();

    return rows.length > 0 && <PageSection heading={t('phone.recent')} rows={rows} />;
}
