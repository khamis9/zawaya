<?php

namespace Database\Seeders;

use App\Actions\Catalog\MoveDisplayItemToWarehouse;
use App\Actions\Maintenance\ChangeMaintenanceStatus;
use App\Actions\Maintenance\SaveMaintenanceRequest;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\VoidPayment;
use App\Actions\Preforms\CancelPreform;
use App\Actions\Preforms\ChangePreformStatus;
use App\Actions\Preforms\PreparePreform;
use App\Actions\Preforms\SavePreform;
use App\Actions\ProductionOrders\GenerateProductionOrders;
use App\Actions\Profits\UpdateLineCost;
use App\Actions\SupplierItems\SaveSupplierItem;
use App\Actions\SupplierOrders\ChangeSupplierOrderStatus;
use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Actions\SupplierPayments\RecordSupplierPayment;
use App\Actions\SupplierPayments\VoidSupplierPayment;
use App\Actions\Warehouse\ChangeStockStatus;
use App\Actions\Warehouse\ChangeWarehouseState;
use App\Actions\Warehouse\SaveStockItem;
use App\Enums\CostSource;
use App\Enums\DiscountType;
use App\Enums\DisplayStatus;
use App\Enums\LineSource;
use App\Enums\Locale;
use App\Enums\MaintenanceStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Enums\StockKind;
use App\Enums\StockStatus;
use App\Enums\SupplierPaymentMethod;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Money;
use App\Support\SupplierBalances;
use Database\Seeders\Support\DemoCatalog;
use Database\Seeders\Support\DemoPhotos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Spatie\Activitylog\Facades\Activity;

/**
 * Realistic sample data for trying the app locally:
 * php artisan db:seed --class=DemoSeeder
 *
 * Never runs outside the local environment. Each section (users, areas,
 * customers, suppliers, models, showroom display) is only filled when it is
 * empty, so running it again adds whatever is new without duplicating.
 */
class DemoSeeder extends Seeder
{
    /**
     * Demo users, one per role.
     *
     * @var array<string, array{name: string, role: RoleName, locale: Locale}>
     */
    private const array USERS = [
        'admin.demo@zawaya.test' => ['name' => 'Maya Haddad', 'role' => RoleName::Admin, 'locale' => Locale::En],
        'sales@zawaya.test' => ['name' => 'رنا خوري', 'role' => RoleName::Sales, 'locale' => Locale::Ar],
        'accounting@zawaya.test' => ['name' => 'Georges Nassar', 'role' => RoleName::Accounting, 'locale' => Locale::En],
        'factory@zawaya.test' => ['name' => 'علي حمدان', 'role' => RoleName::Factory, 'locale' => Locale::Ar],
    ];

    /**
     * Sample Lebanese areas. Production databases start empty: staff add the
     * areas they use while entering customers.
     *
     * @var list<string>
     */
    public const array AREAS = [
        'Beirut', 'Achrafieh', 'Hamra', 'Ras Beirut', 'Verdun', 'Mazraa', 'Tariq El Jdideh',
        'Dahieh', 'Haret Hreik', 'Ghobeiry', 'Chiyah', 'Hadath', 'Baabda', 'Hazmieh',
        'Furn El Chebbak', 'Ain El Remmaneh', 'Sin El Fil', 'Dekwaneh', 'Jdeideh', 'Bourj Hammoud',
        'Antelias', 'Dbayeh', 'Jal El Dib', 'Zalka', 'Jounieh', 'Kaslik', 'Byblos', 'Batroun',
        'Tripoli', 'Zgharta', 'Aley', 'Bchamoun', 'Choueifat', 'Khaldeh', 'Damour', 'Saida',
        'Tyre', 'Nabatieh', 'Zahle', 'Chtaura', 'Baalbek', 'Broummana', 'Beit Mery',
    ];

    /** @var list<string> */
    private const array ENGLISH_FIRST = ['Rami', 'Maya', 'Karim', 'Lara', 'Tarek', 'Nadine', 'Omar', 'Rita', 'Fadi', 'Joelle', 'Elie', 'Carla', 'Ziad', 'Mira', 'Hadi', 'Celine', 'Walid', 'Nour', 'Jad', 'Yara'];

    /** @var list<string> */
    private const array ENGLISH_LAST = ['Haddad', 'Khoury', 'Nassar', 'Saade', 'Mansour', 'Abboud', 'Aoun', 'Fakhoury', 'Khalil', 'Karam', 'Daher', 'Salameh', 'Tannous', 'Habib', 'Rizk', 'Chahine', 'Zein', 'Ghanem', 'Issa', 'Farah'];

    /** @var list<string> */
    private const array ARABIC_FIRST = ['أحمد', 'محمد', 'ريم', 'سامي', 'نور', 'هالة', 'جاد', 'ليا', 'حسن', 'فاطمة', 'علي', 'زينب', 'خالد', 'مريم', 'يوسف', 'سارة', 'حسين', 'رنا', 'وليد', 'جنى'];

    /** @var list<string> */
    private const array ARABIC_LAST = ['حداد', 'خوري', 'حمدان', 'عون', 'خليل', 'صعب', 'فرح', 'عيسى', 'نصار', 'منصور', 'شاهين', 'زين', 'غانم', 'سلامة', 'طنوس', 'رزق', 'كرم', 'ضاهر', 'موسى', 'حبيب'];

    /** @var list<string> */
    private const array COMPANIES = ['Cedar Home Interiors', 'مفروشات النخبة', 'Dar Al Athath', 'Byblos Living', 'معرض الأمل للمفروشات', 'Phoenix Hotels Group', 'شركة البيت العصري', 'Mountain View Chalets', 'مؤسسة الرواد', 'Riviera Apartments'];

