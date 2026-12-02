<?php

use App\Enums\PaymentKind;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function nextPaymentUser(): User
{
    return User::factory()->withRole(RoleName::Accounting)->create();
}

describe('payment receipt', function () {
    test('shows what remained right after this payment, and keeps it when printed again later', function () {
        $preform = Preform::factory()->create(['total' => '1000.00', 'order_date' => '2026-11-01']);
        $first = Payment::factory()->create(['preform_id' => $preform->id, 'kind' => PaymentKind::FirstPayment, 'amount' => '300.00', 'paid_on' => '2026-11-01']);
        $this->travel(1)->day();
        $second = Payment::factory()->create(['preform_id' => $preform->id, 'amount' => '200.00', 'paid_on' => '2026-11-02']);

        $user = nextPaymentUser();
        $this->actingAs($user)->get(route('print.payment-receipt', $first))
            ->assertOk()
            ->assertSee(__('print.remaining_on_preform'))
            ->assertSee('$700.00');

        $this->actingAs($user)->get(route('print.payment-receipt', $second))->assertSee('$500.00');

        // A later payment doesn't change the older receipt.
        $this->travel(1)->day();
        Payment::factory()->create(['preform_id' => $preform->id, 'amount' => '100.00', 'paid_on' => '2026-11-03']);

        $this->actingAs($user)->get(route('print.payment-receipt', $first))->assertSee('$700.00');
        $this->actingAs($user)->get(route('print.payment-receipt', $second))->assertSee('$500.00');
    });

    test('shows the next payment date only when one is set', function () {
        $preform = Preform::factory()->create(['total' => '1000.00']);
        $payment = Payment::factory()->create(['preform_id' => $preform->id, 'amount' => '100.00']);

        $this->actingAs(nextPaymentUser())->get(route('print.payment-receipt', $payment))
            ->assertDontSee(__('print.next_payment_date'));

        $preform->update(['next_payment_on' => '2026-12-15']);

        $this->actingAs(nextPaymentUser())->get(route('print.payment-receipt', $payment))
            ->assertSee(__('print.next_payment_date'))
            ->assertSee('15/12/2026');
    });
});

describe('next payment date', function () {
    test('is set while recording a payment, and must be today or later', function () {
        $preform = Preform::factory()->create(['total' => '1000.00', 'order_date' => '2026-11-01']);
        $user = nextPaymentUser();
        $payload = ['preform_id' => $preform->id, 'amount' => '100', 'method' => 'cash', 'paid_on' => '2026-11-10'];

        $this->actingAs($user)->post(route('payments.store'), [...$payload, 'next_payment_on' => '2026-11-09'])
            ->assertSessionHasErrors('next_payment_on');

        $this->actingAs($user)->post(route('payments.store'), [...$payload, 'next_payment_on' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        expect($preform->fresh()->next_payment_on->toDateString())->toBe('2026-11-10');

        // Left empty, an existing date is kept.
        $this->actingAs($user)->post(route('payments.store'), $payload)->assertSessionHasNoErrors();

        expect($preform->fresh()->next_payment_on->toDateString())->toBe('2026-11-10');
    });

    test('is edited and cleared per preform, and logged', function () {
        $preform = Preform::factory()->create();
        $user = nextPaymentUser();

        $this->actingAs($user)->put(route('payments.next-payment', $preform), ['next_payment_on' => '2026-12-01'])
            ->assertSessionHasNoErrors();
        expect($preform->fresh()->next_payment_on->toDateString())->toBe('2026-12-01');

        $this->actingAs($user)->put(route('payments.next-payment', $preform), ['next_payment_on' => null])
            ->assertSessionHasNoErrors();
        expect($preform->fresh()->next_payment_on)->toBeNull();

        $this->actingAs($user)->put(route('payments.next-payment', $preform), ['next_payment_on' => '2026-11-09'])
            ->assertSessionHasErrors('next_payment_on');

        $logged = Activity::query()->where('subject_type', $preform->getMorphClass())->where('subject_id', $preform->id)->where('event', 'updated')->get()
            ->filter(fn ($activity) => array_key_exists('next_payment_on', $activity->attribute_changes['attributes'] ?? []));

        expect($logged)->toHaveCount(2);
    });

    test('needs permission to update accounts', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('payments.next-payment', $preform), ['next_payment_on' => '2026-12-01'])
            ->assertForbidden();
    });
});

describe('customer accounts list', function () {
    test('shows the earliest next payment among the preforms that still owe', function () {
        $customer = Customer::factory()->create();
        Preform::factory()->for($customer)->create(['total' => '500.00', 'next_payment_on' => '2026-12-20']);
        Preform::factory()->for($customer)->create(['total' => '500.00', 'next_payment_on' => '2026-11-20']);
        // Settled: its date no longer counts.
        $settled = Preform::factory()->for($customer)->create(['total' => '100.00', 'next_payment_on' => '2026-11-05']);
        Payment::factory()->create(['preform_id' => $settled->id, 'amount' => '100.00']);

        $this->actingAs(nextPaymentUser())->get(route('customer-accounts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('accounts.data.0.next_payment_on', '2026-11-20'));
    });

    test('filters customers whose next payment is overdue, and sorts by it', function () {
        $late = Customer::factory()->create();
        $soon = Customer::factory()->create();
        $none = Customer::factory()->create();
        Preform::factory()->for($late)->create(['total' => '500.00', 'next_payment_on' => '2026-11-01']);
        Preform::factory()->for($soon)->create(['total' => '500.00', 'next_payment_on' => '2026-11-10']);
        Preform::factory()->for($none)->create(['total' => '500.00']);
        $user = nextPaymentUser();

        $this->actingAs($user)->get(route('customer-accounts.index', ['filter' => ['next_payment' => 'overdue']]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('accounts.data', 1)
                ->where('accounts.data.0.id', $late->id));

        $this->actingAs($user)->get(route('customer-accounts.index', ['sort' => 'next_payment', 'direction' => 'asc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('accounts.data.0.id', $late->id)
                ->where('accounts.data.1.id', $soon->id)
                ->where('accounts.data.2.id', $none->id));
    });
});

describe('customer accounts print', function () {
    test('lists every filtered row, not just one page, with the summary on top', function () {
        $area = Area::factory()->create();
        $inArea = Customer::factory()->count(30)->create(['area_id' => $area->id]);
        $inArea->each(fn (Customer $customer) => Preform::factory()->for($customer)->create(['total' => '100.00']));
        $outside = Customer::factory()->create(['name' => 'Outside The Filter']);
        Preform::factory()->for($outside)->create(['total' => '100.00']);
        Preform::query()->where('customer_id', $inArea->first()->id)->update(['next_payment_on' => '2026-11-01']);

        $response = $this->actingAs(nextPaymentUser())
            ->get(route('print.customer-accounts', ['filter' => ['area' => (string) $area->id]]))
            ->assertOk()
            ->assertSee(__('print.customer_accounts_title'))
            ->assertSee(__('print.accounts_outstanding'))
            ->assertSee('01/11/2026')
            ->assertSee(__('print.overdue'))
            ->assertSee(__('print.accounts_count', ['count' => 30]))
            ->assertDontSee('Outside The Filter');

        foreach ($inArea as $customer) {
            $response->assertSee(e($customer->name), false);
        }
    });

    test('is limited to people who view customer accounts', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('print.customer-accounts'))
            ->assertForbidden();
    });
});
