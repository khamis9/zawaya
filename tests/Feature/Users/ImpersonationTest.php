<?php

use App\Enums\Locale;
use App\Enums\NotificationType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Support\Impersonation;
use App\Support\UserSessions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->withRole(RoleName::Admin)->create(['name' => 'Aya Admin', 'password' => 'admin-password']);
    $this->employee = User::factory()->withRole(RoleName::Sales)->create(['name' => 'Sami Sales', 'password' => 'employee-password']);
});

/**
 * Forget the cached guards, so the next request reads who is signed in from the
 * session, as a browser's would.
 */
function nextRequest(): void
{
    Auth::forgetGuards();
    app()->forgetInstance('auth.driver');
}

/**
 * Sign in through the real login form.
 */
function signInAs(User $user, string $password): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => $password])
        ->assertRedirect(route('dashboard'));
    nextRequest();
}

function logInAs(User $employee, string $adminPassword = 'admin-password'): TestResponse
{
    $response = test()->post(route('admin.users.impersonate', $employee), ['password' => $adminPassword]);
    nextRequest();

    return $response;
}

function startImpersonating(User $admin, User $employee): void
{
    signInAs($admin, 'admin-password');
    logInAs($employee)->assertRedirect(route('dashboard'));
}

function returnToAdmin(): TestResponse
{
    $response = test()->delete(route('impersonation.destroy'));
    nextRequest();

    return $response;
}

/**
 * Who the next request is signed in as.
 */
function signedInId(): ?int
{
    nextRequest();

    return Auth::guard('web')->id() === null ? null : (int) Auth::guard('web')->id();
}

/**
 * Let a sales employee manage users through the roles matrix, so refusals while
 * impersonating can't come from a missing permission.
 */
function grantSalesUserManagement(): void
{
    Role::findByName(RoleName::Sales->value)->givePermissionTo([
        PermissionName::UsersView->value,
        PermissionName::UsersCreate->value,
        PermissionName::UsersUpdate->value,
        PermissionName::UsersDelete->value,
    ]);
}

