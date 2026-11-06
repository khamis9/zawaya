import { router } from '@inertiajs/react';
import type { RowData, SortingState, Updater } from '@tanstack/react-table';
import { useTable } from '@tanstack/react-table';
import type { LucideIcon } from 'lucide-react';
import { FilterX, Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { Paginated, TableState } from '@/types';
import {
    DataTableGrid,
    DataTablePagination,
    DataTableSearch,
} from './data-table-parts';
import { dataTableFeatures } from './features';
import type { DataTableColumn } from './features';

const ALL = '__all';
const SEARCH_DELAY = 300;

export type ServerTableFilter = {
    /** The `filter[key]` query parameter the server understands. */
    key: string;
    label: string;
    /** Text of the "no filter" choice, e.g. "All areas". */
    allLabel: string;
    options: ReadonlyArray<{ value: string; label: string }>;
};

type QueryChanges = Partial<{
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
    per_page: number;
    page: number;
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
    /** Extra controls at the end of the toolbar, such as a "New" button. */
    toolbar?: ReactNode;
    rowHref?: (row: TData) => string;
    getRowId?: (row: TData, index: number) => string;
    emptyIcon?: LucideIcon;
    emptyTitle?: string;
    emptyDescription?: ReactNode;
    emptyAction?: ReactNode;
};

function activeFilters(state: TableState): Record<string, string> {
    return Array.isArray(state.filters) ? {} : state.filters;
}

/**
 * A table whose search, sorting, filters and pagination run on the server
 * (App\Support\TableQuery). Every change is a GET visit that keeps the state in
 * the query string, so URLs can be shared and the back button restores the
 * previous view. Typing in the search box replaces the history entry instead
 * of adding one per keystroke.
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
    toolbar,
    rowHref,
    getRowId,
    emptyIcon,
    emptyTitle,
    emptyDescription,
    emptyAction,
}: ServerDataTableProps<TData>) {
    const { t } = useTranslation();
    const [search, setSearch] = useState(state.search);
    const [refreshing, setRefreshing] = useState(false);
    const lastSentSearch = useRef(state.search);
    const current = activeFilters(state);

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
                    preserveScroll: changes.page === undefined,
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
    const hasFilters = Object.keys(current).length > 0;

    const clearFilters = (): void =>
        visit({
            filters: Object.fromEntries(
                Object.keys(current).map((key) => [key, null]),
            ),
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

    return (
        <div className="space-y-4">
            <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                <DataTableSearch
                    value={search}
                    onChange={setSearch}
                    placeholder={searchPlaceholder}
                    className="lg:max-w-xs"
                />
                <div className="flex flex-wrap items-center gap-2 lg:ms-auto">
                    {filters.map((filter) => (
                        <Select
                            key={filter.key}
                            value={current[filter.key] ?? ALL}
                            onValueChange={(value) =>
                                visit({
                                    filters: {
                                        [filter.key]:
                                            value === ALL ? null : value,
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
                                    current[filter.key] &&
                                        'border-primary/60 bg-caramel-soft/50',
                                )}
                            >
                                <SelectValue>
                                    {filter.options.find(
                                        (option) =>
                                            option.value ===
                                            current[filter.key],
                                    )?.label ?? filter.allLabel}
                                </SelectValue>
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    {filter.allLabel}
                                </SelectItem>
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
                    ))}
                    {hasFilters && (
                        <Button variant="ghost" onClick={clearFilters}>
                            <FilterX aria-hidden="true" />
                            {t('table.clear_filters')}
                        </Button>
                    )}
                    {toolbar}
                </div>
            </div>

            <DataTableGrid
                table={table}
                label={label}
                refreshing={refreshing}
                rowHref={rowHref}
                empty={empty}
            />

            {meta.total > 0 && (
                <DataTablePagination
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
