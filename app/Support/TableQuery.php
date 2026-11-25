<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Server-side list state for DataTable "server" mode: search, sorting, filters
 * and pagination read from the query string (?search=&sort=&direction=&filter[x]=&per_page=&page=),
 * plus the view (?view=) and optional columns (?columns=a,b) where a list declares them.
 *
 * Only whitelisted sort keys and filters are applied, so URL input never reaches SQL directly.
 *
 * @example
 * $table = TableQuery::for(Customer::query()->with('area'), $request)
 *     ->search(fn (Builder $query, string $term) => $query->search($term))
 *     ->sortable(['name' => 'search_name', 'created' => 'created_at'], default: 'created', direction: 'desc')
 *     ->filter('type', fn (Builder $query, string $value) => $query->where('type', $value), CustomerType::values());
 *
 * return Inertia::render('customers/index', [
 *     'customers' => CustomerResource::collection($table->paginate()),
 *     'table' => $table->state(),
 * ]);
 *
 * @template TModel of Model
 */
class TableQuery
{
    /** @var list<int> */
    public const array PER_PAGE = [10, 25, 50, 100];

    public const int DEFAULT_PER_PAGE = 25;

    /** @var (Closure(Builder<TModel>, string): mixed)|null */
    private ?Closure $search = null;

    /** @var array<string, string|Closure(Builder<TModel>, 'asc'|'desc'): mixed> */
    private array $sorts = [];

    private ?string $defaultSort = null;

    /** @var 'asc'|'desc' */
    private string $defaultDirection = 'asc';

    /** @var array<string, array{apply: Closure(Builder<TModel>, string): mixed, allowed: list<string>|null, default: string|null, search_default: string|null}> */
    private array $filters = [];

    /** @var list<int> */
    private array $perPageOptions = self::PER_PAGE;

    private int $defaultPerPage = self::DEFAULT_PER_PAGE;

    /** @var list<string> */
    private array $views = [];

    private ?string $defaultView = null;

    /** @var list<string> */
    private array $optionalColumns = [];

    /**
     * @param  Builder<TModel>  $query
     */
    public function __construct(private readonly Builder $query, private readonly Request $request) {}

    /**
     * @template TFor of Model
     *
     * @param  Builder<TFor>  $query
     * @return self<TFor>
     */
    public static function for(Builder $query, Request $request): self
    {
        return new self($query, $request);
    }

    /**
     * @param  Closure(Builder<TModel>, string): mixed  $callback
     * @return $this
     */
    public function search(Closure $callback): static
    {
        $this->search = $callback;

        return $this;
    }

    /**
     * @param  array<string, string|Closure(Builder<TModel>, 'asc'|'desc'): mixed>  $columns  sort key => column (or a closure receiving the direction)
     * @return $this
     */
    public function sortable(array $columns, string $default, string $direction = 'asc'): static
    {
        $this->sorts = $columns;
        $this->defaultSort = $default;
        $this->defaultDirection = $direction === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /**
     * @param  Closure(Builder<TModel>, string): mixed  $callback
     * @param  list<string>|null  $allowed  accepted values; null accepts any short string
     * @param  string|null  $default  applied when the URL doesn't set this filter (e.g. "on display")
     * @param  string|null  $searchDefault  applied instead of the default while a search term is typed and the URL
     *                                      doesn't set this filter (a search shouldn't be hidden by a default tab)
     * @return $this
     */
    public function filter(string $key, Closure $callback, ?array $allowed = null, ?string $default = null, ?string $searchDefault = null): static
    {
        $this->filters[$key] = ['apply' => $callback, 'allowed' => $allowed, 'default' => $default, 'search_default' => $searchDefault];

        return $this;
    }

    /**
     * A from/to filter pair on a date column, optionally on a related model.
     * Values that aren't yyyy-MM-dd dates are ignored.
     *
     * @return $this
     */
    public function dateRange(string $fromKey, string $toKey, string $column, ?string $relation = null): static
    {
        $filterFor = function (string $operator) use ($column, $relation): Closure {
            return function (Builder $query, string $value) use ($operator, $column, $relation): void {
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    return;
                }

                $relation === null
                    ? $query->whereDate($column, $operator, $value)
                    : $query->whereHas($relation, fn (Builder $related) => $related->whereDate($column, $operator, $value));
            };
        };

        return $this->filter($fromKey, $filterFor('>='))->filter($toKey, $filterFor('<='));
    }

    /**
     * Page sizes offered (card grids use multiples of 12 so rows fill up).
     *
     * @param  list<int>  $options
     * @return $this
     */
    public function perPage(array $options, int $default): static
    {
        $this->perPageOptions = $options;
        $this->defaultPerPage = in_array($default, $options, true) ? $default : $options[0];

        return $this;
    }

    /**
     * Ways the list can be shown (?view=grid|table).
     *
     * @param  list<string>  $views
     * @return $this
     */
    public function views(array $views, string $default): static
    {
        $this->views = $views;
        $this->defaultView = $default;

        return $this;
    }