describe('starting and returning', function () {
    test('an administrator logs in as an employee and returns to their own account', function () {
        startImpersonating($this->admin, $this->employee);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $this->employee->id)
            ->where('auth.roles', ['sales'])
            ->where('impersonation', ['name' => 'Sami Sales']));

        returnToAdmin()->assertRedirect(route('admin.users.show', $this->employee));

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $this->admin->id)
            ->where('impersonation', null));
        expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
    });

    test('the bell and the search refreshing on every page do not use up the limit on starting', function () {
        signInAs($this->admin, 'admin-password');

        // A few pages: each one refreshes the bell; a search or two.
        foreach (range(1, 8) as $page) {
            $this->getJson(route('notifications.latest'))->assertOk();
            $this->getJson(route('search', ['q' => 'sami']))->assertOk();
            nextRequest();
        }

        logInAs($this->employee)->assertRedirect(route('dashboard'));
    });

    test('starting and returning are logged on the employee, by the administrator', function () {
        startImpersonating($this->admin, $this->employee);
        returnToAdmin();

        $entries = Activity::query()->where('event', 'like', 'impersonation_%')->orderBy('id')->get();

        expect($entries->pluck('event')->all())->toBe(['impersonation_started', 'impersonation_stopped'])
            ->and($entries->pluck('subject_id')->all())->toBe([$this->employee->id, $this->employee->id])
            ->and($entries->pluck('causer_id')->all())->toBe([$this->admin->id, $this->admin->id])
            ->and($entries->filter(fn (Activity $entry) => $entry->properties?->has('impersonated_by')))->toBeEmpty();
    });

    test('asks for the administrator\'s own password every time', function (string $password) {
        signInAs($this->admin, 'admin-password');
        // A password confirmed moments ago isn't enough.
        session()->put('auth.password_confirmed_at', time());

        logInAs($this->employee, $password)->assertSessionHasErrors('password');

        expect(signedInId())->toBe($this->admin->id)
            ->and(Activity::query()->where('event', 'impersonation_started')->exists())->toBeFalse();
    })->with(['wrong' => 'not-the-password', 'empty' => '', 'the employee\'s' => 'employee-password']);

    test('stops guessing after six attempts a minute', function () {
        signInAs($this->admin, 'admin-password');

        foreach (range(1, 6) as $attempt) {
            logInAs($this->employee, 'guess-'.$attempt)->assertSessionHasErrors('password');
        }

        logInAs($this->employee)->assertTooManyRequests();
        expect(signedInId())->toBe($this->admin->id);
    });

    test('refuses themselves, another administrator and a deactivated account', function (Closure $target) {
        signInAs($this->admin, 'admin-password');
        $user = $target($this->admin);

        logInAs($user)->assertSessionHasErrors(['user' => __('impersonation.errors.not_allowed')]);

        expect(signedInId())->toBe($this->admin->id)
            ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
    })->with([
        'themselves' => [fn (User $admin) => $admin],
        'another administrator' => [fn () => User::factory()->withRole(RoleName::Admin)->create()],
        'a deactivated account' => [fn () => User::factory()->withRole(RoleName::Sales)->inactive()->create()],
    ]);

    test('refuses an archived account', function () {
        signInAs($this->admin, 'admin-password');
        $this->employee->delete();

        logInAs($this->employee)->assertNotFound();

        expect(signedInId())->toBe($this->admin->id);
    });

    test('is for administrators only, whatever the roles matrix says', function (RoleName $role) {
        grantSalesUserManagement();
        $actor = User::factory()->withRole($role)->create(['password' => 'actor-password']);
        signInAs($actor, 'actor-password');
        $target = User::factory()->withRole(RoleName::Factory)->create();

        logInAs($target, 'actor-password')->assertForbidden();

        expect(signedInId())->toBe($actor->id);
    })->with([RoleName::Sales, RoleName::Accounting, RoleName::Factory]);

    test('a guest cannot log in as anyone, or return anywhere', function () {
        $this->post(route('admin.users.impersonate', $this->employee), ['password' => 'x'])->assertRedirect(route('login'));
        $this->delete(route('impersonation.destroy'))->assertRedirect(route('login'));
    });

    test('returning without impersonating changes nothing', function () {
        signInAs($this->employee, 'employee-password');

        returnToAdmin()->assertRedirect(route('dashboard'));

        expect(signedInId())->toBe($this->employee->id)
            ->and(Activity::query()->where('event', 'impersonation_stopped')->exists())->toBeFalse();
    });

    test('leaves the employee\'s last login and remembered devices alone', function () {
        $this->employee->forceFill(['last_login_at' => '2026-11-01 09:00:00', 'remember_token' => 'employee-token'])->saveQuietly();

        startImpersonating($this->admin, $this->employee);
        returnToAdmin();

        expect($this->employee->fresh()->last_login_at->toDateTimeString())->toBe('2026-11-01 09:00:00')
            ->and($this->employee->fresh()->remember_token)->toBe('employee-token');
    });

    test('a password confirmed by one account does not carry over to the other', function () {
        signInAs($this->admin, 'admin-password');
        session()->put('auth.password_confirmed_at', time());

        logInAs($this->employee);
        expect(session()->has('auth.password_confirmed_at'))->toBeFalse();

        session()->put('auth.password_confirmed_at', time());
        returnToAdmin();
        expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
    });

    test('the users list offers "Log in as" only where it is allowed', function () {
        User::factory()->withRole(RoleName::Admin)->create(['name' => 'Bashir Boss']);
        User::factory()->withRole(RoleName::Factory)->inactive()->create(['name' => 'Ziad Zero']);
        signInAs($this->admin, 'admin-password');

        $this->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page
            ->where('users.data', fn ($users) => collect($users)->pluck('can_impersonate', 'name')->all() === [
                'Aya Admin' => false,
                'Bashir Boss' => false,
                'Sami Sales' => true,
                'Ziad Zero' => false,
            ]));
    });
});

