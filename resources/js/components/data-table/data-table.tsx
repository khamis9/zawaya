import type { RowData } from '@tanstack/react-table';
import { useTable } from '@tanstack/react-table';
import type { LucideIcon } from 'lucide-react';
import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import {
    DataTableGrid,
    DataTablePagination,
    DataTableSearch,
} from './data-table-parts';
import { dataTableFeatures } from './features';
import type { DataTableColumn } from './features';

type DataTableProps<TData extends RowData> = {
    /** Keep columns stable (module scope or useMemo). */
    columns: ReadonlyArray<DataTableColumn<TData>>;
    data: TData[];
    /** Accessible name for the table. */
    label: string;
    searchable?: boolean;
    searchPlaceholder?: string;
    /** Extra controls shown beside the search (filters, a "New" button…). */
    toolbar?: ReactNode;
    loading?: boolean;
    pageSize?: number;
    emptyIcon?: LucideIcon;
    emptyTitle?: string;
    emptyDescription?: ReactNode;
    emptyAction?: ReactNode;
    getRowId?: (row: TData, index: number) => string;
    rowHref?: (row: TData) => string;
};

/**
 * Sortable, searchable, paginated table for data that is already on the page
 * (short lists). Lists that grow use `ServerDataTable`, which asks the server
 * for one page at a time.
 *
 * Numbers use tabular digits; set `meta.align: 'end'` for money and
 * `meta.hideBelow` to drop secondary columns on small screens.
 */
export function DataTable<TData extends RowData>({
    columns,
    data,
    label,
    searchable = true,
    searchPlaceholder,
    toolbar,
    loading = false,
    pageSize = 10,
    emptyIcon,
    emptyTitle,
    emptyDescription,
    emptyAction,
    getRowId,
    rowHref,
}: DataTableProps<TData>) {
    const { t } = useTranslation();
    const [search, setSearch] = useState('');

    const table = useTable({
        features: dataTableFeatures,
        columns,
        data,
        getRowId,
        globalFilterFn: 'includesString',
        initialState: {
            pagination: { pageIndex: 0, pageSize },
        },
    });

    useEffect(() => {
        const timeout = window.setTimeout(
            () => table.setGlobalFilter(search),
            200,
        );

        return () => window.clearTimeout(timeout);
    }, [search, table]);

    const { pageIndex, pageSize: currentPageSize } = table.state.pagination;
    const totalRows = table.getRowCount();
    const isFiltering = search.trim() !== '';

    return (
        <div className="space-y-4">
            {(searchable || toolbar) && (
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    {searchable && (
                        <DataTableSearch
                            value={search}
                            onChange={setSearch}
                            placeholder={searchPlaceholder}
                        />
                    )}
                    {toolbar && (
                        <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                            {toolbar}
                        </div>
                    )}
                </div>
            )}

            <DataTableGrid
                table={table}
                label={label}
                loading={loading}
                rowHref={rowHref}
                empty={
                    isFiltering ? (
                        <EmptyState
                            variant="plain"
                            icon={Search}
                            title={t('table.no_results_title')}
                            description={t('table.no_results_description', {
                                query: search.trim(),
                            })}
                            action={
                                <Button
                                    variant="outline"
                                    onClick={() => setSearch('')}
                                >
                                    {t('table.clear_search')}
                                </Button>
                            }
                        />
                    ) : (
                        <EmptyState
                            variant="plain"
                            icon={emptyIcon}
                            title={emptyTitle ?? t('table.empty_title')}
                            description={
                                emptyDescription ?? t('table.empty_description')
                            }
                            action={emptyAction}
                        />
                    )
                }
            />

            {!loading && totalRows > 0 && (
                <DataTablePagination
                    from={pageIndex * currentPageSize + 1}
                    to={Math.min((pageIndex + 1) * currentPageSize, totalRows)}
                    total={totalRows}
                    page={pageIndex + 1}
                    pages={Math.max(table.getPageCount(), 1)}
                    pageSize={currentPageSize}
                    onPageSizeChange={(size) => table.setPageSize(size)}
                    onPrevious={() => table.previousPage()}
                    onNext={() => table.nextPage()}
                    canPrevious={table.getCanPreviousPage()}
                    canNext={table.getCanNextPage()}
                />
            )}
        </div>
    );
}