    /**
     * Columns the table hides until asked for (?columns=a,b).
     *
     * @param  list<string>  $columns
     * @return $this
     */
    public function columns(array $columns): static
    {
        $this->optionalColumns = $columns;

        return $this;
    }

    /**
     * The query with the search and filters from the URL applied, before sorting
     * and paging. Useful for counting or grouping what the table shows.
     *
     * @return Builder<TModel>
     */
    public function filteredQuery(): Builder
    {
        $state = $this->state();
        $query = clone $this->query;

        if ($this->search !== null && $state['search'] !== '') {
            ($this->search)($query, $state['search']);
        }

        foreach ($state['filters'] as $key => $value) {
            ($this->filters[$key]['apply'])($query, $value);
        }

        return $query;
    }

    /**
     * Apply search, filters and sorting, then paginate (keeping the query string in links).
     *
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(): LengthAwarePaginator
    {
        $state = $this->state();

        return $this->sorted($this->filteredQuery(), $state)->paginate($state['per_page'])->withQueryString();
    }

    /**
     * The same rows as paginate() but all of them (up to a limit), for printing
     * what the screen shows.
     *
     * @return Collection<int, TModel>
     */
    public function rows(int $limit = 500): Collection
    {
        return $this->sorted($this->filteredQuery(), $this->state())->limit($limit)->get();
    }

    /**
     * @param  Builder<TModel>  $query
     * @param  array{sort: string|null, direction: 'asc'|'desc'}  $state
     * @return Builder<TModel>
     */
    private function sorted(Builder $query, array $state): Builder
    {
        if ($state['sort'] !== null) {
            $column = $this->sorts[$state['sort']];

            $column instanceof Closure
                ? $column($query, $state['direction'])
                : $query->orderBy($column, $state['direction']);
        }

        // A unique tie-breaker keeps pages stable when sort values repeat.
        return $query->orderBy($query->getModel()->getQualifiedKeyName(), $state['direction']);
    }

    /**
     * The sanitized table state, shared with the page so the UI mirrors the URL.
     *
     * `filters` holds the effective values (defaults included); `filter_defaults`
     * lets the UI tell a chosen filter from a default one.
     *
     * @return array{search: string, sort: string|null, direction: 'asc'|'desc', filters: array<string, string>, filter_defaults: array<string, string>, per_page: int, per_page_options: list<int>, view: string|null, columns: list<string>}
     */
    public function state(): array
    {
        $search = trim((string) $this->stringInput('search'));
        $sort = $this->stringInput('sort');
        $sort = $sort !== null && array_key_exists($sort, $this->sorts) ? $sort : $this->defaultSort;
        $direction = match ($this->stringInput('direction')) {
            'asc' => 'asc',
            'desc' => 'desc',
            default => $sort === $this->defaultSort ? $this->defaultDirection : 'asc',
        };
        $perPage = (int) $this->request->query('per_page', (string) $this->defaultPerPage);
        $view = $this->stringInput('view');

        return [
            'search' => mb_substr($search, 0, 100),
            'sort' => $sort,
            'direction' => $direction,
            'filters' => $this->activeFilters(),
            'filter_defaults' => array_filter(array_map(fn (array $filter): ?string => $this->defaultOf($filter, $search !== ''), $this->filters)),
            'per_page' => in_array($perPage, $this->perPageOptions, true) ? $perPage : $this->defaultPerPage,
            'per_page_options' => $this->perPageOptions,
            'view' => $view !== null && in_array($view, $this->views, true) ? $view : $this->defaultView,
            'columns' => array_values(array_intersect($this->optionalColumns, explode(',', (string) $this->stringInput('columns')))),
        ];
    }

    /**
     * Filters present in the URL with an accepted value, or their default.
     *
     * @return array<string, string>
     */
    private function activeFilters(): array
    {
        $input = $this->request->query('filter');
        $input = is_array($input) ? $input : [];
        $active = [];
        $searching = trim((string) $this->stringInput('search')) !== '';

        foreach ($this->filters as $key => $filter) {
            $value = $input[$key] ?? null;
            $accepted = is_string($value) && $value !== '' && mb_strlen($value) <= 100
                && ($filter['allowed'] === null || in_array($value, $filter['allowed'], true));

            if ($accepted) {
                $active[$key] = $value;
            } elseif (($default = $this->defaultOf($filter, $searching)) !== null) {
                $active[$key] = $default;
            }
        }

        return $active;
    }

    /**
     * The value a filter has when the URL doesn't set it: its default, or while
     * a search is typed its search default (so a default tab can't hide a match).
     *
     * @param  array{default: string|null, search_default: string|null}  $filter
     */
    private function defaultOf(array $filter, bool $searching): ?string
    {
        return $searching && $filter['search_default'] !== null ? $filter['search_default'] : $filter['default'];
    }

    private function stringInput(string $key): ?string
    {
        $value = $this->request->query($key);

        return is_string($value) ? $value : null;
    }
}
