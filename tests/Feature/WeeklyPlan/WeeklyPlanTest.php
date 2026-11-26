<?php

use App\Enums\NotificationType;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\SupplierOrder;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Notifications\AppNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // Sunday night: the scheduler plans the week of Monday 30/11/2026.
    $this->travelTo('2026-11-29 22:00:00');
});

function planUser(RoleName $role): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * A week with something in every section (and things that must stay out).
 *
 * @return array<string, mixed>
 */
function busyWeek(): array
{
    $due = Preform::factory()->create(['delivery_date' => '2026-12-02', 'total' => '1500.00']);
    Payment::factory()->create(['preform_id' => $due->id, 'amount' => '500.00', 'paid_on' => '2026-11-25']);
    $sent = ProductionOrder::factory()->sent()->create(['preform_id' => $due->id, 'model_name' => 'Milano', 'color' => 'Beige']);
    $sent->items()->create(['name' => 'Sofa', 'quantity' => 2, 'position' => 0]);
    $draft = ProductionOrder::factory()->create(['preform_id' => $due->id, 'model_name' => 'Draft chair', 'review_flagged_at' => now()]);
    ProductionOrder::factory()->cancelled()->create(['preform_id' => $due->id, 'model_name' => 'Cancelled table']);

    $received = Preform::factory()->create(['delivery_date' => '2026-12-03', 'warehouse_received_on' => '2026-11-27']);
    ProductionOrder::factory()->sent()->create(['preform_id' => $received->id, 'model_name' => 'Already finished']);

    $late = Preform::factory()->create(['delivery_date' => '2026-11-20']);
    ProductionOrder::factory()->sent()->create(['preform_id' => $late->id, 'model_name' => 'Late bed']);

    Preform::factory()->create(['delivery_date' => '2026-12-12']);

    $expected = SupplierOrder::factory()->create(['expected_on' => '2026-12-01']);
    $lateSupply = SupplierOrder::factory()->create(['expected_on' => '2026-11-15']);
    SupplierOrder::factory()->received()->create(['expected_on' => '2026-12-01']);

    $visit = MaintenanceRequest::factory()->scheduled('2026-12-04')->create();
    $open = MaintenanceRequest::factory()->create(['visit_on' => null]);
    MaintenanceRequest::factory()->scheduled('2026-12-20')->create();

    // Owes and last paid in October: late to pay. Owes but paid last week: not.
    $stale = Customer::factory()->create(['name' => 'Late Payer']);
    $stalePreform = Preform::factory()->create(['customer_id' => $stale->id, 'delivery_date' => '2027-01-15', 'order_date' => '2026-10-01']);
    Payment::factory()->create(['preform_id' => $stalePreform->id, 'paid_on' => '2026-10-05']);

    return compact('due', 'sent', 'draft', 'received', 'late', 'expected', 'lateSupply', 'visit', 'open', 'stale');
}

