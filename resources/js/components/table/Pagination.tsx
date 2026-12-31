import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { useStrings } from '../../lib/strings';
import type { Rows } from './types';

type Props = { rows: Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'>; sizes: number[]; perPage: number; onPage: (page: number) => void; onPerPage: (perPage: number) => void; className?: string };

export function Pagination({ rows, sizes, perPage, onPage, onPerPage, className }: Props) {
    const t = useStrings();
    const isFirst = rows.page <= 1;
    const isLast = rows.page >= rows.lastPage;
    const hasPages = rows.lastPage > 1;
    const hasSizes = rows.total > (sizes[0] ?? 0);

    if (!hasPages && !hasSizes) {
        return null;
    }

    return (
        <nav aria-label={t('ui.pagination')} className={cn('@container px-6 py-3 max-sm:px-4', !hasPages && 'max-sm:hidden', className)}>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-x-3 max-sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                {!isFirst && (
                    <Button variant="outline" size="lg" rel="prev" className="justify-self-start max-sm:h-11 @4xl:hidden" onClick={() => onPage(rows.page - 1)}>
                        {t('ui.previous')}
                    </Button>
                )}
                <span className="text-sm font-medium text-gray-700 max-sm:col-start-2 max-sm:text-center max-sm:font-normal max-sm:text-pretty max-sm:text-muted-foreground sm:hidden sm:@4xl:inline dark:text-gray-200">{rows.overview}</span>
                {hasSizes && (
                    <label className="col-start-2 flex items-center gap-2 justify-self-center text-sm text-muted-foreground max-sm:hidden">
                        <span className="sr-only @md:not-sr-only">{t('ui.per_page')}</span>
                        <NativeSelect value={perPage} onChange={(event) => onPerPage(Number(event.target.value))}>
                            {sizes.map((size) => (
                                <NativeSelectOption key={size} value={size}>
                                    {size}
                                </NativeSelectOption>
                            ))}
                        </NativeSelect>
                    </label>
                )}
                {!isLast && (
                    <Button variant="outline" size="lg" rel="next" className="col-start-3 justify-self-end max-sm:h-11 @4xl:hidden" onClick={() => onPage(rows.page + 1)}>
                        {t('ui.next')}
                    </Button>
                )}
                {hasPages && (
                    <ol className="col-start-3 hidden items-center gap-1 justify-self-end @4xl:flex">
                        {!isFirst && (
                            <Item label={t('ui.previous')} onClick={() => onPage(rows.page - 1)}>
                                <ChevronLeft />
                            </Item>
                        )}
                        {rows.pages.map((label, index) => {
                            const page = Number(label);

                            return Number.isNaN(page) ? (
                                <li key={`gap-${index}`} aria-hidden="true" className="w-8 text-center text-sm text-muted-foreground">
                                    {label}
                                </li>
                            ) : (
                                <Item key={page} label={t('ui.go_to_page', { page })} isCurrent={page === rows.page} onClick={() => onPage(page)}>
                                    {label}
                                </Item>
                            );
                        })}
                        {!isLast && (
                            <Item label={t('ui.next')} onClick={() => onPage(rows.page + 1)}>
                                <ChevronRight />
                            </Item>
                        )}
                    </ol>
                )}
            </div>
        </nav>
    );
}

const Item = ({ label, isCurrent = false, onClick, children }: { label: string; isCurrent?: boolean; onClick: () => void; children: ReactNode }) => (
    <li>
        <Button variant={isCurrent ? 'outline' : 'ghost'} aria-label={label} aria-current={isCurrent ? 'page' : undefined} className="min-w-8 px-2 tabular-nums" onClick={onClick}>
            {children}
        </Button>
    </li>
);
