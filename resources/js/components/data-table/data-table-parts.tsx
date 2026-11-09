import { router } from '@inertiajs/react';
import type { ReactTable, RowData } from '@tanstack/react-table';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronLeft,
    ChevronRight,
    Search,
} from 'lucide-react';
import type { MouseEvent, ReactNode } from 'react';
import { Fragment, useId } from 'react';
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
import type { DataTableColumnMeta, DataTableFeatures } from './features';

export const PAGE_SIZES = [10, 25, 50, 100];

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

/** Clicks on these elements keep their own behaviour instead of opening the row. */
const INTERACTIVE =
    'a, button, input, label, select, textarea, [role="menuitem"], [role="checkbox"]';

type DataTableGridProps<TData extends RowData> = {
    table: ReactTable<DataTableFeatures, TData>;
    label: string;
    loading?: boolean;
    /** Dim the rows while a new page of data is on its way. */
    refreshing?: boolean;
    /**
     * Makes the whole row open this URL on click. Keep a real link in one of
     * the cells (usually the name) so keyboard and screen-reader users can open it too.
     */
    rowHref?: (row: TData) => string;
    /** Shown below the header when there are no rows. */
    empty?: ReactNode;
    /**
     * A heading row before the first row of each group (a date, say). Return
     * the heading when a row starts a new group, otherwise null.
     */
    groupHeader?: (row: TData, previous: TData | null) => ReactNode;
};

/**
 * The table itself: sortable headers, rows (or skeletons) and the empty state.
 */
export function DataTableGrid<TData extends RowData>({
    table,
    label,
    loading = false,
    refreshing = false,
    rowHref,
    empty,
    groupHeader,
}: DataTableGridProps<TData>) {
    const rows = table.getRowModel().rows;

    const openRow = (
        event: MouseEvent<HTMLTableRowElement>,
        href: string,
    ): void => {
        if ((event.target as HTMLElement).closest(INTERACTIVE)) {
            return;
        }

        if (window.getSelection()?.toString()) {
            return;
        }

        if (event.metaKey || event.ctrlKey) {
            window.open(href, '_blank', 'noopener');

            return;
        }

        router.visit(href);
    };

    return (
        <div className="overflow-hidden rounded-xl border bg-card shadow-soft">
            <Table
                aria-label={label}
                aria-busy={loading || refreshing || undefined}
            >
                <TableHeader>
                    {table.getHeaderGroups().map((headerGroup) => (
                        <TableRow
                            key={headerGroup.id}
                            className="hover:bg-transparent"
                        >
                            {headerGroup.headers.map((header) => {
                                const meta = header.column.columnDef.meta as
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
                                                    '-mx-2 inline-flex h-8 items-center gap-1.5 rounded-md px-2 transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none pointer-coarse:h-11',
                                                    sorted && 'text-foreground',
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
                                                        !sorted && 'opacity-40',
                                                    )}
                                                />
                                            </button>
                                        ) : (
                                            <table.FlexRender header={header} />
                                        )}
                                    </TableHead>
                                );
                            })}
                        </TableRow>
                    ))}
                </TableHeader>
                <TableBody
                    className={cn(
                        'transition-opacity duration-150',
                        refreshing && 'opacity-60',
                    )}
                >
                    {loading
                        ? Array.from({ length: 5 }, (_, index) => (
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
                        : rows.map((row, index) => {
                              const href = rowHref?.(row.original);
                              const heading = groupHeader?.(
                                  row.original,
                                  index > 0 ? rows[index - 1].original : null,
                              );

                              return (
                                  <Fragment key={row.id}>
                                      {heading && (
                                          <TableRow className="bg-muted/50 hover:bg-muted/50">
                                              <TableCell
                                                  colSpan={
                                                      table.getAllLeafColumns()
                                                          .length
                                                  }
                                                  className="py-2 font-semibold"
                                              >
                                                  {heading}
                                              </TableCell>
                                          </TableRow>
                                      )}
                                      <TableRow
                                          onClick={
                                              href
                                                  ? (event) =>
                                                        openRow(event, href)
                                                  : undefined
                                          }
                                          className={cn(
                                              href && 'cursor-pointer',
                                          )}
                                      >
                                          {row.getAllCells().map((cell) => (
                                              <TableCell
                                                  key={cell.id}
                                                  className={metaClasses(
                                                      cell.column.columnDef
                                                          .meta as
                                                          | DataTableColumnMeta
                                                          | undefined,
                                                  )}
                                              >
                                                  <table.FlexRender
                                                      cell={cell}
                                                  />
                                              </TableCell>
                                          ))}
                                      </TableRow>
                                  </Fragment>
                              );
                          })}
                </TableBody>
            </Table>

            {/* Outside the scroll area so it stays centred on narrow screens. */}
            {!loading && rows.length === 0 && empty}
        </div>
    );
}

