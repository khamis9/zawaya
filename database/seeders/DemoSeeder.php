<?php

namespace Database\Seeders;

use App\Enums\Locale;
use App\Enums\ProductCategory;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Activitylog\Facades\Activity;

/**
 * Realistic sample data for trying the app locally:
 * php artisan db:seed --class=DemoSeeder
 *
 * Never runs outside the local environment, and runs only once.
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
     * @var list<array{name: string, contact: string, categories: list<ProductCategory>, area: string, note?: string}>
     */
    private const array SUPPLIERS = [
        ['name' => 'Bekaa Timber', 'contact' => 'Antoine Maalouf', 'categories' => [ProductCategory::LivingRooms, ProductCategory::Bedrooms, ProductCategory::Tables], 'area' => 'Zahle'],
        ['name' => 'مصنع الأرز للإسفنج', 'contact' => 'سليم الحاج', 'categories' => [ProductCategory::LivingRooms, ProductCategory::Bedrooms], 'area' => 'Choueifat'],
        ['name' => 'Gemmayzeh Fabrics', 'contact' => 'Rania Sfeir', 'categories' => [ProductCategory::LivingRooms, ProductCategory::Curtains], 'area' => 'Achrafieh'],
        ['name' => 'Kassab Hardware', 'contact' => 'Michel Kassab', 'categories' => [ProductCategory::Other], 'area' => 'Bourj Hammoud', 'note' => 'Hinges, handles, rails'],
        ['name' => 'Nahas Upholstery Supplies', 'contact' => 'Pierre Nahas', 'categories' => [ProductCategory::LivingRooms], 'area' => 'Dekwaneh'],
        ['name' => 'Orient Glass & Mirrors', 'contact' => 'Hassan Itani', 'categories' => [ProductCategory::Tables, ProductCategory::DiningRooms], 'area' => 'Saida'],
        ['name' => 'مفروشات الشمال للخشب', 'contact' => 'عمر الأيوبي', 'categories' => [ProductCategory::DiningRooms, ProductCategory::Bedrooms], 'area' => 'Tripoli'],
        ['name' => 'Al Masri Curtains', 'contact' => 'Samir Masri', 'categories' => [ProductCategory::Curtains], 'area' => 'Hamra'],
        ['name' => 'Zahle Marble', 'contact' => 'Fouad Skaff', 'categories' => [ProductCategory::Kitchens, ProductCategory::Tables], 'area' => 'Zahle'],
        ['name' => 'Phoenicia Paints', 'contact' => 'Nabil Chidiac', 'categories' => [ProductCategory::Other], 'area' => 'Jdeideh', 'note' => 'Lacquer and wood stains'],
        ['name' => 'مطابخ الجبل', 'contact' => 'وسيم أبو شقرا', 'categories' => [ProductCategory::Kitchens], 'area' => 'Aley'],
        ['name' => 'Jounieh Lighting', 'contact' => 'Christelle Bou Khalil', 'categories' => [ProductCategory::Other], 'area' => 'Jounieh', 'note' => 'Lamps and fixtures'],
    ];

    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command?->error('DemoSeeder only runs in the local environment.');

            return;
        }

        if (User::query()->where('email', 'sales@zawaya.test')->exists()) {
            $this->command?->warn('Demo data is already loaded.');

            return;
        }

        $this->call([RolesAndPermissionsSeeder::class, AreaSeeder::class]);

        fake()->seed(2026);

        $users = $this->seedUsers();

        Activity::defaultCauser($users[RoleName::Sales->value], function (): void {
            $this->seedCustomers();
        });

        Activity::defaultCauser($users[RoleName::Admin->value], function (): void {
            $this->seedSuppliers();
        });
    }

    /**
     * @return array<string, User>
     */
    private function seedUsers(): array
    {
        $users = [];

        foreach (self::USERS as $email => $user) {
            $users[$user['role']->value] = User::factory()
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

    private function seedCustomers(): void
    {
        $areas = Area::query()->whereIn('name', AreaSeeder::AREAS)->pluck('id')->all();
        $sales = User::query()->where('email', 'sales@zawaya.test')->firstOrFail();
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

    private function seedSuppliers(): void
    {
        $admin = User::query()->where('email', 'admin.demo@zawaya.test')->firstOrFail();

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
}
