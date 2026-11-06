<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Server-side list state for DataTable "server" mode: search, sorting, filters
 * and pagination read from the query string (?search=&sort=&direction=&filter[x]=&per_page=&page=).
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

    /** @var array<string, array{apply: Closure(Builder<TModel>, string): mixed, allowed: list<string>|null}> */
    private array $filters = [];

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
     * @return $this
     */
    public function filter(string $key, Closure $callback, ?array $allowed = null): static
    {
        $this->filters[$key] = ['apply' => $callback, 'allowed' => $allowed];

        return $this;
    }

    /**
     * Apply search, filters and sorting, then paginate (keeping the query string in links).
     *
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(): LengthAwarePaginator
    {
        $state = $this->state();
        $query = $this->query;

        if ($this->search !== null && $state['search'] !== '') {
            ($this->search)($query, $state['search']);
        }

        foreach ($state['filters'] as $key => $value) {
            ($this->filters[$key]['apply'])($query, $value);
        }

        if ($state['sort'] !== null) {
            $column = $this->sorts[$state['sort']];

            $column instanceof Closure
                ? $column($query, $state['direction'])
                : $query->orderBy($column, $state['direction']);
        }

        // A unique tie-breaker keeps pages stable when sort values repeat.
        $query->orderBy($query->getModel()->getQualifiedKeyName(), $state['direction']);

        return $query->paginate($state['per_page'])->withQueryString();
    }

    /**
     * The sanitized table state, shared with the page so the UI mirrors the URL.
     *
     * @return array{search: string, sort: string|null, direction: 'asc'|'desc', filters: array<string, string>, per_page: int}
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
        $perPage = (int) $this->request->query('per_page', (string) self::DEFAULT_PER_PAGE);

        return [
            'search' => mb_substr($search, 0, 100),
            'sort' => $sort,
            'direction' => $direction,
            'filters' => $this->activeFilters(),
            'per_page' => in_array($perPage, self::PER_PAGE, true) ? $perPage : self::DEFAULT_PER_PAGE,
        ];
    }

    /**
     * Filters present in the URL with an accepted value.
     *
     * @return array<string, string>
     */
    private function activeFilters(): array
    {
        $input = $this->request->query('filter');
        $active = [];

        if (! is_array($input)) {
            return $active;
        }

        foreach ($this->filters as $key => $filter) {
            $value = $input[$key] ?? null;

            if (! is_string($value) || $value === '' || mb_strlen($value) > 100) {
                continue;
            }

            if ($filter['allowed'] !== null && ! in_array($value, $filter['allowed'], true)) {
                continue;
            }

            $active[$key] = $value;
        }

        return $active;
    }

    private function stringInput(string $key): ?string
    {
        $value = $this->request->query($key);

        return is_string($value) ? $value : null;
    }
}