    /**
     * @var list<array{name: string, contact: string, categories: list<string>, area: string, note?: string}>
     */
    private const array SUPPLIERS = [
        ['name' => 'Bekaa Timber', 'contact' => 'Antoine Maalouf', 'categories' => ['living_rooms', 'bedrooms', 'tables'], 'area' => 'Zahle'],
        ['name' => 'مصنع الأرز للإسفنج', 'contact' => 'سليم الحاج', 'categories' => ['living_rooms', 'bedrooms'], 'area' => 'Choueifat'],
        ['name' => 'Gemmayzeh Fabrics', 'contact' => 'Rania Sfeir', 'categories' => ['living_rooms', 'curtains'], 'area' => 'Achrafieh'],
        ['name' => 'Kassab Hardware', 'contact' => 'Michel Kassab', 'categories' => ['other'], 'area' => 'Bourj Hammoud', 'note' => 'Hinges, handles, rails'],
        ['name' => 'Nahas Upholstery Supplies', 'contact' => 'Pierre Nahas', 'categories' => ['living_rooms'], 'area' => 'Dekwaneh'],
        ['name' => 'Orient Glass & Mirrors', 'contact' => 'Hassan Itani', 'categories' => ['tables', 'dining_rooms'], 'area' => 'Saida'],
        ['name' => 'مفروشات الشمال للخشب', 'contact' => 'عمر الأيوبي', 'categories' => ['dining_rooms', 'bedrooms'], 'area' => 'Tripoli'],
        ['name' => 'Al Masri Curtains', 'contact' => 'Samir Masri', 'categories' => ['curtains'], 'area' => 'Hamra'],
        ['name' => 'Zahle Marble', 'contact' => 'Fouad Skaff', 'categories' => ['kitchens', 'tables'], 'area' => 'Zahle'],
        ['name' => 'Phoenicia Paints', 'contact' => 'Nabil Chidiac', 'categories' => ['other'], 'area' => 'Jdeideh', 'note' => 'Lacquer and wood stains'],
        ['name' => 'مطابخ الجبل', 'contact' => 'وسيم أبو شقرا', 'categories' => ['kitchens'], 'area' => 'Aley'],
        ['name' => 'Jounieh Lighting', 'contact' => 'Christelle Bou Khalil', 'categories' => ['other'], 'area' => 'Jounieh', 'note' => 'Lamps and fixtures'],
    ];

    /**
     * What a few suppliers sell: [supplier, item, category, description,
     * buy, wholesale, retail, colour of the drawn photo].
     *
     * @var list<array{string, string, string, string, string|null, string|null, string|null, array{int, int, int}}>
     */
    private const array SUPPLIER_ITEMS = [
        ['Zahle Marble', 'Marble tabletop 180×90', 'tables', 'Carrara white, polished, 3 cm', '320.00', '420.00', '490.00', [222, 220, 214]],
        ['Zahle Marble', 'Kitchen marble worktop', 'kitchens', 'Cut to measure', '480.00', null, null, [150, 142, 132]],
        ['Gemmayzeh Fabrics', 'Velvet fabric, per metre', 'living_rooms', 'Stain resistant, 140 cm wide', '14.50', '19.00', '24.00', [92, 110, 84]],
        ['Nahas Upholstery Supplies', 'Upholstered headboard', 'bedrooms', 'Foam and fabric, 180 cm', '95.00', '140.00', '175.00', [176, 140, 110]],
        ['Orient Glass & Mirrors', 'Glass top 10mm', 'tables', 'Tempered, polished edges', '145.00', '190.00', '230.00', [170, 196, 205]],
        ['Al Masri Curtains', 'ستارة قماش كتان', 'curtains', 'للشباك بعرض 3 أمتار', null, '120.00', '160.00', [201, 176, 138]],
    ];

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command?->error('DemoSeeder only runs in the local environment.');

