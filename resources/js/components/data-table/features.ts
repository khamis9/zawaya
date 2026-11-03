import {
    columnFilteringFeature,
    createColumnHelper,
    createFilteredRowModel,
    createPaginatedRowModel,
    createSortedRowModel,
    filterFn_includesString,
    globalFilteringFeature,
    metaHelper,
    rowPaginationFeature,
    rowSortingFeature,
    sortFn_alphanumeric,
    sortFn_basic,
    sortFn_datetime,
    sortFn_text,
    tableFeatures,
} from '@tanstack/react-table';
import type { ColumnDef, RowData } from '@tanstack/react-table';

export type DataTableColumnMeta = {
    /** Align numbers and money to the end of the cell. */
    align?: 'start' | 'end';
    /** Hide the column below a breakpoint to keep phones readable. */
    hideBelow?: 'sm' | 'md' | 'lg';
    className?: string;
};

/**
 * The table features every DataTable registers: client-side sorting, a
 * global search and pagination. Kept at module scope so it stays stable.
 */
export const dataTableFeatures = tableFeatures({
    columnMeta: metaHelper<DataTableColumnMeta>(),
    columnFilteringFeature,
    globalFilteringFeature,
    filteredRowModel: createFilteredRowModel(),
    filterFns: { includesString: filterFn_includesString },
    rowSortingFeature,
    sortedRowModel: createSortedRowModel(),
    sortFns: {
        alphanumeric: sortFn_alphanumeric,
        basic: sortFn_basic,
        datetime: sortFn_datetime,
        text: sortFn_text,
    },
    rowPaginationFeature,
    paginatedRowModel: createPaginatedRowModel(),
});

export type DataTableFeatures = typeof dataTableFeatures;

// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type DataTableColumn<TData extends RowData> = ColumnDef<
    DataTableFeatures,
    TData,
    any
>;

/**
 * A typed column helper for DataTable columns.
 *
 * @example
 * const helper = createDataTableColumnHelper<Preform>();
 * const columns = helper.columns([helper.accessor('total', { header: ..., meta: { align: 'end' } })]);
 */
export function createDataTableColumnHelper<TData extends RowData>() {
    return createColumnHelper<DataTableFeatures, TData>();
}
