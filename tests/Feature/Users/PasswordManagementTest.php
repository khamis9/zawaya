<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Aya Admin']);
    // Role changes and password resets ask for the password first. These tests
    // are about what happens once it is confirmed (SensitiveUserChangesTest
    // covers the asking).
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * Production's rules, without the leaked-password lookup (an outside service).
 */
function useStrictPasswordRules(): void
{
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newUserPayload(array $overrides = []): array
{
    return [
        'name' => 'Rana Khoury',
        'email' => 'rana@zawaya.test',
        'role' => 'sales',
        'locale' => 'en',
        'is_active' => true,
        ...$overrides,
    ];
}

/**
 * A non-administrator who manages users through the roles matrix.
 */
function userManager(): User
{
    Role::findByName(RoleName::Sales->value)->givePermissionTo([
        PermissionName::UsersView->value,
        PermissionName::UsersCreate->value,
        PermissionName::UsersUpdate->value,
        PermissionName::UsersDelete->value,
    ]);

    return User::factory()->withRole(RoleName::Sales)->create();
}

// One the admin types, and one shaped like the generator's (resources/js/lib/passwords.ts).
dataset('passwords an admin sets', [
    'typed' => 'Showroom-Door-2026!',
    'generated' => 'q7R#mT2x_Kp9=wZa',
]);

describe('setting a password', function () {
    test('a new account signs in with the password the administrator set', function (string $password) {
        useStrictPasswordRules();
        $this->freezeSecond();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), newUserPayload(['password' => $password]))
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'rana@zawaya.test')->sole();

        expect(Hash::check($password, $user->password))->toBeTrue()
            ->and($user->password_changed_at->equalTo(now()))->toBeTrue()
            ->and($user->password_changed_by)->toBe($this->admin->id);

        Auth::logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => $password])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    })->with('passwords an admin sets');

    test('a reset records when and by whom, and the new password signs in', function (string $password) {
        useStrictPasswordRules();
        $user = User::factory()->withRole(RoleName::Sales)->create(['remember_token' => 'old-token']);
        $this->freezeSecond();

        $this->actingAs($this->admin)
            ->put(route('admin.users.password', $user), ['password' => $password])
            ->assertSessionHasNoErrors();

        $user->refresh();

        expect(Hash::check($password, $user->password))->toBeTrue()
            ->and($user->password_changed_at->equalTo(now()))->toBeTrue()
            ->and($user->password_changed_by)->toBe($this->admin->id)
            // Signed out everywhere.
            ->and($user->remember_token)->not->toBe('old-token')
            ->and(Activity::query()->where('event', 'password_reset')->sole()->causer_id)->toBe($this->admin->id);

        Auth::logout();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => $password])->assertRedirect(route('dashboard'));
    })->with('passwords an admin sets');

    test('a password below the strength rules is refused, on a new account and on a reset', function (string $password) {
        useStrictPasswordRules();
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $before = $user->password;

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), newUserPayload(['password' => $password]))
            ->assertSessionHasErrors('password');
        $this->actingAs($this->admin)
            ->put(route('admin.users.password', $user), ['password' => $password])
            ->assertSessionHasErrors('password');

        expect(User::query()->where('email', 'rana@zawaya.test')->exists())->toBeFalse()
            ->and($user->fresh()->password)->toBe($before)
            ->and($user->fresh()->password_changed_at)->toBeNull();
    })->with([
        'too short' => 'Ab1!ab1!',
        'one case' => 'showroom-door-2026!',
        'no number' => 'Showroom-Door-Open!',
        'no symbol' => 'ShowroomDoor2026',
    ]);

    test('the password is never written to the activity log or sent back', function () {
        $secret = 'very-secret-password';

        $this->actingAs($this->admin)->post(route('admin.users.store'), newUserPayload(['password' => $secret]));
        $user = User::query()->where('email', 'rana@zawaya.test')->sole();
        $this->actingAs($this->admin)->put(route('admin.users.password', $user), ['password' => $secret.'-2']);

        $logged = Activity::query()->get()->toJson();
        $page = (string) $this->actingAs($this->admin)->get(route('admin.users.show', $user))->getContent();

        expect($logged)->not->toContain($secret)
            ->not->toContain($user->fresh()->password)
            ->and($page)->not->toContain($secret)
            ->not->toContain('$2y$');
    });

    test('changing your own password records you', function () {
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $this->freezeSecond();

        $this->actingAs($user)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'my-own-new-password',
                'password_confirmation' => 'my-own-new-password',
            ])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->password_changed_by)->toBe($user->id)
            ->and($user->fresh()->password_changed_at->equalTo(now()))->toBeTrue();
    });

    test('the first administrator\'s password is recorded as set by the system, once', function () {
        // A fresh installation: the seeder only creates an administrator when there is none.
        $this->admin->syncRoles([]);
        config(['zawaya.admin.email' => 'first@zawaya.test', 'zawaya.admin.password' => 'seeded-password']);
        $this->travelTo('2026-11-01 08:00:00');
        $this->seed(AdminUserSeeder::class);

        $this->travelTo('2026-11-20 08:00:00');
        $this->seed(AdminUserSeeder::class);

        $admin = User::query()->where('email', 'first@zawaya.test')->sole();

        expect($admin->password_changed_at->toDateString())->toBe('2026-11-01')
            ->and($admin->password_changed_by)->toBeNull()
            ->and($admin->email_verified_at)->not->toBeNull()
            ->and(Hash::check('seeded-password', $admin->password))->toBeTrue();
    });
});