            return;
        }

        $this->call(RolesAndPermissionsSeeder::class);

        fake()->seed(2026);

        $users = $this->seedUsers();
        $this->seedAreas();

        if (Customer::withTrashed()->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedCustomers($users[RoleName::Sales->value]));
        }

        if (Supplier::withTrashed()->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Admin->value], fn () => $this->seedSuppliers($users[RoleName::Admin->value]));
        }

        if (SupplierItem::query()->doesntExist() && Supplier::query()->exists()) {
            Activity::defaultCauser($users[RoleName::Accounting->value], fn () => $this->seedSupplierItems($users[RoleName::Accounting->value]));
        }

        if (FurnitureModel::withTrashed()->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Admin->value], fn () => $this->seedModels($users[RoleName::Admin->value]));
        }

        if (ShowroomDisplayItem::withTrashed()->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedDisplayItems($users[RoleName::Sales->value]));
        }

        if (Preform::withTrashed()->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedPreforms($users[RoleName::Sales->value]));
        }

        if (Payment::query()->where('kind', PaymentKind::Installment)->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Accounting->value], fn () => $this->seedAccounts($users[RoleName::Accounting->value], $users[RoleName::Sales->value]));
        }

        if (SupplierOrder::withTrashed()->doesntExist() && Supplier::query()->exists()) {
            Activity::defaultCauser($users[RoleName::Accounting->value], fn () => $this->seedSupplierOrders($users[RoleName::Accounting->value]));
        }

        if (SupplierOrderLine::query()->whereNotNull('preform_line_id')->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Accounting->value], fn () => $this->seedSourcing($users[RoleName::Accounting->value]));
        }

        if (PreformLine::query()->where('cost_source', CostSource::Manual)->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Admin->value], fn () => $this->seedCosts($users[RoleName::Admin->value]));
        }

        if (ProductionOrder::query()->where('warehouse_state', '!=', 'waiting')->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedWarehouseStates($users[RoleName::Sales->value]));
        }

        // Display items moved to the warehouse make stock of their own, so look only at the rest.
        if (StockItem::withTrashed()->whereNull('showroom_display_item_id')->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedStock($users[RoleName::Sales->value]));
        }

        if (StockItem::withTrashed()->where('kind', StockKind::CustomerGoods)->doesntExist()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedCustomerGoods($users[RoleName::Sales->value]));
        }

        if (MaintenanceRequest::withTrashed()->doesntExist() && Customer::query()->exists()) {
            Activity::defaultCauser($users[RoleName::Sales->value], fn () => $this->seedMaintenance($users[RoleName::Sales->value]));
        }
    }

    /**
     * Where the goods are, order by order, for the active preforms: every
     * fourth is ready (all its orders arrived), the next is partly arrived,
     * the third has an order delivered directly, the rest are waiting (some
     * of them late). Supplier orders received earlier already count as arrived.
     */
    private function seedWarehouseStates(User $sales): void
    {
        $preforms = Preform::query()->where('status', PreformStatus::Active)->orderBy('delivery_date')->orderBy('number')->get();

        foreach ($preforms->values() as $index => $preform) {
            $orders = ProductionOrder::query()->where('preform_id', $preform->id)->countedForWarehouse()->orderBy('id')->get();

            if ($orders->isEmpty() || $index % 4 === 1) {
                continue;
            }

            $arrived = min(now(), max($preform->order_date, now()->subDays(2 + $index)))->toDateString();

            foreach ($orders as $position => $order) {
                if ($index % 4 === 2 && $position > 0) {
                    continue;
                }

                if ($index % 4 === 3) {
                    if ($position === 0) {
                        ChangeWarehouseState::deliverDirectly($order, $arrived, 'Went straight from the factory to the customer', $sales);
                    }

                    continue;
                }

                ChangeWarehouseState::arrive($order, $arrived, $index % 4 === 0 && $position === 0 ? 'Boxed and labelled, shelf '.(1 + $index) : null, $sales);
            }
        }
    }

    /**
     * Ready stock: ten items, some of a catalogue model (which brings its
     * photo), some free text; most in stock, two sold (one to a preform) and
     * one taken out.
     */
    private function seedStock(User $sales): void
    {
        $models = FurnitureModel::query()->where('is_active', true)->orderBy('id')->take(5)->get()->values();
        $preform = Preform::query()->where('status', PreformStatus::Active)->orderBy('number')->first();

        /** @var list<array{model: int|null, name: string|null, quantity: int, contents: string|null, color: string, price?: string, days: int, location: string|null, notes: string|null, status: string}> $entries */
        $entries = [
            ['model' => 0, 'name' => null, 'quantity' => 2, 'contents' => null, 'color' => 'Sage green', 'price' => '1450.00', 'days' => 30, 'location' => 'Aisle A, shelf 2', 'notes' => 'Made for the spring batch', 'status' => 'in_stock'],
            ['model' => 1, 'name' => null, 'quantity' => 1, 'contents' => '3-seater, 2 armchairs', 'color' => 'Caramel', 'price' => '2100.00', 'days' => 21, 'location' => 'Aisle A, shelf 4', 'notes' => null, 'status' => 'in_stock'],
            ['model' => 2, 'name' => null, 'quantity' => 3, 'contents' => null, 'color' => 'Walnut', 'price' => '380.00', 'days' => 45, 'location' => 'Back corner', 'notes' => 'Wrapped in plastic', 'status' => 'in_stock'],
            ['model' => 3, 'name' => null, 'quantity' => 2, 'contents' => 'Bed, 2 nightstands', 'color' => 'Light oak', 'days' => 12, 'location' => 'Aisle B', 'notes' => null, 'status' => 'in_stock'],
            ['model' => null, 'name' => 'Round coffee table', 'quantity' => 6, 'contents' => null, 'color' => 'Marble white', 'days' => 18, 'location' => 'Aisle C', 'notes' => 'Four with a brass base', 'status' => 'in_stock'],
            ['model' => null, 'name' => 'كنبة زاوية', 'quantity' => 1, 'contents' => 'قطعة زاوية وبوف', 'color' => 'رمادي', 'days' => 9, 'location' => 'الرف الأمامي', 'notes' => null, 'status' => 'in_stock'],
            ['model' => null, 'name' => 'Velvet armchair', 'quantity' => 4, 'contents' => null, 'color' => 'Emerald', 'days' => 6, 'location' => 'Aisle C', 'notes' => null, 'status' => 'in_stock'],
            ['model' => 4, 'name' => null, 'quantity' => 1, 'contents' => 'Table and 6 chairs', 'color' => 'Dark walnut', 'days' => 50, 'location' => 'Back corner', 'notes' => null, 'status' => 'sold'],
            ['model' => null, 'name' => 'Console table', 'quantity' => 2, 'contents' => null, 'color' => 'Black', 'days' => 40, 'location' => null, 'notes' => null, 'status' => 'sold'],
            ['model' => null, 'name' => 'Corner sofa (damaged in transport)', 'quantity' => 1, 'contents' => null, 'color' => 'Beige', 'days' => 25, 'location' => null, 'notes' => 'Frame cracked', 'status' => 'removed'],
        ];

        $soldToPreform = false;

        foreach ($entries as $entry) {
            $model = $entry['model'] === null ? null : ($models[$entry['model']] ?? null);

            $item = SaveStockItem::handle(null, [
                'furniture_model_id' => $model?->id,
                'name' => $entry['name'] ?? $model?->name,
                'quantity' => $entry['quantity'],
                'color' => $entry['color'],
                'stocked_on' => now()->subDays($entry['days'])->toDateString(),
                'location' => $entry['location'],
                'notes' => $entry['notes'],
                'kind' => StockKind::ShowroomStock->value,
                'customer_id' => null,
                'preform_id' => null,
                'category' => $model?->category,
                'sale_price' => $entry['price'] ?? null,
                'cost_price' => isset($entry['price']) ? number_format((float) $entry['price'] * 0.6, 2, '.', '') : null,
            ], self::stockPieces($entry['contents'], $model), [], [], $sales->id);

            if ($entry['status'] === 'sold') {
                $link = ! $soldToPreform ? $preform : null;
                $soldToPreform = $soldToPreform || $link !== null;

                ChangeStockStatus::handle($item, StockStatus::Sold, now()->subDays(max(1, $entry['days'] - 20))->toDateString(), $link?->id, $link === null ? 'Sold at the showroom' : null);
            } elseif ($entry['status'] === 'removed') {
                ChangeStockStatus::handle($item, StockStatus::Removed, now()->subDays(max(1, $entry['days'] - 5))->toDateString(), null, 'Sent back to the factory for repair');
            }
        }
    }

    /**
     * What one unit is made of, as piece rows: the typed list when there is
     * one ("3-seater, 2 armchairs"), else the model's own pieces.
     *
     * @return list<array<string, mixed>>
     */
    private static function stockPieces(?string $contents, ?FurnitureModel $model): array
    {
        if ($contents !== null) {
            return array_map(
                fn (string $name): array => ['furniture_model_piece_id' => null, 'name' => $name, 'size_type' => null, 'side' => null, 'quantity' => 1, 'length_cm' => null, 'depth_cm' => null],
                array_values(array_filter(array_map(trim(...), preg_split('/[,،]/u', $contents) ?: []))),
            );
        }

        return $model === null ? [] : array_values($model->pieces->map(fn ($piece): array => [
            'furniture_model_piece_id' => $piece->id,
            'name' => $piece->name,
            'size_type' => $piece->size_type,
            'side' => null,
            'quantity' => 1,
            'length_cm' => $piece->length_cm,
            'depth_cm' => $piece->depth_cm,
        ])->all());
    }

    /**
     * Goods that belong to customers: one waiting for a customer's final
     * payment on their preform, one damaged in transport with no preform
     * (goods from before the system).
     */
    private function seedCustomerGoods(User $sales): void
    {
        $preform = Preform::query()->where('status', PreformStatus::Active)->orderByDesc('number')->first();
        $other = Customer::query()->orderBy('id')->skip(3)->first();

        if ($preform !== null) {
            SaveStockItem::handle(null, [
                'kind' => StockKind::CustomerGoods->value,
                'customer_id' => $preform->customer_id,
                'preform_id' => $preform->id,
                'reason' => 'Waiting for the final payment',
                'furniture_model_id' => null,
                'name' => 'Bedroom set',
                'category' => 'bedrooms',
                'quantity' => 1,
                'color' => 'Light oak',
                'sale_price' => '1850.00',
                'cost_price' => '1100.00',
                'stocked_on' => now()->subDays(4)->toDateString(),
                'location' => 'Customer shelf 2',
                'notes' => null,
            ], [
                ['furniture_model_piece_id' => null, 'name' => 'Bed', 'size_type' => null, 'side' => null, 'quantity' => 1, 'length_cm' => 200, 'depth_cm' => 180],
                ['furniture_model_piece_id' => null, 'name' => 'Nightstand', 'size_type' => null, 'side' => null, 'quantity' => 2, 'length_cm' => 50, 'depth_cm' => 40],
            ], [], [], $sales->id);
        }

        if ($other !== null) {
            SaveStockItem::handle(null, [
                'kind' => StockKind::CustomerGoods->value,
                'customer_id' => $other->id,
                'preform_id' => null,
                'reason' => 'Kept for the customer since before the system',
                'furniture_model_id' => null,
                'name' => 'Corner sofa',
                'category' => 'living_rooms',
                'quantity' => 1,
                'color' => 'Grey',
                'sale_price' => null,
                'cost_price' => null,
                'stocked_on' => now()->subDays(60)->toDateString(),
                'location' => 'Back corner',
                'notes' => 'Damaged in transport, to be repaired',
            ], [
                ['furniture_model_piece_id' => null, 'name' => 'Corner', 'size_type' => 'corner', 'side' => 'left', 'quantity' => 1, 'length_cm' => 280, 'depth_cm' => 95],
            ], [], [], $sales->id);
        }
    }

    /**
     * Twelve after-sales requests across the statuses: some pointing at the
     * customer's own preform, a few scheduled, three done, two cancelled.
     */
    private function seedMaintenance(User $sales): void
    {
        $customers = Customer::query()->orderBy('id')->take(12)->get()->values();

        /** @var list<array{details: string, handled: string|null, days: int, visit: int|null, end: string|null, note: string|null}> $entries */
        $entries = [
            ['details' => 'Loose leg on the corner sofa', 'handled' => 'Abu Ali', 'days' => 3, 'visit' => null, 'end' => null, 'note' => null],
            ['details' => 'الجارور عالق ولا يُفتح بسهولة', 'handled' => null, 'days' => 5, 'visit' => null, 'end' => null, 'note' => null],
            ['details' => 'Fabric torn near the seam of the armchair', 'handled' => null, 'days' => 2, 'visit' => null, 'end' => null, 'note' => null],
            ['details' => 'باب الخزانة لا يُغلق بشكل جيد', 'handled' => 'أبو هادي', 'days' => 8, 'visit' => null, 'end' => null, 'note' => null],
            ['details' => 'Squeaking bed frame, needs tightening', 'handled' => 'Abu Ali', 'days' => 7, 'visit' => -2, 'end' => null, 'note' => null],
            ['details' => 'Dining table top has a small crack', 'handled' => 'Abu Hadi', 'days' => 9, 'visit' => -4, 'end' => null, 'note' => null],
            ['details' => 'تبديل قماش كنبة بعد بقعة', 'handled' => 'أبو هادي', 'days' => 4, 'visit' => -1, 'end' => null, 'note' => null],
            ['details' => 'Re-glue the veneer on the nightstand', 'handled' => 'Abu Ali', 'days' => 20, 'visit' => 12, 'end' => 'done', 'note' => 'Re-glued and clamped overnight'],
            ['details' => 'Cushion zipper broken', 'handled' => 'Abu Hadi', 'days' => 25, 'visit' => 18, 'end' => 'done', 'note' => 'Replaced the zipper'],
            ['details' => 'تعديل ارتفاع قدم الطاولة', 'handled' => 'أبو هادي', 'days' => 30, 'visit' => 22, 'end' => 'done', 'note' => 'تم ضبط القدم وتثبيتها'],
            ['details' => 'Wardrobe door alignment', 'handled' => null, 'days' => 15, 'visit' => null, 'end' => 'cancelled', 'note' => 'The customer fixed it himself'],
            ['details' => 'Repaint the coffee table legs', 'handled' => null, 'days' => 12, 'visit' => null, 'end' => 'cancelled', 'note' => 'Not covered: damage caused by the customer'],
        ];

        foreach ($entries as $index => $entry) {
            $customer = $customers[$index % $customers->count()];
            $preform = $index % 2 === 0 ? Preform::query()->where('customer_id', $customer->id)->orderBy('number')->first() : null;

            $request = SaveMaintenanceRequest::handle(null, [
                'customer_id' => $customer->id,
                'preform_id' => $preform?->id,
                'requested_on' => now()->subDays($entry['days'])->toDateString(),
                'visit_on' => $entry['visit'] === null ? null : now()->subDays($entry['visit'])->toDateString(),
                'details' => $entry['details'],
                'handled_by' => $entry['handled'],
            ], [], [], $sales->id);

            if ($entry['end'] === 'done') {
                ChangeMaintenanceStatus::handle($request, MaintenanceStatus::Done, $request->visit_on?->toDateString(), $entry['note']);
            } elseif ($entry['end'] === 'cancelled') {
                ChangeMaintenanceStatus::handle($request, MaintenanceStatus::Cancelled, null, $entry['note']);
            }
        }
    }

    /**
     * Supplier orders: fifteen over the last weeks across the statuses (waiting,
     * received, cancelled), some placed for a preform and its customer, with
     * payments to a few suppliers, one paid ahead, and one payment voided.
     */
    private function seedSupplierOrders(User $accounting): void
    {
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('id')->take(8)->get()->values();
        $preforms = Preform::query()->whereIn('status', [PreformStatus::Active, PreformStatus::Pending])->orderBy('number')->take(5)->get()->values();

        /** @var list<array{0: string, 1: string, 2: int}> $items */
        $items = [
            ['Marble tabletop 180×90', '320.00', 1],
            ['Velvet fabric, per metre', '14.50', 24],
            ['Brass table legs', '38.00', 4],
            ['Glass top 10mm', '145.00', 1],
            ['Curtain rails', '22.50', 6],
            ['Foam sheets 40kg', '27.00', 10],
            ['Drawer handles (box of 20)', '18.00', 5],
            ['Lacquer, walnut, 20L', '96.00', 2],
            ['Chandelier, 6 arms', '210.00', 1],
            ['Kitchen marble worktop', '480.00', 1],
        ];
        $received = [1, 3, 6, 8, 11];
        $cancelled = [4, 12];

        foreach (range(0, 14) as $index) {
            $supplier = $suppliers[$index % $suppliers->count()];
            $preform = $index % 3 === 0 ? ($preforms[intdiv($index, 3)] ?? null) : null;
            $orderedOn = now()->subDays(42 - $index * 2);

            $lines = [];

            foreach ([$items[$index % count($items)], ...($index % 4 === 0 ? [$items[($index + 3) % count($items)]] : [])] as $item) {
                $lines[] = ['id' => null, 'description' => $item[0], 'quantity' => $item[2], 'unit_price' => $item[1]];
            }

            $order = SaveSupplierOrder::handle(null, [
                'supplier_id' => $supplier->id,
                'customer_id' => null,
                'preform_id' => $preform?->id,
                'ordered_on' => $orderedOn->toDateString(),
                'expected_on' => $orderedOn->copy()->addDays(7)->toDateString(),
                'voucher_number' => 'BN-'.(1000 + $index),
                'notes' => $index % 2 === 0 ? 'Deliver to the factory side door' : null,
            ], $lines, $accounting);

            if (in_array($index, $received, true)) {
                ChangeSupplierOrderStatus::receive($order, min($orderedOn->copy()->addDays(5), now())->toDateString());
            } elseif (in_array($index, $cancelled, true)) {
                ChangeSupplierOrderStatus::cancel($order, 'The supplier could not deliver in time', $accounting);
            }
        }

        // Pay about half of what the first four suppliers are owed.
        $voidable = null;

        foreach ($suppliers->take(4) as $supplier) {
            $balance = SupplierBalances::balanceCents($supplier);

            if ($balance < 2000) {
                continue;
            }

            $payment = RecordSupplierPayment::handle($supplier, Money::fromCents(intdiv($balance, 2000) * 1000), SupplierPaymentMethod::Cash, null, now()->subDays(6)->toDateString(), null, false, $accounting);
            $voidable ??= $payment;
        }

        // One supplier is paid ahead of the next order.
        $ahead = $suppliers[4];
        RecordSupplierPayment::handle($ahead, '150.00', SupplierPaymentMethod::Whish, null, now()->subDays(3)->toDateString(), 'Deposit for the spring batch', SupplierBalances::balanceCents($ahead) < 15000, $accounting);

        if ($voidable instanceof SupplierPayment) {
            VoidSupplierPayment::handle($voidable, 'Entered twice by mistake', $accounting);
        }
    }

    private function seedSupplierItems(User $accounting): void
    {
        foreach (self::SUPPLIER_ITEMS as $index => [$supplierName, $name, $category, $description, $buy, $wholesale, $retail, $color]) {
            $supplier = Supplier::query()->where('name', $supplierName)->first();

            if ($supplier === null) {
                continue;
            }

            $path = DemoPhotos::make($category, $color, $index);

            SaveSupplierItem::handle(null, [
                'supplier_id' => $supplier->id,
                'name' => $name,
                'category' => $category,
                'description' => $description,
                'buy_price' => $buy,
                'wholesale_price' => $wholesale,
                'retail_price' => $retail,
            ], [new UploadedFile($path, 'item-'.($index + 1).'.jpg', 'image/jpeg', null, true)], [], $accounting);
        }
    }

    /**
     * Supplier orders made from preform lines: a mixed line split between two
     * suppliers (one sent on WhatsApp, one not yet), and a supplier-only line
     * picked from that supplier's catalog and sent.
     */
    private function seedSourcing(User $accounting): void
    {
        $lines = PreformLine::query()
            ->whereIn('source', [LineSource::Supplier, LineSource::Mixed])
            ->whereHas('preform', fn ($preform) => $preform->where('status', PreformStatus::Active))
            ->with('preform')
            ->orderBy('id')
            ->get();
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('id')->take(3)->get()->values();

        if ($lines->isEmpty() || $suppliers->count() < 3) {
            return;
        }

        $order = fn (Supplier $supplier, PreformLine $line, string $details, ?string $price = null, ?int $itemId = null): SupplierOrder => SaveSupplierOrder::handle(null, [
            'supplier_id' => $supplier->id,
            'customer_id' => null,
            'preform_id' => $line->preform_id,
            'ordered_on' => now()->subDays(2)->toDateString(),
            'expected_on' => now()->addDays(10)->toDateString(),
            'voucher_number' => null,
            'notes' => null,
        ], [[
            'id' => null,
            'preform_line_id' => $line->id,
            'supplier_item_id' => $itemId,
            'description' => $line->item_name,
            'details' => $details,
            'quantity' => 1,
            'unit_price' => $price,
        ]], $accounting);

        $mixed = $lines->firstWhere('source', LineSource::Mixed);

        if ($mixed !== null) {
            $first = $order($suppliers[1], $mixed, 'Upholstery and cushions only', '180.00');
            ChangeSupplierOrderStatus::markSent($first, $accounting);
            $order($suppliers[2], $mixed, 'Brass legs, set of 4');
        }

        $supplierOnly = $lines->firstWhere('source', LineSource::Supplier);

        if ($supplierOnly !== null) {
            $item = SupplierItem::query()->active()->with('supplier')->orderBy('id')->first();
            $second = $order($item->supplier ?? $suppliers[0], $supplierOnly, 'Walnut, 240 cm', $item?->buy_price, $item?->id);
            ChangeSupplierOrderStatus::markSent($second, $accounting);
        }
    }

    /**
     * Profits: catalog lines already carry the demo catalog's costs. Type the
     * factory part of the mixed lines and one custom item's cost; the other
     * custom items stay without, so some preforms show a missing cost.
     */
    private function seedCosts(User $admin): void
    {
        $lines = PreformLine::query()
            ->whereHas('preform', fn ($preform) => $preform->where('status', '!=', PreformStatus::Cancelled))
            ->with('preform')
            ->orderBy('id')
            ->get();

        foreach ($lines->where('source', LineSource::Mixed) as $line) {
            UpdateLineCost::handle($line->preform, $line, Money::fromCents(intdiv(Money::toCents($line->line_total), 200) * 100), $admin);
        }

        $custom = $lines->last(fn (PreformLine $line): bool => $line->isCustom() && $line->source === LineSource::Factory);

        if ($custom !== null) {
            UpdateLineCost::handle($custom->preform, $custom, '520.00', $admin);
        }
    }

    /**
     * Customer accounts: monthly instalments on a few open and delivered
     * preforms, one instalment voided as a mistake, and money left on a
     * cancelled preform for someone to refund or move.
     */
    private function seedAccounts(User $accounting, User $sales): void
    {
        $preforms = Preform::query()
            ->whereIn('status', [PreformStatus::Active, PreformStatus::Archived])
            ->orderBy('number')
            ->get()
            ->filter(fn (Preform $preform): bool => $preform->owedCents() > 0)
            ->take(6);

        foreach ($preforms->values() as $index => $preform) {
            // A tenth of the total each month, in round tens.
            $monthly = max(1000, intdiv(Money::toCents($preform->total), 1000) * 100);

            for ($month = 1; $month <= 1 + $index % 3; $month++) {
                $owed = $preform->fresh()?->owedCents() ?? 0;
                $paidOn = $preform->order_date->copy()->addMonthsNoOverflow($month - 1)->addDays(3);

                if ($owed <= 0 || $paidOn->isFuture()) {
                    break;
                }

                RecordPayment::handle($preform, Money::fromCents(min($monthly, $owed)), $month % 2 === 0 ? PaymentMethod::Whish : PaymentMethod::Cash, $paidOn->toDateString(), null, $accounting);
            }
        }

        $mistake = Payment::query()->where('kind', PaymentKind::Installment)->orderBy('id')->first();

        if ($mistake !== null) {
            VoidPayment::handle($mistake, 'Entered twice by mistake', $accounting);
        }

        $holdsMoney = Preform::query()->where('status', PreformStatus::Cancelled)->get()->contains(fn (Preform $preform): bool => $preform->heldCents() > 0);

        if (! $holdsMoney) {
            $paid = Preform::query()->where('status', PreformStatus::Active)->whereHas('payments')->orderByDesc('number')->first();

            if ($paid !== null) {
                CancelPreform::handle($paid, 'The customer chose another model', $sales);
            }
        }
    }

    /**
     * The demo users, created when missing.
     *
     * @return array<string, User>
     */
    private function seedUsers(): array
    {
        $users = [];

        foreach (self::USERS as $email => $user) {
            $users[$user['role']->value] = User::query()->where('email', $email)->first()
                ?? User::factory()
                    ->withPhone()
                    ->withRole($user['role'])
                    ->create([
                        'name' => $user['name'],
                        'email' => $email,
                        'locale' => $user['locale'],
                        'password' => (string) config('zawaya.demo_password'),
                    ]);
        }

        return $users;
    }

    private function seedAreas(): void
    {
        foreach (self::AREAS as $name) {
            if (Area::findByName($name) === null) {
                Area::query()->create(['name' => $name]);
            }
        }
    }

    private function seedCustomers(User $sales): void
    {
        $areas = Area::query()->whereIn('name', self::AREAS)->pluck('id')->all();
        $familyPhones = [];

        for ($index = 0; $index < 60; $index++) {
            $arabic = $index % 2 === 1;
            $lastName = fake()->randomElement($arabic ? self::ARABIC_LAST : self::ENGLISH_LAST);
            $name = fake()->randomElement($arabic ? self::ARABIC_FIRST : self::ENGLISH_FIRST).' '.$lastName;
            $wholesale = $index % 4 === 0;

            $factory = Customer::factory()->state([
                'area_id' => fake()->randomElement($areas),
                'created_at' => now()->subDays(fake()->numberBetween(0, 180))->subMinutes(fake()->numberBetween(0, 600)),
            ]);
            $factory = $wholesale ? $factory->wholesale() : $factory->retail();

            if ($wholesale) {
                $factory = $factory->state(['company_name' => fake()->randomElement(self::COMPANIES)]);
            }

            if ($index % 3 === 0) {
                $factory = $factory->withSecondaryPhone();
            }

            // Family members often share one phone number.
            if (isset($familyPhones[$lastName]) && $index % 5 === 0) {
                $factory = $factory->state(['phone' => $familyPhones[$lastName]]);
            }

            $customer = $factory->create([
                'name' => $name,
                'address' => $arabic ? 'شارع '.fake()->randomElement(['المدارس', 'الكنيسة', 'الجامع', 'الأرز', 'الحمرا']).'، بناية '.fake()->lastName() : fake()->streetAddress(),
                'floor' => (string) fake()->numberBetween(0, 9),
                'notes' => fake()->boolean(20) ? ($arabic ? 'يفضّل التواصل بعد الظهر' : 'Prefers calls after 2 pm') : null,
                'created_by' => $sales->id,
            ]);
            $familyPhones[$lastName] ??= $customer->phone;
        }
    }

    private function seedSuppliers(User $admin): void
    {
        foreach (self::SUPPLIERS as $index => $supplier) {
            Supplier::factory()->supplying($supplier['categories'])->create([
                'name' => $supplier['name'],
                'contact_person' => $supplier['contact'],
                'area_id' => Area::findByName($supplier['area'])?->id,
                'categories_note' => $supplier['note'] ?? null,
                'is_active' => $index !== 9,
                'created_by' => $admin->id,
            ]);
        }
    }

    /**
     * The catalog, each model with a generated photo. Wholesale prices are 85%
     * of retail and costs 55%, rounded to $10.
     */
    private function seedModels(User $admin): void
    {
        foreach (DemoCatalog::models() as $index => $entry) {
            $model = new FurnitureModel([
                'name' => $entry['name'],
                'category' => $entry['category'],
                'description' => $entry['description'] ?? null,
                'set_retail_price' => self::price($entry['set']),
                'set_wholesale_price' => self::price($entry['set'], 0.85),
                'set_cost_price' => self::price($entry['set'], 0.55),
                'is_active' => ! ($entry['inactive'] ?? false),
            ]);
            $model->forceFill(['created_by' => $admin->id, 'created_at' => now()->subDays(200 - $index * 6)])->save();

            foreach ($entry['pieces'] as $order => $piece) {
                $model->pieces()->save(new FurnitureModelPiece([
                    'name' => $piece['name'],
                    'size_type' => $piece['size'],
                    'length_cm' => $piece['length'] ?? null,
                    'depth_cm' => $piece['depth'] ?? null,
                    'retail_price' => self::price($piece['retail']),
                    'wholesale_price' => self::price($piece['retail'], 0.85),
                    'cost_price' => self::price($piece['retail'], 0.55),
                    'sort_order' => $order,
                ]));
            }

            $model->addMedia(DemoPhotos::make($entry['category'], $entry['color'], $index))
                ->usingName($entry['name'])
                ->usingFileName('demo-model-'.$model->id.'.jpg')
                ->toMediaCollection('photo');
        }
    }

    private function seedDisplayItems(User $sales): void
    {
        // Sold pieces went to the customers who came to the showroom.
        $buyers = Customer::query()->orderBy('id')->skip(20)->limit(10)->pluck('id');

        foreach (DemoCatalog::displayItems() as $index => $entry) {
            $model = FurnitureModel::query()->with('pieces')->where('name', $entry['model'])->first();

            if ($model === null) {
                continue;
            }

            $pieces = collect($entry['pieces'] ?? [])->map(function (int $quantity, string $name) use ($model): ?array {
                $piece = $model->pieces->firstWhere('name', $name);

                return $piece === null ? null : ['furniture_model_piece_id' => $piece->id, 'piece_name' => $piece->name, 'quantity' => $quantity, 'price' => (float) $piece->retail_price * $quantity];
            })->filter()->values();

            $price = $pieces->isEmpty()
                ? (float) ($model->set_retail_price ?? $model->pieces->sum(fn (FurnitureModelPiece $piece): float => (float) $piece->retail_price))
                : (float) $pieces->sum('price');

            $item = new ShowroomDisplayItem([
                'furniture_model_id' => $model->id,
                'sale_unit' => $pieces->isEmpty() ? SaleUnit::Set : SaleUnit::Pieces,
                'color' => $entry['color'],
                'price' => number_format($price, 2, '.', ''),
                'displayed_on' => now()->subDays($entry['days'])->toDateString(),
                // A piece that left for the warehouse starts on display and goes through the real action below.
                'status' => $entry['status'] === 'removed' ? DisplayStatus::OnDisplay : DisplayStatus::from($entry['status']),
                'status_changed_on' => $entry['status'] === 'removed' || ! isset($entry['changed']) ? null : now()->subDays($entry['changed'])->toDateString(),
                'sold_customer_id' => $entry['status'] === 'sold' ? $buyers->get($index % max(1, $buyers->count())) : null,
                'notes' => $entry['notes'] ?? null,
            ]);
            $item->created_by = $sales->id;
            $item->save();

            $item->pieces()->createMany($pieces->map(fn (array $piece): array => collect($piece)->except('price')->all())->all());

            if ($entry['photo'] !== null) {
                $item->addMedia(DemoPhotos::make($model->category, $entry['photo'], $index + 3))
                    ->usingName($model->name.', '.$entry['color'])
                    ->usingFileName('demo-display-'.$item->id.'.jpg')
                    ->toMediaCollection('photo');
            }

            if ($entry['status'] === 'removed') {
                MoveDisplayItemToWarehouse::handle($item->refresh(), now()->subDays($entry['changed'] ?? 1)->toDateString(), $sales->id);
            }
        }
    }

    /**
     * Fifteen preforms across every status, going through the real actions so
     * numbers, totals, payments and activity are what the app would produce.
     */
    private function seedPreforms(User $sales): void
    {
        $customers = Customer::query()->orderBy('id')->limit(15)->get();
        $models = FurnitureModel::query()->with('pieces')->where('is_active', true)->orderBy('id')->get();

        if ($customers->isEmpty() || $models->isEmpty()) {
            return;
        }

        foreach ($customers->values() as $index => $customer) {
            $input = $this->demoPreformInput($index, $models, $sales);
            $withoutPayment = PreparePreform::handle($input, $customer);
            $total = Money::toCents($withoutPayment['draft']?->attributes['total']);

            // Most customers leave about a third on signing; every fifth pays nothing yet.
            if ($index % 5 !== 4) {
                $input['first_payment'] = Money::fromCents(intdiv($total, 300) * 100);
                $input['payment_method'] = $index % 2 === 0 ? PaymentMethod::Cash->value : PaymentMethod::Whish->value;
            }

            $draft = PreparePreform::handle($input, $customer)['draft'];

            if ($draft === null) {
                continue;
            }

            $preform = SavePreform::handle(null, $draft, $sales);

            if ($index % 2 === 0 || $index >= 13) {
                GenerateProductionOrders::handle($preform, $sales->id);
            }

            if ($index % 4 === 0) {
                $preform->productionOrders()->get()->each(function (ProductionOrder $order) use ($sales, $index): void {
                    $order->forceFill([
                        'sent_at' => now()->subDays(3),
                        'sent_by' => $sales->id,
                        'updated_after_sending_at' => $index === 4 ? now()->subDay() : null,
                    ])->saveQuietly();
                });
            }

            match (true) {
                $index >= 13 => CancelPreform::handle($preform, $index === 13 ? 'Customer moved abroad' : 'الزبون غيّر رأيه', $sales),
                $index >= 10 => ChangePreformStatus::handle($preform, PreformStatus::Archived, null),
                $index >= 8 => ChangePreformStatus::handle($preform, PreformStatus::Pending, 'Waiting for the new apartment'),
                default => null,
            };
        }
    }

    /**
     * Lines rotate through full sets, chosen pieces and custom work, and every
     * third preform has a discount.
     *
     * @param  Collection<int, FurnitureModel>  $models
     * @return array<string, mixed>
     */
    private function demoPreformInput(int $index, Collection $models, User $sales): array
    {
        /** @var FurnitureModel $setModel */
        $setModel = $models->filter(fn (FurnitureModel $model): bool => $model->sellsSet())->values()->get($index % max(1, $models->filter->sellsSet()->count()));
        /** @var FurnitureModel|null $pieceModel */
        $pieceModel = $models->filter(fn (FurnitureModel $model): bool => $model->pieces->isNotEmpty())->values()->get(($index * 2) % max(1, $models->filter(fn (FurnitureModel $model): bool => $model->pieces->isNotEmpty())->count()));

        $lines = [[
            'type' => 'catalog',
            'furniture_model_id' => $setModel->id,
            'sale_unit' => SaleUnit::Set->value,
            'color' => fake()->randomElement(['Beige', 'بيج فاتح', 'Walnut', 'رمادي', 'Off-white']),
            'quantity' => $index % 7 === 6 ? 2 : 1,
        ]];

        if ($index % 3 === 1 && $pieceModel !== null) {
            $lines[] = [
                'type' => 'catalog',
                'furniture_model_id' => $pieceModel->id,
                'sale_unit' => SaleUnit::Pieces->value,
                'color' => 'Olive green',
                'pieces' => $pieceModel->pieces->take(2)->values()
                    ->map(fn (FurnitureModelPiece $piece, int $position): array => ['piece_id' => $piece->id, 'quantity' => $position + 1])
                    ->all(),
            ];
        }

        if ($index % 4 === 2) {
            $lines[] = [
                'type' => 'custom',
                'item_name' => $index % 8 === 2 ? 'Custom TV unit, 240 cm' : 'مكتبة حسب الطلب',
                'color' => 'Walnut',
                'notes' => 'Measure on site before cutting',
                'quantity' => 1,
                'unit_price' => '850',
            ];
        }

        // Some of it comes from suppliers: the third preform's custom work, and
        // part of the seventh preform's first item.
        if ($index === 2) {
            $lines[count($lines) - 1]['source'] = LineSource::Supplier->value;
        }

        if ($index === 6) {
            $lines[0]['source'] = LineSource::Mixed->value;
        }

        $discount = match ($index % 6) {
            1 => ['discount_type' => DiscountType::Percent->value, 'discount_value' => '10'],
            4 => ['discount_type' => DiscountType::Amount->value, 'discount_value' => '150'],
            default => [],
        };

        $orderDate = now()->subDays(45 - $index * 3);

        return [
            'seller_id' => $sales->id,
            'order_date' => $orderDate->toDateString(),
            'delivery_date' => $orderDate->copy()->addDays(35)->toDateString(),
            'notes' => $index % 5 === 0 ? 'Call one day before delivery' : null,
            'lines' => $lines,
            ...$discount,
        ];
    }

    /**
     * A USD price as a decimal string, scaled and rounded to $10.
     */
    private static function price(?int $retail, float $factor = 1.0): ?string
    {
        if ($retail === null) {
            return null;
        }

        $value = $factor === 1.0 ? $retail : round($retail * $factor / 10) * 10;

        return number_format($value, 2, '.', '');
    }
}