type DataTableSearchProps = {
    value: string;
    onChange: (value: string) => void;
    placeholder?: string;
    className?: string;
};

export function DataTableSearch({
    value,
    onChange,
    placeholder,
    className,
}: DataTableSearchProps) {
    const { t } = useTranslation();
    const id = useId();

    return (
        <div className={cn('relative w-full sm:max-w-xs', className)}>
            <label htmlFor={id} className="sr-only">
                {t('table.search')}
            </label>
            <Search
                aria-hidden="true"
                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                id={id}
                type="search"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={placeholder ?? t('table.search_placeholder')}
                autoComplete="off"
                className="h-10 w-full rounded-lg border border-input bg-card ps-9 pe-3 text-sm shadow-xs transition-[border-color,box-shadow] duration-150 outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30 pointer-coarse:h-11 pointer-coarse:text-base"
            />
        </div>
    );
}

type DataTablePaginationProps = {
    /** Page sizes offered (defaults to 10, 25, 50, 100). */
    pageSizes?: readonly number[];
    from: number;
    to: number;
    total: number;
    page: number;
    pages: number;
    pageSize: number;
    onPageSizeChange: (size: number) => void;
    onPrevious: () => void;
    onNext: () => void;
    canPrevious: boolean;
    canNext: boolean;
};

export function DataTablePagination({
    pageSizes = PAGE_SIZES,
    from,
    to,
    total,
    page,
    pages,
    pageSize,
    onPageSizeChange,
    onPrevious,
    onNext,
    canPrevious,
    canNext,
}: DataTablePaginationProps) {
    const { t } = useTranslation();
    const id = useId();

    return (
        <div className="flex flex-wrap items-center gap-x-6 gap-y-3 text-sm text-muted-foreground">
            <p className="me-auto whitespace-nowrap tabular" aria-live="polite">
                {t('table.showing', {
                    from: formatNumber(from),
                    to: formatNumber(to),
                    total: formatNumber(total),
                })}
            </p>
            <div className="flex items-center gap-2">
                <span id={`${id}-page-size`} className="whitespace-nowrap">
                    {t('table.rows_per_page')}
                </span>
                <Select
                    value={String(pageSize)}
                    onValueChange={(value) => onPageSizeChange(Number(value))}
                >
                    <SelectTrigger
                        size="sm"
                        className="w-20 tabular"
                        aria-labelledby={`${id}-page-size`}
                    >
                        {/* Explicit text: Radix only mirrors the item label after the list has mounted. */}
                        <SelectValue>{pageSize}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        {pageSizes.map((size) => (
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
            <div className="flex items-center gap-2">
                <span className="whitespace-nowrap tabular">
                    {t('table.page_of', {
                        page: formatNumber(page),
                        pages: formatNumber(pages),
                    })}
                </span>
                <Button
                    variant="outline"
                    size="icon-sm"
                    onClick={onPrevious}
                    disabled={!canPrevious}
                >
                    <ChevronLeft
                        aria-hidden="true"
                        className="rtl:-scale-x-100"
                    />
                    <span className="sr-only">{t('table.previous_page')}</span>
                </Button>
                <Button
                    variant="outline"
                    size="icon-sm"
                    onClick={onNext}
                    disabled={!canNext}
                >
                    <ChevronRight
                        aria-hidden="true"
                        className="rtl:-scale-x-100"
                    />
                    <span className="sr-only">{t('table.next_page')}</span>
                </Button>
            </div>
        </div>
    );
}
