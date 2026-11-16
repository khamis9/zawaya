<?php

namespace App\Support;

use App\Enums\PermissionName;
use App\Http\Resources\ImageResource;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\Supplier;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The top bar's search: a few matches per module, for the modules the user may
 * view. Each match is a whitelist of display fields; prices, totals, balances
 * and costs never appear, and the factory's view of production orders carries
 * no phones or preform links (see User::seesFactoryViewOnly).
 *
 * The modules' own scopes do the matching (names through `search_name`, phones
 * by digits, preform numbers), so the palette finds what the lists find.
 */
class GlobalSearch
{
    /** Rows shown per module. */
    public const int PER_GROUP = 5;

    /** Shorter terms return nothing. */
    public const int MIN_LENGTH = 2;

    /**
     * @return list<array{key: string, items: list<array<string, mixed>>, has_more: bool, see_all_url: string}>
     */
    public static function for(User $user, string $term): array
    {
        $term = trim(mb_substr($term, 0, 100));

        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $groups = [];

        foreach (self::definitions($user) as $key => [$permission, $find, $seeAll, $item]) {
            if (! $user->can($permission->value)) {
                continue;
            }

            /** @var Builder<*> $query */
            $query = $find($term);
            $rows = $query->limit(self::PER_GROUP + 1)->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $items = [];

            foreach ($rows->take(self::PER_GROUP) as $row) {
                $items[] = $item($row);
            }

            $groups[] = [
                'key' => $key,
                'items' => $items,
                'has_more' => $rows->count() > self::PER_GROUP,
                'see_all_url' => $seeAll($term),
            ];
        }

        return $groups;
    }

    /**
     * Module key => [permission, query for a term, "see all" url for a term,
     * what a match shows]. The "see all" links ask for every status where a
     * list defaults to one, so the list shows what the palette found.
     *
     * @return array<string, array{0: PermissionName, 1: Closure(string): Builder<*>, 2: Closure(string): string, 3: Closure(mixed): array<string, mixed>}>
     */
    private static function definitions(User $user): array
    {
        $factoryView = $user->seesFactoryViewOnly();

        return [
            'preforms' => [
                PermissionName::PreformsView,
                fn (string $term) => Preform::query()->with('customer')->matching($term)->orderByDesc('number'),
                fn (string $term) => route('preforms.index', ['search' => $term, 'filter' => ['status' => 'all']], false),
                fn (Preform $row): array => [
                    'id' => $row->id,
                    'title' => '#'.$row->number,
                    'subtitle' => $row->customer->name,
                    'status' => $row->status->value,
                    'date' => $row->delivery_date->toDateString(),
                    'url' => route('preforms.show', $row, false),
                ],
            ],
            'customers' => [
                PermissionName::CustomersView,
                fn (string $term) => Customer::query()->with('area')->search($term)->orderBy('search_name'),
                fn (string $term) => route('customers.index', ['search' => $term], false),
                fn (Customer $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->area->name,
                    'phone' => Phone::present($row->phone)['display'] ?? null,
                    'url' => route('customers.show', $row, false),
                ],
            ],
            'models' => [
                PermissionName::ModelsView,
                fn (string $term) => FurnitureModel::query()->with('media')->search($term)->orderBy('search_name'),
                fn (string $term) => route('models.index', ['search' => $term], false),
                fn (FurnitureModel $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'category' => $row->category->value,
                    'photo' => ($photo = $row->photo()) === null ? null : (new ImageResource($photo))->resolve()['thumb'],
                    'url' => route('models.show', $row, false),
                ],
            ],
            'suppliers' => [
                PermissionName::SuppliersView,
                fn (string $term) => Supplier::query()->search($term)->orderBy('search_name'),
                fn (string $term) => route('suppliers.index', ['search' => $term], false),
                fn (Supplier $row): array => [
                    'id' => $row->id,
                    'title' => $row->name,
                    'subtitle' => $row->contact_person,
                    'phone' => Phone::present($row->phone)['display'] ?? null,
                    'url' => route('suppliers.show', $row, false),
                ],
            ],
            'production_orders' => [
                PermissionName::ProductionOrdersView,
                fn (string $term) => ProductionOrder::query()
                    ->with('preform.customer')
                    ->whereHas('preform')
                    ->when($factoryView, fn (Builder $orders) => $orders->sent())
                    ->matching($term, $factoryView)
                    ->latest('id'),
                fn (string $term) => route('production-orders.index', ['search' => $term], false),
                fn (ProductionOrder $row): array => [
                    'id' => $row->id,
                    'title' => $row->model_name,
                    'subtitle' => $row->preform->customer->name,
                    'number' => $row->preform->number,
                    'status' => $row->status()->value,
                    'url' => route('production-orders.show', $row, false),
                ],
            ],
            'maintenance' => [
                PermissionName::MaintenanceView,
                fn (string $term) => MaintenanceRequest::query()
                    ->with('customer')
                    ->whereHas('customer', fn (Builder $customer) => $customer->search($term))
                    ->latest('requested_on'),
                fn (string $term) => route('maintenance.index', ['search' => $term, 'filter' => ['status' => MaintenanceLog::ALL]], false),
                fn (MaintenanceRequest $row): array => [
                    'id' => $row->id,
                    'title' => $row->customer->name,
                    'subtitle' => Str::limit($row->details, 80),
                    'phone' => Phone::present($row->customer->phone)['display'] ?? null,
                    'status' => $row->status->value,
                    'date' => $row->requested_on->toDateString(),
                    'url' => route('maintenance.show', $row, false),
                ],
            ],
        ];
    }
}