describe('while logged in as the employee', function () {
    test('the session has exactly the employee\'s permissions', function () {
        $factory = User::factory()->withRole(RoleName::Factory)->create();
        startImpersonating($this->admin, $factory);

        $this->get(route('production-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.permissions', ['production_orders.view', 'warehouse.view', 'models.view']));
        $this->get(route('preforms.index'))->assertForbidden();
        $this->get(route('customer-accounts.index'))->assertForbidden();
        $this->get(route('admin.settings.index'))->assertForbidden();
    });

    test('user and role administration and the employee\'s sign-in settings are closed', function () {
        grantSalesUserManagement();
        startImpersonating($this->admin, $this->employee);

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => Str::is(
            ['admin/users', 'admin/users/*', 'admin/roles', 'admin/roles/*', 'user/*', 'settings/security', 'settings/password'],
            $route->uri(),
        ) || in_array($route->getName(), ['notification-settings.update', 'notification-settings.subscribe', 'notification-settings.test', 'notifications.read', 'notifications.read-all'], true));

        // Users & roles, Fortify's confirm and two-factor routes, and the settings.
        expect($routes->count())->toBeGreaterThan(20);

        foreach ($routes as $route) {
            // Notification routes only match UUIDs.
            $uri = str_replace('{notification}', (string) Str::uuid(), $route->uri());
            $uri = (string) preg_replace('/\{[^}]+\}/', (string) $this->employee->id, $uri);
            $method = $route->methods()[0];

            expect($this->call($method, '/'.$uri)->status())->toBe(403, "{$method} {$uri}");
        }

        expect(signedInId())->toBe($this->employee->id);
    });

    test('user administration is not offered either, whatever the employee\'s role', function () {
        grantSalesUserManagement();
        startImpersonating($this->admin, $this->employee);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('preforms.view')
                && collect($permissions)->filter(fn (string $name) => str_starts_with($name, 'users.'))->isEmpty()));
    });

    test('a refused page keeps the way back', function () {
        startImpersonating($this->admin, $this->employee);

        $this->get(route('admin.users.index'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('errors/error')
                ->where('impersonation.name', 'Sami Sales'));
    });

    test('the password and two-factor settings cannot be changed or read', function () {
        $this->employee->forceFill(['two_factor_secret' => encrypt('SECRET'), 'two_factor_recovery_codes' => encrypt('["code-1"]')])->saveQuietly();
        $before = $this->employee->fresh()->password;
        startImpersonating($this->admin, $this->employee);

        $this->put(route('user-password.update'), [
            'current_password' => 'employee-password',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ])->assertForbidden();
        // Even knowing the password, there is no way to confirm it and reach two-factor.
        $this->post(route('password.confirm.store'), ['password' => 'employee-password'])->assertForbidden();
        $this->getJson(route('two-factor.recovery-codes'))->assertForbidden();
        $this->delete(route('two-factor.disable'))->assertForbidden();

        expect($this->employee->fresh()->password)->toBe($before)
            ->and($this->employee->fresh()->two_factor_secret)->not->toBeNull();
    });

    test('the sign-in email cannot be changed, the name can', function () {
        $email = $this->employee->email;
        startImpersonating($this->admin, $this->employee);

        $this->patch(route('profile.update'), ['name' => 'Sami Sales', 'email' => 'taken-over@zawaya.test'])
            ->assertSessionHasErrors(['email' => __('impersonation.errors.email')]);
        expect($this->employee->fresh()->email)->toBe($email);

        $this->patch(route('profile.update'), ['name' => 'Sami S.', 'email' => $email])->assertSessionHasNoErrors();
        expect($this->employee->fresh()->name)->toBe('Sami S.');
    });

    test('a language chosen meanwhile is not saved on the employee', function () {
        $this->employee->forceFill(['locale' => Locale::Ar])->saveQuietly();
        startImpersonating($this->admin, $this->employee);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('locale', 'ar'));

        $this->put(route('locale.update'), ['locale' => 'en']);
        nextRequest();

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
        expect($this->employee->fresh()->locale)->toBe(Locale::Ar);

        returnToAdmin();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('locale', $this->admin->locale->value));
    });
});