describe('the snapshot', function () {
    test('every section holds the week, its overdue items and nothing else', function () {
        $week = busyWeek();

        $this->artisan('weekly-plan:generate')->assertSuccessful();

        $plan = WeeklyPlan::query()->sole();
        $data = $plan->data;
        $wednesday = collect($data['factory']['days'])->firstWhere('date', '2026-12-02');

        expect($plan->week_start->toDateString())->toBe('2026-11-30')
            ->and(collect($wednesday['orders'])->pluck('model_name')->all())->toBe(['Milano', 'Draft chair'])
            ->and(collect($data['factory']['overdue'])->pluck('model_name')->all())->toBe(['Late bed'])
            ->and($wednesday['orders'][0])->toMatchArray(['color' => 'Beige', 'sent' => true, 'needs_review' => false])
            ->and($wednesday['orders'][0]['items'])->toEqual([['name' => 'Sofa', 'size' => null, 'quantity' => 2, 'notes' => null]])
            ->and($wednesday['orders'][1]['needs_review'])->toBeTrue()
            ->and(collect($data['deliveries']['days'])->flatMap(fn ($day) => collect($day['deliveries'])->pluck('number'))->all())
            ->toBe([$week['due']->number, $week['received']->number])
            ->and($data['deliveries']['overdue_count'])->toBe(1)
            ->and(collect($data['suppliers']['expected'])->pluck('id')->all())->toBe([$week['expected']->id])
            ->and(collect($data['suppliers']['overdue'])->pluck('id')->all())->toBe([$week['lateSupply']->id])
            ->and(collect($data['maintenance']['scheduled'])->pluck('id')->all())->toBe([$week['visit']->id])
            ->and(collect($data['maintenance']['unscheduled'])->pluck('id')->all())->toBe([$week['open']->id])
            ->and(collect($data['warehouse']['orders'])->pluck('number')->all())->toBe([$week['received']->number])
            ->and($data['money']['to_collect'])->toBe('2000.00')
            ->and(collect($data['money']['stale_customers'])->pluck('name')->all())->toBe(['Late Payer']);
    });

    test('it does not change when the data changes during the week', function () {
        busyWeek();
        $this->artisan('weekly-plan:generate');
        $before = WeeklyPlan::query()->sole()->data;

        $this->travelTo('2026-12-01 10:00:00');
        Preform::factory()->create(['delivery_date' => '2026-12-03']);
        ProductionOrder::query()->update(['cancelled_at' => now()]);

        expect(WeeklyPlan::query()->sole()->data)->toBe($before);
    });

    test('the command plans the week of any date given, or the coming one', function () {
        $this->artisan('weekly-plan:generate', ['--week' => '2026-12-09'])->assertSuccessful();
        $this->artisan('weekly-plan:generate', ['--week' => '16/12/2026'])->assertSuccessful();
        $this->artisan('weekly-plan:generate', ['--week' => 'soon'])->assertFailed();

        expect(WeeklyPlan::query()->orderBy('week_start')->pluck('week_start')->map->toDateString()->all())
            ->toBe(['2026-12-07', '2026-12-14']);
    });

    test('the first snapshot of a week notifies everyone with a section, a regeneration does not', function () {
        Notification::fake();
        $factory = planUser(RoleName::Factory);
        $sales = planUser(RoleName::Sales);
        $nobody = User::factory()->create();

        $this->artisan('weekly-plan:generate');
        $this->artisan('weekly-plan:generate');

        Notification::assertSentToTimes($factory, AppNotification::class, 1);
        Notification::assertSentTo($sales, fn (AppNotification $n): bool => $n->type === NotificationType::WeeklyPlanReady
            && $n->params === ['from' => '30/11/2026', 'to' => '06/12/2026']);
        Notification::assertNotSentTo($nobody, AppNotification::class);
    });
});

