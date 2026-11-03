import type { RowData } from '@tanstack/react-table';
import { useTable } from '@tanstack/react-table';
import type { LucideIcon } from 'lucide-react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Search,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useId, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTranslation } from '@/hooks/use-translation';
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dataTableFeatures } from './features';
import type { DataTableColumn, DataTableColumnMeta } from './features';

const PAGE_SIZES = [10, 25, 50, 100];

const hideBelowClasses: Record<
    NonNullable<DataTableColumnMeta['hideBelow']>,
    string
> = {
    sm: 'hidden sm:table-cell',
    md: 'hidden md:table-cell',
    lg: 'hidden lg:table-cell',
};

function metaClasses(meta: DataTableColumnMeta | undefined): string {
    return cn(
        meta?.align === 'end' && 'text-end',
        meta?.hideBelow && hideBelowClasses[meta.hideBelow],
        meta?.className,
    );
}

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
};

/**
 * Sortable, searchable, paginated table for client-side data.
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
}: DataTableProps<TData>) {
    const { t } = useTranslation();
    const searchId = useId();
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
    const rows = table.getRowModel().rows;
    const pageCount = Math.max(table.getPageCount(), 1);
    const firstRow = totalRows === 0 ? 0 : pageIndex * currentPageSize + 1;
    const lastRow = Math.min((pageIndex + 1) * currentPageSize, totalRows);
    const isFiltering = search.trim() !== '';
    const columnCount = table.getAllLeafColumns().length;

    const showToolbar = searchable || toolbar;

    return (
        <div className="space-y-4">
            {showToolbar && (
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    {searchable && (
                        <div className="relative w-full sm:max-w-xs">
                            <label htmlFor={searchId} className="sr-only">
                                {t('table.search')}
                            </label>
                            <Search
                                aria-hidden="true"
                                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                id={searchId}
                                type="search"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder={
                                    searchPlaceholder ??
                                    t('table.search_placeholder')
                                }
                                className="h-10 w-full rounded-lg border border-input bg-card ps-9 pe-3 text-sm shadow-xs transition-[border-color,box-shadow] duration-150 outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30 pointer-coarse:h-11"
                            />
                        </div>
                    )}
                    {toolbar && (
                        <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                            {toolbar}
                        </div>
                    )}
                </div>
            )}

            <div className="overflow-hidden rounded-xl border bg-card shadow-soft">
                <Table aria-label={label} aria-busy={loading || undefined}>
                    <TableHeader>
                        {table.getHeaderGroups().map((headerGroup) => (
                            <TableRow
                                key={headerGroup.id}
                                className="hover:bg-transparent"
                            >
                                {headerGroup.headers.map((header) => {
                                    const meta = header.column.columnDef
                                        .meta as
                                        | DataTableColumnMeta
                                        | undefined;
                                    const sorted = header.column.getIsSorted();
                                    const canSort = header.column.getCanSort();
                                    const SortIcon =
                                        sorted === 'asc'
                                            ? ArrowUp
                                            : sorted === 'desc'
                                              ? ArrowDown
                                              : ArrowUpDown;

                                    return (
                                        <TableHead
                                            key={header.id}
                                            aria-sort={
                                                sorted === 'asc'
                                                    ? 'ascending'
                                                    : sorted === 'desc'
                                                      ? 'descending'
                                                      : undefined
                                            }
                                            className={metaClasses(meta)}
                                        >
                                            {header.isPlaceholder ? null : canSort ? (
                                                <button
                                                    type="button"
                                                    onClick={header.column.getToggleSortingHandler()}
                                                    className={cn(
                                                        '-mx-2 inline-flex h-8 items-center gap-1.5 rounded-md px-2 transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none',
                                                        sorted &&
                                                            'text-foreground',
                                                        meta?.align === 'end' &&
                                                            'flex-row-reverse',
                                                    )}
                                                >
                                                    <table.FlexRender
                                                        header={header}
                                                    />
                                                    <SortIcon
                                                        aria-hidden="true"
                                                        className={cn(
                                                            'size-3.5',
                                                            !sorted &&
                                                                'opacity-40',
                                                        )}
                                                    />
                                                </button>
                                            ) : (
                                                <table.FlexRender
                                                    header={header}
                                                />
                                            )}
                                        </TableHead>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableHeader>
                    <TableBody>
                        {loading ? (
                            Array.from({ length: 5 }, (_, index) => (
                                <TableRow
                                    key={`skeleton-${index}`}
                                    className="hover:bg-transparent"
                                >
                                    {table.getAllLeafColumns().map((column) => (
                                        <TableCell
                                            key={column.id}
                                            className={metaClasses(
                                                column.columnDef.meta as
                                                    | DataTableColumnMeta
                                                    | undefined,
                                            )}
                                        >
                                            <Skeleton className="h-4 w-full max-w-32" />
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))
                        ) : rows.length > 0 ? (
                            rows.map((row) => (
                                <TableRow key={row.id}>
                                    {row.getAllCells().map((cell) => (
                                        <TableCell
                                            key={cell.id}
                                            className={metaClasses(
                                                cell.column.columnDef.meta as
                                                    | DataTableColumnMeta
                                                    | undefined,
                                            )}
                                        >
                                            <table.FlexRender cell={cell} />
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))
                        ) : (
                            <TableRow className="hover:bg-transparent">
                                <TableCell
                                    colSpan={columnCount}
                                    className="h-auto p-0 whitespace-normal"
                                >
                                    {isFiltering ? (
                                        <EmptyState
                                            variant="plain"
                                            icon={Search}
                                            title={t('table.no_results_title')}
                                            description={t(
                                                'table.no_results_description',
                                                { query: search.trim() },
                                            )}
                                            action={
                                                <Button
                                                    variant="outline"
                                                    onClick={() =>
                                                        setSearch('')
                                                    }
                                                >
                                                    {t('table.clear_search')}
                                                </Button>
                                            }
                                        />
                                    ) : (
                                        <EmptyState
                                            variant="plain"
                                            icon={emptyIcon}
                                            title={
                                                emptyTitle ??
                                                t('table.empty_title')
                                            }
                                            description={
                                                emptyDescription ??
                                                t('table.empty_description')
                                            }
                                            action={emptyAction}
                                        />
                                    )}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

            {!loading && totalRows > 0 && (
                <div className="flex flex-col gap-3 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                    <p className="tabular" aria-live="polite">
                        {t('table.showing', {
                            from: formatNumber(firstRow),
                            to: formatNumber(lastRow),
                            total: formatNumber(totalRows),
                        })}
                    </p>
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <div className="flex items-center gap-2">
                            <span id={`${searchId}-page-size`}>
                                {t('table.rows_per_page')}
                            </span>
                            <Select
                                value={String(currentPageSize)}
                                onValueChange={(value) =>
                                    table.setPageSize(Number(value))
                                }
                            >
                                <SelectTrigger
                                    size="sm"
                                    className="w-20 tabular"
                                    aria-labelledby={`${searchId}-page-size`}
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {PAGE_SIZES.map((size) => (
                                        <SelectItem
                                            key={size}
                                            value={String(size)}
                                            className="tabular"
                                        >
                                            {size}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <span className="tabular">
                            {t('table.page_of', {
                                page: formatNumber(pageIndex + 1),
                                pages: formatNumber(pageCount),
                            })}
                        </span>
                        <div className="flex items-center gap-1">
                            <Button
                                variant="outline"
                                size="icon-sm"
                                onClick={() => table.previousPage()}
                                disabled={!table.getCanPreviousPage()}
                            >
                                <ChevronLeft
                                    aria-hidden="true"
                                    className="rtl:-scale-x-100"
                                />
                                <span className="sr-only">
                                    {t('table.previous_page')}
                                </span>
                            </Button>
                            <Button
                                variant="outline"
                                size="icon-sm"
                                onClick={() => table.nextPage()}
                                disabled={!table.getCanNextPage()}
                            >
                                <ChevronRight
                                    aria-hidden="true"
                                    className="rtl:-scale-x-100"
                                />
                                <span className="sr-only">
                                    {t('table.next_page')}
                                </span>
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
