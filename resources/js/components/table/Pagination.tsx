import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useStrings } from '../../lib/strings';
import type { Rows } from './types';

type Props = { rows: Omit<Rows, 'data' | 'palettes'>; sizes: number[]; perPage: number; onPage: (page: number) => void; onPerPage: (perPage: number) => void };

export function Pagination({ rows, sizes, perPage, onPage, onPerPage }: Props) {
    const t = useStrings();
    const isFirst = rows.page <= 1;
    const isLast = rows.page >= rows.lastPage;

    const select = (
        <div className="fi-input-wrp-content-ctn">
            <select className="fi-select-input" value={perPage} onChange={(event) => onPerPage(Number(event.target.value))}>
                {sizes.map((size) => (
                    <option key={size} value={size}>
                        {size}
                    </option>
                ))}
            </select>
        </div>
    );

    return (
        <nav aria-label={t('ui.pagination')} className="fi-pagination">
            {!isFirst && (
                <button type="button" rel="prev" className="fi-btn fi-size-md fi-pagination-previous-btn" onClick={() => onPage(rows.page - 1)}>
                    {t('ui.previous')}
                </button>
            )}
            <span className="fi-pagination-overview">{rows.overview}</span>
            {rows.total > (sizes[0] ?? 0) && (
                <div className="fi-pagination-records-per-page-select-ctn">
                    <label className="fi-pagination-records-per-page-select fi-compact">
                        <div className="fi-input-wrp">{select}</div>
                        <span className="fi-sr-only">{t('ui.per_page')}</span>
                    </label>
                    <label className="fi-pagination-records-per-page-select">
                        <div className="fi-input-wrp">
                            <div className="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                                <span className="fi-input-wrp-label">{t('ui.per_page')}</span>
                            </div>
                            {select}
                        </div>
                    </label>
                </div>
            )}
            {!isLast && (
                <button type="button" rel="next" className="fi-btn fi-size-md fi-pagination-next-btn" onClick={() => onPage(rows.page + 1)}>
                    {t('ui.next')}
                </button>
            )}
            {rows.lastPage > 1 && (
                <ol className="fi-pagination-items">
                    {!isFirst && (
                        <li className="fi-pagination-item">
                            <button type="button" aria-label={t('ui.previous')} className="fi-pagination-item-btn" onClick={() => onPage(rows.page - 1)}>
                                <ChevronLeft className="fi-icon fi-size-md fi-pagination-item-icon" />
                            </button>
                        </li>
                    )}
                    {rows.pages.map((label, index) => {
                        const page = Number(label);
                        const isGap = Number.isNaN(page);

                        return (
                            <li key={isGap ? `gap-${index}` : page} className={`fi-pagination-item ${isGap ? 'fi-disabled' : ''} ${page === rows.page ? 'fi-active' : ''}`}>
                                <button
                                    type="button"
                                    disabled={isGap}
                                    aria-hidden={isGap || undefined}
                                    aria-current={page === rows.page ? 'page' : undefined}
                                    aria-label={isGap ? undefined : t('ui.go_to_page', { page })}
                                    className="fi-pagination-item-btn"
                                    onClick={() => onPage(page)}
                                >
                                    <span className="fi-pagination-item-label">{label}</span>
                                </button>
                            </li>
                        );
                    })}
                    {!isLast && (
                        <li className="fi-pagination-item">
                            <button type="button" aria-label={t('ui.next')} className="fi-pagination-item-btn" onClick={() => onPage(rows.page + 1)}>
                                <ChevronRight className="fi-icon fi-size-md fi-pagination-item-icon" />
                            </button>
                        </li>
                    )}
                </ol>
            )}
        </nav>
    );
}
