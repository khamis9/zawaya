<?php

use App\Enums\Locale;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\SupplierOrderStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // Role changes and password resets ask for the password first. These tests
    // are about what happens once it is confirmed (SensitiveUserChangesTest
    // covers the asking).
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * A stored session row for the user, as the database session driver keeps it.
 */
function storeSessionFor(User $user): void
{
    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);
}

describe('index', function () {
    test('lists users with their role, filtered by role and status', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Aya Admin']);
        User::factory()->withRole(RoleName::Sales)->create(['name' => 'Sami Sales']);
        User::factory()->withRole(RoleName::Sales)->inactive()->create(['name' => 'Ines Inactive']);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['filter' => ['role' => 'sales', 'status' => 'active']]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Sami Sales')
                ->where('users.data.0.role', 'sales')
                ->where('table.filters', ['role' => 'sales', 'status' => 'active']));
    });

    test('searches users by name, email or phone digits', function (string $term) {
        $admin = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Aya Admin']);
        User::factory()->withRole(RoleName::Sales)->create([
            'name' => 'Rami Haddad',
            'email' => 'rami@zawaya.test',
            'phone' => '71123456',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['search' => $term]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Rami Haddad'));
    })->with([
        'name' => 'haddad',
        'email' => 'rami@',
        'phone' => '71 123',
    ]);

    test('is forbidden to roles without the users permission', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
            ->get(route('admin.users.index'))
            ->assertForbidden();
    });
});

describe('store', function () {
    test('creates a verified user with the chosen role and a normalized phone', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->from(route('admin.users.index'))
            ->post(route('admin.users.store'), [
                'name' => 'Rana Khoury',
                'email' => 'Rana@Zawaya.test',
                'phone' => '+961 3 123 456',
                'role' => 'sales',
                'locale' => 'ar',
                'is_active' => true,
                'password' => 'a-strong-password',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertInertiaFlash('saved.user.email', 'rana@zawaya.test');

        $user = User::query()->where('email', 'rana@zawaya.test')->sole();

        expect($user->hasRole(RoleName::Sales))->toBeTrue()
            ->and($user->phone)->toBe('03123456')
            ->and($user->locale)->toBe(Locale::Ar)
            ->and($user->email_verified_at)->not->toBeNull()
            ->and(Hash::check('a-strong-password', $user->password))->toBeTrue();
    });

    test('rejects a missing role, a taken email and an invalid phone', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create(['email' => 'taken@zawaya.test']);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Someone',
                'email' => 'taken@zawaya.test',
                'phone' => '12',
                'locale' => 'en',
                'is_active' => true,
                'password' => 'a-strong-password',
            ])
            ->assertSessionHasErrors([
                'email',
                'role',
                'phone' => __('phone.invalid'),
            ]);
    });

    test('is forbidden to roles that cannot create users', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->post(route('admin.users.store'), [])
            ->assertForbidden();
    });
});

describe('update', function () {
    test('changes the role and logs it in the activity history', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'accounting',
                'locale' => 'en',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->primaryRole())->toBe(RoleName::Accounting);

        $entry = Activity::query()->where('subject_id', $user->id)->where('event', 'updated')->latest('id')->first();

        expect($entry->attribute_changes->toArray())->toBe([
            'attributes' => ['role' => 'accounting'],
            'old' => ['role' => 'sales'],
        ]);
    });

    test('deactivating a user signs them out everywhere', function () {
        config(['session.driver' => 'database']);
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create(['remember_token' => 'old-token']);
        storeSessionFor($user);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), [
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'sales',
                'locale' => 'en',
                'is_active' => false,
            ])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->is_active)->toBeFalse()
            ->and($user->fresh()->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    });
});

describe('safety rules', function () {
    test('an administrator cannot deactivate their own account', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'admin',
                'locale' => 'en',
                'is_active' => false,
            ])
            ->assertSessionHasErrors(['is_active' => __('users.errors.self_deactivate')]);

        expect($admin->fresh()->is_active)->toBeTrue();
    });

    test('an administrator cannot remove their own administrator role', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'sales',
                'locale' => 'en',
                'is_active' => true,
            ])
            ->assertSessionHasErrors(['role' => __('users.errors.self_demote')]);

        expect($admin->fresh()->isAdmin())->toBeTrue();
    });

    test('an administrator cannot archive their own account', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors(['user' => __('users.errors.self_archive')]);

        expect($admin->fresh()->trashed())->toBeFalse();
    });

    test('the last active administrator cannot be demoted, deactivated or archived', function (string $action) {
        // A non-admin who was granted user management through the roles matrix.
        Role::findByName(RoleName::Sales->value)->givePermissionTo([
            PermissionName::UsersUpdate->value,
            PermissionName::UsersDelete->value,
        ]);
        $manager = User::factory()->withRole(RoleName::Sales)->create();
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        User::factory()->withRole(RoleName::Admin)->inactive()->create();

        $payload = ['name' => $admin->name, 'email' => $admin->email, 'locale' => 'en'];

        $response = match ($action) {
            'demote' => $this->actingAs($manager)->put(route('admin.users.update', $admin), [...$payload, 'role' => 'sales', 'is_active' => true]),
            'deactivate' => $this->actingAs($manager)->put(route('admin.users.update', $admin), [...$payload, 'role' => 'admin', 'is_active' => false]),
            'archive' => $this->actingAs($manager)->delete(route('admin.users.destroy', $admin)),
        };

        $response->assertSessionHasErrors();
        expect(collect(session('errors')->all()))->toContain(__('users.errors.last_admin'));

        $admin->refresh();
        expect($admin->isAdmin())->toBeTrue()
            ->and($admin->is_active)->toBeTrue()
            ->and($admin->trashed())->toBeFalse();
    })->with(['demote', 'deactivate', 'archive']);

    test('another administrator can be demoted while one active administrator remains', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $other = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $other), [
                'name' => $other->name,
                'email' => $other->email,
                'role' => 'sales',
                'locale' => 'en',
                'is_active' => true,
            ])
            ->assertSessionHasNoErrors();

        expect($other->fresh()->primaryRole())->toBe(RoleName::Sales);
    });
});