describe('activity', function () {
    test('keeps the employee as causer and records the administrator', function () {
        $customer = Customer::factory()->create();
        $preform = Preform::factory()->create();
        startImpersonating($this->admin, $this->employee);

        // A model's own entry, an area added inline, and an entry logged by hand.
        $this->delete(route('customers.destroy', $customer));
        $this->put(route('preforms.restore', $preform));
        $this->postJson(route('areas.store'), ['name' => 'Mar Mikhael'])->assertCreated();
        $this->put(route('preforms.status', $preform), ['status' => 'pending', 'note' => 'Postponed'])->assertSessionHasNoErrors();
        $this->put(route('customers.restore', $customer));

        $entries = Activity::query()->where('causer_id', $this->employee->id)->get();

        expect($entries->pluck('log_name')->unique()->sort()->values()->all())->toContain('areas', 'preforms', 'customers')
            ->and($entries->every(fn (Activity $entry) => $entry->properties?->get('impersonated_by') === ['id' => $this->admin->id, 'name' => 'Aya Admin']))->toBeTrue()
            ->and($entries->firstWhere('event', 'status_changed')->properties->get('note'))->toBe('Postponed');
    });

    test('nothing is attributed to the administrator after returning', function () {
        startImpersonating($this->admin, $this->employee);
        returnToAdmin();
        $this->postJson(route('areas.store'), ['name' => 'Hamra'])->assertCreated();

        $entry = Activity::query()->where('log_name', 'areas')->sole();

        expect($entry->causer_id)->toBe($this->admin->id)
            ->and($entry->properties?->has('impersonated_by'))->toBeFalse();
    });

    test('the timeline names both people', function () {
        startImpersonating($this->admin, $this->employee);
        $this->postJson(route('areas.store'), ['name' => 'Hamra']);
        returnToAdmin();

        $this->get(route('admin.users.show', $this->employee))->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('activity', function ($activity) {
                $entry = collect($activity)->firstWhere('subject.type', 'area');
                $start = collect($activity)->firstWhere('event', 'impersonation_started');

                return $entry['causer']['name'] === 'Sami Sales'
                    && $entry['impersonated_by'] === ['id' => $this->admin->id, 'name' => 'Aya Admin']
                    && $start['causer']['name'] === 'Aya Admin'
                    && $start['impersonated_by'] === null;
            })));
    });
});

describe('signing out and forced endings', function () {
    test('signing out ends both sessions', function () {
        $this->employee->forceFill(['remember_token' => 'employee-token'])->saveQuietly();
        startImpersonating($this->admin, $this->employee);
        $adminToken = $this->admin->fresh()->remember_token;

        $this->post(route('logout'))->assertRedirect('/');

        expect(signedInId())->toBeNull()
            ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
            // The administrator signed out; the employee's own devices stay in.
            ->and($this->admin->fresh()->remember_token)->not->toBe($adminToken)
            ->and($this->employee->fresh()->remember_token)->toBe('employee-token')
            ->and(Activity::query()->where('event', 'impersonation_stopped')->sole()->causer_id)->toBe($this->admin->id);
    });

    test('an employee signing in on the same session inherits no way back', function () {
        startImpersonating($this->admin, $this->employee);
        // The session loses its sign-in but keeps the rest.
        session()->forget(Auth::guard('web')->getName());

        signInAs($this->employee, 'employee-password');
        returnToAdmin()->assertRedirect(route('dashboard'));

        expect(signedInId())->toBe($this->employee->id)
            ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse();
    });

    test('the session is signed out when the administrator may no longer go back', function (Closure $change) {
        $this->employee->forceFill(['remember_token' => 'employee-token'])->saveQuietly();
        User::factory()->withRole(RoleName::Admin)->create();
        startImpersonating($this->admin, $this->employee);

        $change($this->admin->fresh());
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        expect(signedInId())->toBeNull()
            ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
            ->and($this->employee->fresh()->remember_token)->toBe('employee-token')
            ->and(Activity::query()->where('event', 'impersonation_stopped')->exists())->toBeTrue();
    })->with([
        'deactivated' => [fn (User $admin) => $admin->forceFill(['is_active' => false])->saveQuietly()],
        'archived' => [fn (User $admin) => $admin->delete()],
        'no longer an administrator' => [fn (User $admin) => $admin->syncRoles([RoleName::Sales])],
        'password changed' => [fn (User $admin) => $admin->setPassword('a-new-password', null)->saveQuietly()],
    ]);

    test('the administrator is returned when the employee\'s account can no longer be used', function (Closure $change) {
        startImpersonating($this->admin, $this->employee);

        $change($this->employee->fresh());
        $this->get(route('dashboard'))->assertRedirect(route('admin.users.index'));

        expect(signedInId())->toBe($this->admin->id)
            ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse()
            ->and(Activity::query()->where('event', 'impersonation_stopped')->exists())->toBeTrue();
    })->with([
        'deactivated' => [fn (User $employee) => $employee->forceFill(['is_active' => false])->saveQuietly()],
        'archived' => [fn (User $employee) => $employee->delete()],
        'made an administrator' => [fn (User $employee) => $employee->syncRoles([RoleName::Admin])],
    ]);

    test('signing the employee out everywhere also ends the impersonating session', function () {
        config(['session.driver' => 'database']);
        startImpersonating($this->admin, $this->employee);

        expect(DB::table('sessions')->where('user_id', $this->employee->id)->count())->toBe(1);

        UserSessions::invalidate($this->employee);

        expect(DB::table('sessions')->where('user_id', $this->employee->id)->count())->toBe(0);
    });
});

