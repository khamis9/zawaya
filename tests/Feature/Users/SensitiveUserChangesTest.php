<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\CashBoxClosing;
use App\Models\CashBoxEntry;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function userEdit(User $user, array $overrides = []): array
{
    return [
        'name' => $user->name,
        'email' => $user->email,
        'role' => $user->primaryRole()?->value,
        'locale' => $user->locale->value,
        'is_active' => true,
        ...$overrides,
    ];
}

/**
 * A row of the table, naming nobody the test looks at.
 */
function ownedRecord(string $table): int
{
    return match ($table) {
        'customers' => Customer::factory()->create()->id,
        'suppliers' => Supplier::factory()->create()->id,
        'employees' => Employee::factory()->create()->id,
        'furniture_models' => FurnitureModel::factory()->create()->id,
        'showroom_display_items' => ShowroomDisplayItem::factory()->create()->id,
        'preforms' => Preform::factory()->create()->id,
        'preform_lines' => Preform::factory()->create()->lines()->create(['item_name' => 'Sofa', 'line_total' => '100'])->id,
        'payments' => Payment::factory()->create()->id,
        'production_orders' => ProductionOrder::factory()->create()->id,
        'supplier_orders' => SupplierOrder::factory()->create()->id,
        'supplier_items' => SupplierItem::factory()->create()->id,
        'supplier_payments' => SupplierPayment::factory()->create()->id,
        'stock_items' => StockItem::factory()->create()->id,
        'maintenance_requests' => MaintenanceRequest::factory()->create()->id,
        'cash_box_entries' => CashBoxEntry::factory()->create()->id,
        'cash_box_closings' => CashBoxClosing::factory()->create()->id,
    };
}

describe('password confirmation', function () {
    test('changing a role asks for the password first and changes nothing', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), userEdit($user, ['role' => 'accounting', 'name' => 'New Name']))
            ->assertRedirect(route('password.confirm'));

        expect($user->fresh()->primaryRole())->toBe(RoleName::Sales)
            ->and($user->fresh()->name)->toBe($user->name);
    });

    test('resetting a password asks for the password first', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.password', $user), ['password' => 'a-new-password'])
            ->assertRedirect(route('password.confirm'));

        expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
    });

    test('a JSON request is told to confirm', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($this->admin)
            ->putJson(route('admin.users.password', $user), ['password' => 'a-new-password'])
            ->assertStatus(423);
    });

    test('a confirmation lasts three hours', function (int $minutesAgo, bool $accepted) {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($this->admin)
            ->withSession(['auth.password_confirmed_at' => time() - $minutesAgo * 60])
            ->put(route('admin.users.update', $user), userEdit($user, ['role' => 'accounting']));

        expect($user->fresh()->primaryRole())->toBe($accepted ? RoleName::Accounting : RoleName::Sales);
    })->with([
        'confirmed 2 hours 55 minutes ago' => [175, true],
        'confirmed over 3 hours ago' => [181, false],
    ]);

    test('other edits need no password', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), userEdit($user, ['name' => 'New Name', 'is_active' => false]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect($user->fresh()->name)->toBe('New Name')
            ->and($user->fresh()->is_active)->toBeFalse();
    });

    test('creating a user needs no password', function () {
        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'name' => 'Rana Khoury',
                'email' => 'rana@zawaya.test',
                'role' => 'accounting',
                'locale' => 'en',
                'is_active' => true,
                'password' => 'a-new-password',
            ])
            ->assertSessionHasNoErrors();

        expect(User::query()->where('email', 'rana@zawaya.test')->exists())->toBeTrue();
    });

    test('someone without the permission is refused, not asked to confirm', function () {
        $user = User::factory()->withRole(RoleName::Accounting)->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('admin.users.update', $user), userEdit($user, ['role' => 'sales']))
            ->assertForbidden();
    });
});

describe('permanent deletion', function () {
    test('an account with activity can only be kept', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();
        // Anything they did, even something that leaves no other trace.
        $this->actingAs($user);
        Customer::factory()->create()->update(['name' => 'Renamed']);
        $user->delete();

        $this->actingAs($this->admin)
            ->delete(route('admin.users.force-delete', $user))
            ->assertInertiaFlash('toast.message', __('users.errors.has_linked_data'));

        expect(User::withTrashed()->find($user->id))->not->toBeNull();
    });

    test('every column that names a user keeps the account', function (string $table, string $column) {
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $other = User::factory()->withRole(RoleName::Sales)->create();
        $user->delete();

        expect($user->hasLinkedData())->toBeFalse();

        // One row naming the user, made by its factory and then pointed at them.
        $id = match ($table) {
            'users' => $other->id,
            'weekly_plans' => DB::table('weekly_plans')->insertGetId(['week_start' => '2026-11-30', 'generated_at' => now(), 'data' => '{}']),
            default => ownedRecord($table),
        };
        DB::table($table)->where('id', $id)->update([$column => $user->id]);

        expect($user->hasLinkedData())->toBeTrue();
    })->with(function () {
        foreach (User::LINKED_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                yield "{$table}.{$column}" => [$table, $column];
            }
        }
    });

    test('the list of columns matches the database', function () {
        $inDatabase = collect(DB::select(<<<'SQL'
            SELECT tc.table_name, kcu.column_name
            FROM information_schema.table_constraints tc
            JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = tc.constraint_name AND kcu.table_schema = tc.table_schema
            JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name AND ccu.table_schema = tc.table_schema
            WHERE tc.constraint_type = 'FOREIGN KEY' AND ccu.table_name = 'users' AND tc.table_schema = current_schema()
            SQL))
            ->map(fn (object $row): string => $row->table_name.'.'.$row->column_name)
            ->sort()
            ->values()
            ->all();

        $listed = collect(User::LINKED_COLUMNS)
            ->flatMap(fn (array $columns, string $table): array => array_map(fn (string $column): string => "{$table}.{$column}", $columns))
            ->sort()
            ->values()
            ->all();

        expect($listed)->toBe($inDatabase);
    });

    test('setting their own password does not keep an account', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $user->setPassword('a-new-password', $user)->saveQuietly();

        expect($user->hasLinkedData())->toBeFalse();
    });

    test('what others did to the account does not count', function () {
        $this->actingAs($this->admin);
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $user->update(['name' => 'Corrected']);
        $user->delete();

        expect($user->hasLinkedData())->toBeFalse();
    });

    test('the page offers deletion only when the server would do it', function () {
        $unused = User::factory()->withRole(RoleName::Sales)->create();
        $used = User::factory()->withRole(RoleName::Sales)->create();
        Customer::factory()->create(['created_by' => $used->id]);
        $live = User::factory()->withRole(RoleName::Sales)->create();
        $unused->delete();
        $used->delete();

        foreach ([[$unused, true], [$used, false], [$live, false]] as [$user, $offered]) {
            $this->actingAs($this->admin)
                ->get(route('admin.users.show', $user))
                ->assertInertia(fn (Assert $page) => $page->where('can_purge', $offered));
        }
    });

    test('someone who only manages users is never offered it', function () {
        Role::findByName(RoleName::Sales->value)->givePermissionTo([PermissionName::UsersView->value, PermissionName::UsersDelete->value]);
        $archived = User::factory()->withRole(RoleName::Accounting)->create();
        $archived->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('admin.users.show', $archived))
            ->assertInertia(fn (Assert $page) => $page->where('can_purge', false));
    });
});