describe('password reset', function () {
    test('sets the new password, signs the user out everywhere and logs the reset', function () {
        config(['session.driver' => 'database']);
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create(['remember_token' => 'old-token']);
        storeSessionFor($user);

        // Confirmed again: the other session driver starts empty.
        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put(route('admin.users.password', $user), ['password' => 'brand-new-password'])
            ->assertSessionHasNoErrors();

        $user->refresh();

        expect(Hash::check('brand-new-password', $user->password))->toBeTrue()
            ->and($user->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(Activity::query()->where('subject_id', $user->id)->where('event', 'password_reset')->exists())->toBeTrue();
    });

    test('an administrator cannot reset their own password here', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();

        $this->actingAs($admin)
            ->put(route('admin.users.password', $admin), ['password' => 'brand-new-password'])
            ->assertSessionHasErrors(['password' => __('users.errors.self_password')]);
    });
});

describe('archive and delete', function () {
    test('archiving signs the user out and restore brings the account back', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create(['remember_token' => 'old-token']);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect(route('admin.users.index'));

        expect($user->fresh()->trashed())->toBeTrue()
            ->and($user->fresh()->remember_token)->not->toBe('old-token');

        $this->actingAs($admin)->put(route('admin.users.restore', $user));

        expect($user->fresh()->trashed())->toBeFalse();
    });

    test('a user must be archived before being deleted permanently', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $user))
            ->assertInertiaFlash('toast.message', __('common.archive_first'));

        expect(User::withTrashed()->find($user->id))->not->toBeNull();
    });

    test('an archived user who added records cannot be deleted permanently', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create();
        Customer::factory()->create(['created_by' => $user->id]);
        $user->delete();

        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $user))
            ->assertInertiaFlash('toast.message', __('users.errors.has_linked_data'));

        expect(User::withTrashed()->find($user->id))->not->toBeNull();
    });

    test('a user named on money records is refused with a message, not a database error', function (string $record) {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Accounting)->create();

        match ($record) {
            'supplier payment' => SupplierPayment::factory()->create(['paid_by' => $user->id]),
            'voided payment' => Payment::factory()->create(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => 'Twice']),
            'cancelled supplier order' => SupplierOrder::factory()->create(['status' => SupplierOrderStatus::Cancelled, 'cancelled_by' => $user->id]),
        };
        $user->delete();

        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $user))
            ->assertInertiaFlash('toast.message', __('users.errors.has_linked_data'));

        expect(User::withTrashed()->find($user->id))->not->toBeNull();
    })->with(['supplier payment', 'voided payment', 'cancelled supplier order']);

    test('an archived user without records is deleted permanently by an administrator, with their bell and devices', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => []]);
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'key', 'token');
        $user->delete();

        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $user))
            ->assertRedirect(route('admin.users.index', ['filter' => ['status' => 'archived']]));

        expect(User::withTrashed()->find($user->id))->toBeNull()
            ->and(DB::table('notifications')->where('notifiable_id', $user->id)->exists())->toBeFalse()
            ->and(DB::table('push_subscriptions')->where('subscribable_id', $user->id)->exists())->toBeFalse();
    });

    test('only administrators can delete permanently', function () {
        Role::findByName(RoleName::Sales->value)->givePermissionTo(PermissionName::UsersDelete->value);
        $user = User::factory()->withRole(RoleName::Accounting)->create();
        $user->delete();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->delete(route('admin.users.force-delete', $user))
            ->assertForbidden();
    });
});

describe('show', function () {
    test('shows the account, its permissions and its activity', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $user = User::factory()->withRole(RoleName::Factory)->create();

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/show')
                ->where('user.id', $user->id)
                ->where('user.role', 'factory')
                ->where('permissions', ['production_orders.view', 'warehouse.view', 'models.view'])
                ->missing('activity')
                ->loadDeferredProps(fn (Assert $reload) => $reload->has('activity')));
    });
});