describe('what each role sees', function () {
    beforeEach(function () {
        busyWeek();
        $this->artisan('weekly-plan:generate');
    });

    test('each role sees only its sections', function (RoleName $role, array $sections) {
        $this->actingAs(planUser($role))
            ->get(route('weekly-plan.index', ['week' => '2026-11-30']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('weekly-plan/index')
                ->where('plan.sections', fn ($shown) => array_keys(collect($shown)->all()) === $sections));
    })->with([
        'admin' => [RoleName::Admin, ['factory', 'deliveries', 'suppliers', 'maintenance', 'warehouse', 'money']],
        'sales' => [RoleName::Sales, ['factory', 'deliveries', 'maintenance', 'warehouse']],
        'accounting' => [RoleName::Accounting, ['deliveries', 'suppliers', 'warehouse', 'money']],
        'factory' => [RoleName::Factory, ['factory', 'warehouse']],
    ]);

    test('the factory gets sent orders only, with no review flag and no money', function () {
        $response = $this->actingAs(planUser(RoleName::Factory))->get(route('weekly-plan.index', ['week' => '2026-11-30']));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('plan.sections.factory.days.2.orders', fn ($orders) => collect($orders)->pluck('model_name')->all() === ['Milano']
                && ! array_key_exists('needs_review', collect($orders)->first())
                && ! array_key_exists('preform_id', collect($orders)->first()))
            ->where('sees_amounts', false)
            ->where('plan.sections', fn ($shown) => ! str_contains((string) json_encode($shown), 'remaining')
                && ! str_contains((string) json_encode($shown), 'total')
                && ! str_contains((string) json_encode($shown), '1500')));
    });

    test('the factory gets no preform ids anywhere in the plan, warehouse included', function () {
        $this->actingAs(planUser(RoleName::Factory))
            ->get(route('weekly-plan.index', ['week' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('plan.sections.warehouse.orders.0.number')
                ->where('plan.sections', fn ($shown) => ! str_contains((string) json_encode($shown), 'preform_id')));

        $this->actingAs(planUser(RoleName::Sales))
            ->get(route('weekly-plan.index', ['week' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page->has('plan.sections.warehouse.orders.0.preform_id'));
    });

    test('the showroom sees drafts and the amount to collect', function () {
        $this->actingAs(planUser(RoleName::Sales))
            ->get(route('weekly-plan.index', ['week' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('plan.sections.factory.days.2.orders.1.needs_review', true)
                ->where('plan.sections.deliveries.days.2.deliveries.0.remaining', '1000.00'));
    });

    test('money without supplier permission leaves out what we owe suppliers', function () {
        $user = User::factory()->create();
        $user->givePermissionTo('customer_accounts.view');

        $this->actingAs($user)
            ->get(route('weekly-plan.index', ['week' => '2026-11-30']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('plan.sections.money.to_collect')
                ->missing('plan.sections.money.owed_to_suppliers'));
    });
});

describe('the page', function () {
    test('it opens on the current week, and past weeks stay available', function () {
        $this->artisan('weekly-plan:generate');
        $this->travelTo('2026-12-09 09:00:00');

        $user = planUser(RoleName::Sales);

        $this->actingAs($user)->get(route('weekly-plan.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('week_start', '2026-12-07')
                ->where('plan', null)
                ->where('weeks', ['2026-11-30']));

        $this->actingAs($user)->get(route('weekly-plan.index', ['week' => '2026-12-02']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('week_start', '2026-11-30')
                ->where('plan.week_start', '2026-11-30'));
    });

    test('someone with no section cannot open it', function () {
        $this->actingAs(User::factory()->create())->get(route('weekly-plan.index'))->assertForbidden();
    });

    test('an admin regenerates the plan with today\'s data, and it is logged', function () {
        $this->artisan('weekly-plan:generate');
        Preform::factory()->create(['delivery_date' => '2026-12-03']);
        $admin = planUser(RoleName::Admin);

        $this->actingAs($admin)->post(route('weekly-plan.regenerate', '2026-11-30'))
            ->assertRedirect(route('weekly-plan.index', ['week' => '2026-11-30']));

        $plan = WeeklyPlan::query()->sole();

        expect(collect($plan->data['deliveries']['days'])->sum(fn ($day) => count($day['deliveries'])))->toBe(1)
            ->and($plan->generated_by)->toBe($admin->id)
            ->and(Activity::query()->where('log_name', 'weekly_plans')->where('event', 'regenerated')->where('causer_id', $admin->id)->exists())->toBeTrue();
    });

    test('only admins regenerate', function () {
        $this->artisan('weekly-plan:generate');

        $this->actingAs(planUser(RoleName::Sales))->post(route('weekly-plan.regenerate', '2026-11-30'))->assertForbidden();
    });
});

test('the scheduler runs each job at its Beirut time', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event): array => [trim(str($event->command)->after('artisan')->replace(["'", '"'], '')) => [$event->expression, $event->timezone]]);

    expect(config('app.timezone'))->toBe('Asia/Beirut')
        ->and($events['notifications:deliveries-tomorrow'])->toBe(['0 18 * * *', 'Asia/Beirut'])
        ->and($events['notifications:deliveries-overdue'])->toBe(['0 8 * * *', 'Asia/Beirut'])
        ->and($events['weekly-plan:generate'])->toBe(['0 22 * * 0', 'Asia/Beirut']);
});
