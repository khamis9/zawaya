<?php

use App\Enums\RoleName;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-29 22:00:00');

    $due = Preform::factory()->create(['delivery_date' => '2026-12-02', 'total' => '1750.00']);
    $order = ProductionOrder::factory()->sent()->create(['preform_id' => $due->id, 'model_name' => 'Milano']);
    $order->items()->create(['name' => 'Sofa', 'quantity' => 2, 'position' => 0]);
    ProductionOrder::factory()->create(['preform_id' => $due->id, 'model_name' => 'Unsent draft']);
    SupplierOrder::factory()->create(['expected_on' => '2026-12-01', 'total' => '640.00']);

    $this->artisan('weekly-plan:generate');
});

function sheetsIn(string $html): int
{
    return substr_count($html, 'data-sheet');
}

test('the whole plan prints one sheet per section the viewer may see, in Arabic by default', function () {
    $response = $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->get(route('print.weekly-plan', '2026-11-30'))
        ->assertOk()
        ->assertSee('خطة الأسبوع')
        ->assertSee('30/11/2026')
        ->assertSee('Milano')
        ->assertSee('$1,750.00')
        ->assertSee('$640.00');

    expect(sheetsIn($response->content()))->toBe(6);
});

test('the factory prints only its sections, with no prices and no drafts', function () {
    $response = $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
        ->get(route('print.weekly-plan', ['week' => '2026-11-30', 'lang' => 'en']))
        ->assertOk()
        ->assertSee('Milano')
        ->assertDontSee('Unsent draft')
        ->assertDontSee('$');

    expect(sheetsIn($response->content()))->toBe(2);
});

test('a living room lists its pieces without a size beside the sizes', function () {
    $due = Preform::factory()->create(['delivery_date' => '2026-12-03']);
    $order = ProductionOrder::factory()->sent()->create(['preform_id' => $due->id, 'type' => 'living_room', 'model_name' => 'Cedar']);
    $order->items()->create(['size_type' => 'large', 'quantity' => 1, 'position' => 0]);
    $order->items()->create(['name' => 'Dining chairs', 'quantity' => 6, 'position' => 1]);
    $this->artisan('weekly-plan:generate');

    $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())
        ->get(route('print.weekly-plan', ['week' => '2026-11-30', 'lang' => 'en']))
        ->assertSeeInOrder(['Cedar', '6 ×', 'Dining chairs']);
});

test('one section prints alone, and only if the viewer may see it', function () {
    $factory = User::factory()->withRole(RoleName::Factory)->create();

    $response = $this->actingAs($factory)
        ->get(route('print.weekly-plan', ['week' => '2026-11-30', 'section' => 'factory']))
        ->assertOk();

    expect(sheetsIn($response->content()))->toBe(1);

    $this->actingAs($factory)->get(route('print.weekly-plan', ['week' => '2026-11-30', 'section' => 'money']))->assertForbidden();
    $this->actingAs($factory)->get(route('print.weekly-plan', ['week' => '2026-11-30', 'section' => 'nonsense']))->assertForbidden();
});

test('a week without a plan, or a user without any section, gets nothing', function () {
    $admin = User::factory()->withRole(RoleName::Admin)->create();

    $this->actingAs($admin)->get(route('print.weekly-plan', '2026-12-07'))->assertNotFound();
    $this->actingAs($admin)->get(route('print.weekly-plan', 'not-a-date'))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('print.weekly-plan', '2026-11-30'))->assertForbidden();
});

test('the plan comes back as a PDF of the same page, named by week and section', function () {
    $asked = fakePdfRenderer();
    $sales = User::factory()->withRole(RoleName::Sales)->create();

    $whole = $this->actingAs($sales)->get(route('print.weekly-plan', ['week' => '2026-11-30', 'format' => 'pdf']));
    $whole->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($whole->headers->get('Content-Disposition'))->toBe('inline; filename=weekly-plan-2026-11-30.pdf')
        ->and($asked->url)->toBe(url('/print/weekly-plan/2026-11-30'));

    $one = $this->actingAs($sales)->get(route('print.weekly-plan', ['week' => '2026-11-30', 'section' => 'deliveries', 'format' => 'pdf', 'download' => 1]));
    expect($one->headers->get('Content-Disposition'))->toBe('attachment; filename=weekly-plan-2026-11-30-deliveries.pdf')
        ->and($asked->url)->toBe(url('/print/weekly-plan/2026-11-30?section=deliveries'));
});
