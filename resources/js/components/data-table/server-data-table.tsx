import { router } from '@inertiajs/react';
import type { RowData, SortingState, Updater } from '@tanstack/react-table';
import { useTable } from '@tanstack/react-table';
import type { LucideIcon } from 'lucide-react';
import { Columns3, FilterX, LayoutGrid, Rows3, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { Paginated, TableState } from '@/types';
import {
    DataTableGrid,
    DataTablePagination,
    DataTableSearch,
} from './data-table-parts';
import { DateRangeFilter } from './date-range-filter';
import { dataTableFeatures } from './features';
import type { DataTableColumn } from './features';

const ALL = '__all';
const SEARCH_DELAY = 300;

export type ServerTableFilter = {
    /** The `filter[key]` query parameter the server understands. */
    key: string;
    label: string;
    /**
     * Text of the "no filter" choice, e.g. "All areas". Omit it for filters
     * with a server default (every choice is then an explicit option).
     */
    allLabel?: string;
    options: ReadonlyArray<{ value: string; label: string }>;
};

/** A from/to date filter (`filter[from]`, `filter[to]`; see TableQuery::dateRange). */
export type ServerDateRangeFilter = {
    from: string;
    to: string;
    label: string;
};

/** A filter shown as tabs above the table (e.g. a document's status). */
export type ServerTableTabs = {
    key: string;
    options: ReadonlyArray<{ value: string; label: string }>;
};

/** A way to order the card view (the table sorts by its headers). */
export type ServerSortOption = {
    label: string;
    sort: string;
    direction: 'asc' | 'desc';
};

type QueryChanges = Partial<{
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
    page: number;
    view: string;
    columns: string[];
    filters: Record<string, string | null>;
}>;

type ServerDataTableProps<TData extends RowData> = {
    /** Column ids must match the sort keys the controller allows. */
    columns: ReadonlyArray<DataTableColumn<TData>>;
    rows: Paginated<TData>;
    state: TableState;
    /** The index URL, e.g. `customers.index.url()`. */
    url: string;
    /** Props to reload on each change (the rows prop and `table`). */
    only: string[];
    label: string;
    searchPlaceholder?: string;
    filters?: ReadonlyArray<ServerTableFilter>;
    dateRanges?: ReadonlyArray<ServerDateRangeFilter>;
    tabs?: ServerTableTabs;
    /** Extra controls at the end of the toolbar, such as a "New" button. */
    toolbar?: ReactNode;
    rowHref?: (row: TData) => string;
    getRowId?: (row: TData, index: number) => string;
    /**
     * Render the rows as cards. Adds a cards/table toggle, kept in the URL as
     * `?view=grid|table` (the controller declares the views).
     */
    grid?: (rows: TData[]) => ReactNode;
    /** A heading row where a new group starts in the table view (see DataTableGrid). */
    groupHeader?: (row: TData, previous: TData | null) => ReactNode;
    /** Orderings offered in the card view. */
    sortOptions?: ReadonlyArray<ServerSortOption>;
    /**
     * Columns hidden until switched on, kept in the URL as `?columns=a,b` (the
     * controller declares them; the page adds the ones in `state.columns`).
     */
    columnOptions?: ReadonlyArray<{ key: string; label: string }>;
    emptyIcon?: LucideIcon;
    emptyTitle?: string;
    emptyDescription?: ReactNode;
    emptyAction?: ReactNode;
};

function record(value: Record<string, string> | []): Record<string, string> {
    return Array.isArray(value) ? {} : value;
}

/**
 * A table (or card grid) whose search, sorting, filters and pagination run on
 * the server (App\Support\TableQuery). Every change is a GET visit that keeps
 * the state in the query string, so URLs can be shared and the back button
 * restores the previous view. Typing in the search box replaces the history
 * entry instead of adding one per keystroke.
 */
export function ServerDataTable<TData extends RowData>({
    columns,
    rows,
    state,
    url,
    only,
    label,
    searchPlaceholder,
    filters = [],
    dateRanges = [],
    tabs,
    toolbar,
    rowHref,
    getRowId,
    grid,
    groupHeader,
    sortOptions = [],
    columnOptions = [],
    emptyIcon,
    emptyTitle,
    emptyDescription,
    emptyAction,
}: ServerDataTableProps<TData>) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(state.search);
    const [refreshing, setRefreshing] = useState(false);
    const lastSentSearch = useRef(state.search);
    const current = record(state.filters);
    const defaults = record(state.filter_defaults);
    const view = grid ? (state.view ?? 'grid') : 'table';

    const visit = useCallback(
        (changes: QueryChanges, { replace = false } = {}): void => {
            const params = new URLSearchParams(window.location.search);
            const set = (
                key: string,
                value: string | number | null | undefined,
            ): void => {
                if (value === null || value === undefined || value === '') {
                    params.delete(key);
                } else {
                    params.set(key, String(value));
                }
            };

            if (changes.search !== undefined) {
                set('search', changes.search.trim());
            }

            if (changes.sort !== undefined) {
                set('sort', changes.sort);
                set('direction', changes.direction);
            }

            if (changes.per_page !== undefined) {
                set('per_page', changes.per_page);
            }

            if (changes.view !== undefined) {
                set('view', changes.view);
            }

            if (changes.columns !== undefined) {
                set('columns', changes.columns.join(','));
            }

            for (const [key, value] of Object.entries(changes.filters ?? {})) {
                set(`filter[${key}]`, value);
            }

            // Any change other than paging starts again from the first page.
            set(
                'page',
                changes.page !== undefined && changes.page > 1
                    ? changes.page
                    : null,
            );

            const query = params.toString();

            router.get(
                query ? `${url}?${query}` : url,
                {},
                {
                    only,
                    replace,
                    preserveState: true,
                    // Switching a column on keeps the page, and the place.
                    preserveScroll:
                        changes.page === undefined ||
                        changes.columns !== undefined,
                    onStart: () => setRefreshing(true),
                    onFinish: () => setRefreshing(false),
                },
            );
        },
        [only, url],
    );

    // Debounced search; the history entry is replaced, not pushed.
    useEffect(() => {
        if (search.trim() === lastSentSearch.current.trim()) {
            return;
        }

        const timeout = window.setTimeout(() => {
            lastSentSearch.current = search;
            visit({ search }, { replace: true });
        }, SEARCH_DELAY);

        return () => window.clearTimeout(timeout);
    }, [search, visit]);

    // Back/forward navigation brings a different search: show it in the box.
    useEffect(() => {
        if (state.search.trim() !== lastSentSearch.current.trim()) {
            lastSentSearch.current = state.search;
            setSearch(state.search);
        }
    }, [state.search]);

    const sorting: SortingState = state.sort
        ? [{ id: state.sort, desc: state.direction === 'desc' }]
        : [];

    const table = useTable({
        features: dataTableFeatures,
        columns,
        data: rows.data,
        getRowId,
        manualSorting: true,
        manualPagination: true,
        enableMultiSort: false,
        enableSortingRemoval: false,
        state: { sorting },
        onSortingChange: (updater: Updater<SortingState>) => {
            const next =
                typeof updater === 'function' ? updater(sorting) : updater;
            const column = next[0];

            if (column) {
                visit({
                    sort: column.id,
                    direction: column.desc ? 'desc' : 'asc',
                });
            }
        },
    });

    const { meta } = rows;
    const hasSearch = state.search !== '';
    // A filter only counts as chosen when it differs from its default. Tabs
    // are places rather than filters, so "Clear filters" leaves them alone.
    const chosen = Object.keys(current).filter(
        (key) => current[key] !== defaults[key] && key !== tabs?.key,
    );
    const hasFilters = chosen.length > 0;

    const clearFilters = (): void =>
        visit({
            filters: Object.fromEntries(chosen.map((key) => [key, null])),
        });

    const empty = hasSearch ? (
        <EmptyState
            variant="plain"
            icon={Search}
            title={t('table.no_results_title')}
            description={t('table.no_results_description', {
                query: state.search,
            })}
            action={
                <Button
                    variant="outline"
                    onClick={() => {
                        lastSentSearch.current = '';
                        setSearch('');
                        visit({ search: '' }, { replace: true });
                    }}
                >
                    {t('table.clear_search')}
                </Button>
            }
        />
    ) : hasFilters ? (
        <EmptyState
            variant="plain"
            icon={FilterX}
            title={t('table.no_results_title')}
            description={t('table.no_results_filtered')}
            action={
                <Button variant="outline" onClick={clearFilters}>
                    {t('table.clear_filters')}
                </Button>
            }
        />
    ) : (
        <EmptyState
            variant="plain"
            icon={emptyIcon}
            title={emptyTitle ?? t('table.empty_title')}
            description={emptyDescription ?? t('table.empty_description')}
            action={emptyAction}
        />
    );

    const currentSort = sortOptions.find(
        (option) =>
            option.sort === state.sort && option.direction === state.direction,
    );

    return (
        <div className="space-y-4">
            {tabs && (
                <div className="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
                    <Tabs
                        value={current[tabs.key] ?? defaults[tabs.key] ?? ''}
                        onValueChange={(next) =>
                            visit({
                                filters: {
                                    [tabs.key]:
                                        next === defaults[tabs.key]
                                            ? null
                                            : next,
                                },
                            })
                        }
                    >
                        <TabsList aria-label={label}>
                            {tabs.options.map((option) => (
                                <TabsTrigger
                                    key={option.value}
                                    value={option.value}
                                    className="flex-none px-3.5"
                                >
                                    {option.label}
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                </div>
            )}

            <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                <DataTableSearch
                    value={search}
                    onChange={setSearch}
                    placeholder={searchPlaceholder}
                    className="lg:max-w-xs"
                />
                <div className="flex flex-wrap items-center gap-2 lg:ms-auto">
                    {filters.map((filter) => {
                        const value = current[filter.key];
                        const isChosen =
                            value !== undefined &&
                            value !== defaults[filter.key];

                        return (
                            <Select
                                key={filter.key}
                                value={value ?? ALL}
                                onValueChange={(next) =>
                                    visit({
                                        filters: {
                                            [filter.key]:
                                                next === ALL ||
                                                next === defaults[filter.key]
                                                    ? null
                                                    : next,
                                        },
                                    })
                                }
                            >
                                <SelectTrigger
                                    aria-label={t('table.filter_by', {
                                        name: filter.label,
                                    })}
                                    className={cn(
                                        'min-w-36 flex-1 sm:flex-none',
                                        isChosen &&
                                            'border-primary/60 bg-caramel-soft/50',
                                    )}
                                >
                                    <SelectValue>
                                        {filter.options.find(
                                            (option) => option.value === value,
                                        )?.label ?? filter.allLabel}
                                    </SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    {filter.allLabel !== undefined && (
                                        <SelectItem value={ALL}>
                                            {filter.allLabel}
                                        </SelectItem>
                                    )}
                                    {filter.options.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        );
                    })}
                    {dateRanges.map((range) => (
                        <DateRangeFilter
                            key={range.from}
                            label={range.label}
                            from={current[range.from] ?? null}
                            to={current[range.to] ?? null}
                            onChange={(from, to) =>
                                visit({
                                    filters: {
                                        [range.from]: from,
                                        [range.to]: to,
                                    },
                                })
                            }
                        />
                    ))}
                    {view === 'grid' && sortOptions.length > 0 && (
                        <Select
                            value={
                                currentSort
                                    ? `${currentSort.sort}:${currentSort.direction}`
                                    : undefined
                            }
                            onValueChange={(next) => {
                                const [sort, direction] = next.split(':');
                                visit({
                                    sort,
                                    direction:
                                        direction === 'desc' ? 'desc' : 'asc',
                                });
                            }}
                        >
                            <SelectTrigger
                                aria-label={t('table.sort_by')}
                                className="min-w-36 flex-1 sm:flex-none"
                            >
                                <SelectValue placeholder={t('table.sort_by')}>
                                    {currentSort?.label}
                                </SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                {sortOptions.map((option) => (
                                    <SelectItem
                                        key={`${option.sort}:${option.direction}`}
                                        value={`${option.sort}:${option.direction}`}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                    {hasFilters && (
                        <Button variant="ghost" onClick={clearFilters}>
                            <FilterX aria-hidden="true" />
                            {t('table.clear_filters')}
                        </Button>
                    )}
                    {columnOptions.length > 0 && view === 'table' && (
                        <DropdownMenu modal={false}>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="outline"
                                    data-test="table-columns"
                                >
                                    <Columns3 aria-hidden="true" />
                                    {t('table.columns')}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {columnOptions.map((option) => (
                                    <DropdownMenuCheckboxItem
                                        key={option.key}
                                        checked={state.columns.includes(
                                            option.key,
                                        )}
                                        onCheckedChange={(checked) =>
                                            visit({
                                                columns: checked
                                                    ? [
                                                          ...state.columns,
                                                          option.key,
                                                      ]
                                                    : state.columns.filter(
                                                          (key) =>
                                                              key !==
                                                              option.key,
                                                      ),
                                                page: meta.current_page,
                                            })
                                        }
                                    >
                                        {option.label}
                                    </DropdownMenuCheckboxItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {grid && (
                        <ToggleGroup
                            type="single"
                            variant="outline"
                            size="lg"
                            value={view}
                            onValueChange={(next) =>
                                next && next !== view && visit({ view: next })
                            }
                            aria-label={t('table.view_label')}
                        >
                            <ToggleGroupItem
                                value="grid"
                                aria-label={t('table.view_grid')}
                                title={t('table.view_grid')}
                            >
                                <LayoutGrid aria-hidden="true" />
                            </ToggleGroupItem>
                            <ToggleGroupItem
                                value="table"
                                aria-label={t('table.view_table')}
                                title={t('table.view_table')}
                            >
                                <Rows3 aria-hidden="true" />
                            </ToggleGroupItem>
                        </ToggleGroup>
                    )}
                    {toolbar}
                </div>
            </div>

            {view === 'grid' && grid ? (
                <div
                    aria-busy={refreshing || undefined}
                    className={cn(
                        'transition-opacity duration-150',
                        refreshing && 'opacity-60',
                    )}
                >
                    {rows.data.length > 0 ? (
                        grid(rows.data)
                    ) : (
                        <div className="rounded-xl border bg-card shadow-soft">
                            {empty}
                        </div>
                    )}
                </div>
            ) : (
                <DataTableGrid
                    table={table}
                    label={label}
                    refreshing={refreshing}
                    rowHref={rowHref}
                    empty={empty}
                    groupHeader={groupHeader}
                />
            )}

            {meta.total > 0 && (
                <DataTablePagination
                    pageSizes={state.per_page_options}
                    from={meta.from ?? 0}
                    to={meta.to ?? 0}
                    total={meta.total}
                    page={meta.current_page}
                    pages={Math.max(meta.last_page, 1)}
                    pageSize={meta.per_page}
                    onPageSizeChange={(size) => visit({ per_page: size })}
                    onPrevious={() => visit({ page: meta.current_page - 1 })}
                    onNext={() => visit({ page: meta.current_page + 1 })}
                    canPrevious={meta.current_page > 1}
                    canNext={meta.current_page < meta.last_page}
                />
            )}
        </div>
    );
}