describe('notifications', function () {
    test('reach the same people as when the employee acts alone', function () {
        $factory = User::factory()->withRole(RoleName::Factory)->create();
        $orders = ProductionOrder::factory()->count(2)->create();
        $recipients = fn (): array => Notification::sentNotifications()[User::class] ?? [];
        Notification::fake();

        signInAs($this->employee, 'employee-password');
        $this->post(route('production-orders.send', $orders[0]));
        $alone = array_keys($recipients());
        $this->post(route('logout'));
        nextRequest();

        Notification::fake();
        startImpersonating($this->admin, $this->employee);
        $this->post(route('production-orders.send', $orders[1]));

        expect($alone)->toBe([$factory->id])
            ->and(array_keys($recipients()))->toBe($alone);
        Notification::assertNotSentTo([$this->admin, $this->employee], AppNotification::class);
    });

    test('the bell shows the employee\'s notifications and leaves them unread', function () {
        $order = ProductionOrder::factory()->create();
        $this->employee->notify(new AppNotification(NotificationType::PreformCancelled, ['number' => 7, 'customer' => 'Rami'], '/preforms/7'));
        $id = $this->employee->notifications()->sole()->id;
        startImpersonating($this->admin, $this->employee);

        $this->getJson(route('notifications.latest'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.id', $id);
        $this->postJson(route('notifications.read', $id))->assertForbidden();
        $this->postJson(route('notifications.read-all'))->assertForbidden();
        $this->get(route('notifications.index'))->assertOk();

        expect($this->employee->unreadNotifications()->count())->toBe(1)
            ->and($this->admin->notifications()->count())->toBe(0);
    });

    test('the administrator\'s device is never bound to the employee', function () {
        $this->admin->updatePushSubscription('https://fcm.googleapis.com/fcm/send/admin-laptop', 'key', 'token');
        $this->employee->updatePushSubscription('https://fcm.googleapis.com/fcm/send/employee-phone', 'key', 'token');
        startImpersonating($this->admin, $this->employee);

        $this->postJson(route('notification-settings.subscribe'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/admin-laptop',
            'keys' => ['p256dh' => 'key', 'auth' => 'token'],
        ])->assertForbidden();
        $this->post(route('notification-settings.test'))->assertForbidden();
        $this->put(route('notification-settings.update'), ['push' => ['preform_cancelled' => false]])->assertForbidden();

        expect($this->admin->pushSubscriptions()->pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/admin-laptop'])
            ->and($this->employee->pushSubscriptions()->pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/employee-phone'])
            ->and($this->employee->fresh()->notification_preferences)->toBeNull();
    });

    test('signing out drops the administrator\'s device, not the employee\'s', function () {
        $this->admin->updatePushSubscription('https://fcm.googleapis.com/fcm/send/admin-laptop', 'key', 'token');
        $this->employee->updatePushSubscription('https://fcm.googleapis.com/fcm/send/employee-phone', 'key', 'token');
        startImpersonating($this->admin, $this->employee);

        // What the browser does before it signs out.
        $this->deleteJson(route('notification-settings.unsubscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/admin-laptop'])->assertNoContent();

        expect($this->admin->pushSubscriptions()->count())->toBe(0)
            ->and($this->employee->pushSubscriptions()->count())->toBe(1);
    });
});

describe('printing', function () {
    test('printed pages and PDFs show what the employee sees, never the banner', function () {
        $factory = User::factory()->withRole(RoleName::Factory)->arabic()->create();
        $order = ProductionOrder::factory()->sent()->create();
        $asked = fakePdfRenderer();
        startImpersonating($this->admin, $factory);

        $this->get(route('print.production-order', [$order, 'lang' => 'en']))
            ->assertOk()
            ->assertDontSee('Return to my account')
            ->assertDontSee("You're signed in as", false);
        $this->get(route('print.preform', $order->preform))->assertForbidden();

        $this->get(route('print.production-order', [$order, 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        expect($asked->url)->toContain('/print/production-orders/'.$order->id);
    });
});
