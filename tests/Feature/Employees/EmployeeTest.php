<?php

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function employeePayload(array $overrides = []): array
{
    return [
        'full_name' => 'Rami Haddad',
        'father_name' => 'Elias',
        'mother_name' => 'Nada',
        'phone' => '03 123 456',
        'phone_secondary' => null,
        'address' => 'Hamra, Beirut',
        'marital_status' => 'married',
        'salary' => '650',
        'previous_workplace' => 'Mobilia',
        'notes' => null,
        'is_active' => true,
        ...$overrides,
    ];
}

test('an employee is created with normalized phone and two ID photos', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
        ->post(route('employees.store'), employeePayload([
            'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
        ]))
        ->assertSessionHasNoErrors();

    $employee = Employee::query()->sole();

    expect($employee->phone)->toBe('03123456')
        ->and($employee->salary)->toBe('650.00')
        ->and($employee->marital_status->value)->toBe('married')
        ->and($employee->getMedia('images'))->toHaveCount(2);
});

test('validation: name and phone are required, a third photo and a wrong status are refused', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();

    $this->actingAs($admin)
        ->post(route('employees.store'), ['is_active' => true])
        ->assertSessionHasErrors(['full_name', 'phone']);

    $this->actingAs($admin)
        ->post(route('employees.store'), employeePayload([
            'marital_status' => 'engaged',
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg')],
        ]))
        ->assertSessionHasErrors(['marital_status', 'images']);

    expect(Employee::query()->count())->toBe(0);
});

test('an employee is edited, archived and restored', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    $employee = Employee::factory()->create();

    $this->actingAs($admin)
        ->put(route('employees.update', $employee), employeePayload(['full_name' => 'Rami H.']))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->delete(route('employees.destroy', $employee));
    expect($employee->fresh()->trashed())->toBeTrue();

    $this->actingAs($admin)->put(route('employees.restore', $employee));
    expect($employee->fresh())->full_name->toBe('Rami H.')->trashed()->toBeFalse();
});

test('the list searches by name and phone', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();
    Employee::factory()->create(['full_name' => 'Rami Haddad', 'phone' => '03123456']);
    Employee::factory()->create(['full_name' => 'Nadine Saab', 'phone' => '70999888']);

    $this->actingAs($admin)->get(route('employees.index', ['search' => 'haddad rami']))
        ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.full_name', 'Rami Haddad'));

    $this->actingAs($admin)->get(route('employees.index', ['search' => '70999']))
        ->assertInertia(fn (Assert $page) => $page->has('employees.data', 1)->where('employees.data.0.full_name', 'Nadine Saab'));
});

test('sales and factory cannot open employees, accounting can', function (RoleName $role, int $status) {
    $employee = Employee::factory()->create();
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('employees.index'))->assertStatus($status);
    $this->actingAs($user)->get(route('employees.show', $employee))->assertStatus($status);
    $this->actingAs($user)->post(route('employees.store'), employeePayload())->assertStatus($status === 200 ? 302 : 403);
})->with([
    'sales' => [RoleName::Sales, 403],
    'factory' => [RoleName::Factory, 403],
    'accounting' => [RoleName::Accounting, 200],
]);

test('a viewer without manage cannot write and never gets the salary', function () {
    $employee = Employee::factory()->create(['salary' => '900.00']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('employees.view');

    $this->actingAs($viewer)->get(route('employees.show', $employee))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('employee')->missing('employee.salary'));

    $this->actingAs($viewer)->put(route('employees.update', $employee), employeePayload())->assertForbidden();
    $this->actingAs($viewer)->delete(route('employees.destroy', $employee))->assertForbidden();
});

test('the salary is shown to managers and kept out of the activity of viewers', function () {
    $employee = Employee::factory()->create(['salary' => '900.00']);
    $manager = User::factory()->withRole(RoleName::Accounting)->create();

    $this->actingAs($manager)->get(route('employees.show', $employee))
        ->assertInertia(fn (Assert $page) => $page->where('employee.salary', '900.00'));

    $this->actingAs($manager)->put(route('employees.update', $employee), employeePayload(['salary' => '950']))->assertSessionHasNoErrors();

    expect(Activity::query()->where('log_name', 'employees')->where('event', 'updated')->count())->toBe(1);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo('employees.view');

    $this->actingAs($viewer)->get(route('employees.show', $employee))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(
            fn (Assert $reload) => $reload->where('activity', fn ($entries) => ! str_contains(json_encode($entries), 'salary')),
        ));
});