describe('password last changed', function () {
    test('the user page shows when and by whom, and what a password needs', function () {
        useStrictPasswordRules();
        $user = User::factory()->withRole(RoleName::Sales)->create();
        $this->travelTo('2026-11-20 10:30:00');
        $this->actingAs($this->admin)->put(route('admin.users.password', $user), ['password' => 'Showroom-Door-2026!']);

        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $user))
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.password_changed_at', fn (string $at) => str_starts_with($at, '2026-11-20T10:30:00'))
                ->where('user.password_changed_by', ['id' => $this->admin->id, 'name' => 'Aya Admin'])
                ->where('password_rules', ['min' => 12, 'mixed_case' => true, 'letters' => true, 'numbers' => true, 'symbols' => true, 'uncompromised' => false])
                ->missing('user.password'));
    });

    test('it is an optional column of the users list, kept in the URL and sortable', function () {
        $this->admin->forceFill(['password_changed_at' => '2026-11-02'])->saveQuietly();
        User::factory()->withRole(RoleName::Sales)->create(['name' => 'Early Bird'])
            ->forceFill(['password_changed_at' => '2026-11-01'])->saveQuietly();

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page->where('table.columns', []));

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['columns' => 'password_changed,password', 'sort' => 'password_changed']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.columns', ['password_changed'])
                ->where('table.sort', 'password_changed')
                ->where('users.data.0.name', 'Early Bird')
                ->where('users.data.1.password_changed_by', null));
    });
});

describe('administrator accounts', function () {
    test('only an administrator resets, edits or archives one', function (string $action) {
        $manager = userManager();
        $other = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Second Admin']);
        $before = $other->password;
        $payload = ['name' => 'Renamed', 'email' => $other->email, 'role' => 'admin', 'locale' => 'en', 'is_active' => true];

        $response = match ($action) {
            'reset' => $this->actingAs($manager)->put(route('admin.users.password', $other), ['password' => 'taken-over-password']),
            'edit' => $this->actingAs($manager)->put(route('admin.users.update', $other), $payload),
            'archive' => $this->actingAs($manager)->delete(route('admin.users.destroy', $other)),
        };

        $response->assertSessionHasErrors();
        expect(session('errors')->all())->toContain(__('users.errors.admin_only'))
            ->and($other->fresh()->password)->toBe($before)
            ->and($other->fresh()->name)->toBe('Second Admin')
            ->and($other->fresh()->trashed())->toBeFalse();
    })->with(['reset', 'edit', 'archive']);

    test('only an administrator restores an archived one', function () {
        $manager = userManager();
        $other = User::factory()->withRole(RoleName::Admin)->create();
        $other->delete();

        $this->actingAs($manager)
            ->put(route('admin.users.restore', $other))
            ->assertSessionHasErrors(['user' => __('users.errors.admin_only')]);

        expect($other->fresh()->trashed())->toBeTrue();
    });

    test('only an administrator hands out the administrator role', function () {
        $manager = userManager();
        $employee = User::factory()->withRole(RoleName::Factory)->create();

        $this->actingAs($manager)
            ->post(route('admin.users.store'), newUserPayload(['role' => 'admin', 'password' => 'a-strong-password']))
            ->assertSessionHasErrors(['role' => __('users.errors.admin_only')]);

        // Neither to someone else nor to themselves.
        foreach ([$employee, $manager] as $target) {
            $this->actingAs($manager)
                ->put(route('admin.users.update', $target), ['name' => $target->name, 'email' => $target->email, 'role' => 'admin', 'locale' => 'en', 'is_active' => true])
                ->assertSessionHasErrors(['role' => __('users.errors.admin_only')]);
        }

        expect(User::query()->where('email', 'rana@zawaya.test')->exists())->toBeFalse()
            ->and($employee->fresh()->isAdmin())->toBeFalse()
            ->and($manager->fresh()->isAdmin())->toBeFalse();
    });

    test('a user manager still manages everyone else', function () {
        $manager = userManager();
        $employee = User::factory()->withRole(RoleName::Factory)->create();

        $this->actingAs($manager)
            ->put(route('admin.users.password', $employee), ['password' => 'a-new-password'])
            ->assertSessionHasNoErrors();

        $this->actingAs($manager)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.data', function ($users) use ($employee) {
                    $rows = collect($users)->keyBy('id');

                    return $rows[$employee->id]['can_manage'] === true
                        && $rows[$this->admin->id]['can_manage'] === false
                        && $rows->every(fn (array $row) => $row['can_impersonate'] === false);
                }));

        expect($employee->fresh()->password_changed_by)->toBe($manager->id);
    });
});
