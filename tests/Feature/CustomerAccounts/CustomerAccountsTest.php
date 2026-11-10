<?php

use App\Actions\Payments\TransferPayment;
use App\Enums\CustomerType;
use App\Enums\PaymentKind;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\CustomerBalances;
use App\Support\CustomerLedger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function accountsUser(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function accountPayment(Preform $preform, string $amount, PaymentKind $kind = PaymentKind::Installment, array $attributes = []): Payment
{
    return Payment::factory()->create(['preform_id' => $preform->id, 'amount' => $amount, 'kind' => $kind, ...$attributes]);
}

/**
 * One customer with every kind of entry:
 * - #A $1,000 (after a discount), first payment $300, instalment $200, a voided $100 → remaining $500;
 * - #B cancelled $500, paid $250, refunded $50, $100 moved to #C → $100 held;
 * - #C $800 delivered on the 12th, $100 moved in → remaining $700.
 * Ordered $1,800 − paid $700 = $1,100.
 *
 * @return array{customer: Customer, a: Preform, b: Preform, c: Preform}
 */
function accountScenario(): array
{
    $customer = Customer::factory()->create();
    $a = Preform::factory()->for($customer)->create(['order_date' => '2026-11-01', 'subtotal' => '1100.00', 'discount_type' => 'amount', 'discount_value' => '100.00', 'discount_amount' => '100.00', 'total' => '1000.00']);
    $b = Preform::factory()->for($customer)->cancelled()->create(['order_date' => '2026-11-02', 'total' => '500.00', 'subtotal' => '500.00', 'cancelled_at' => '2026-11-05 10:00:00']);
    $c = Preform::factory()->for($customer)->create(['order_date' => '2026-11-03', 'total' => '800.00', 'subtotal' => '800.00', 'delivery_date' => '2026-11-12']);

    accountPayment($a, '300.00', PaymentKind::FirstPayment, ['paid_on' => '2026-11-01']);
    accountPayment($a, '200.00', attributes: ['paid_on' => '2026-11-04']);
    accountPayment($a, '100.00', attributes: ['paid_on' => '2026-11-04', 'voided_at' => now(), 'void_reason' => 'Twice']);
    accountPayment($b, '250.00', PaymentKind::FirstPayment, ['paid_on' => '2026-11-02']);
    accountPayment($b, '50.00', PaymentKind::Refund, ['paid_on' => '2026-11-06']);
    TransferPayment::handle($b, $c, '100.00', '2026-11-07', null, accountsUser());

    return ['customer' => $customer, 'a' => $a, 'b' => $b, 'c' => $c];
}

describe('one calculation everywhere', function () {
    test('preforms, the schedule, prints, the account list, the ledger and the dashboard agree', function () {
        ['customer' => $customer, 'a' => $a, 'b' => $b, 'c' => $c] = accountScenario();
        $admin = accountsUser(RoleName::Admin);

        expect($a->fresh()->remainingAmount())->toBe('500.00')
            ->and($b->fresh()->remainingAmount())->toBe('0.00')
            ->and($b->fresh()->heldAmount())->toBe('100.00')
            ->and($c->fresh()->remainingAmount())->toBe('700.00')
            // The SQL total (withPaid) and the PHP sum agree.
            ->and(Preform::query()->withPaid()->findOrFail($a->id)->paidAmount())->toBe($a->fresh()->paidAmount())
            ->and(Preform::query()->withPaid()->findOrFail($b->id)->paidAmount())->toBe('100.00');

        $this->actingAs($admin)->get(route('preforms.show', $a))
            ->assertInertia(fn (Assert $page) => $page->where('preform.remaining', '500.00')->where('preform.paid', '500.00'));

        // The preforms list sorts by the same remaining (in SQL).
        $this->actingAs($admin)->get(route('preforms.index', ['sort' => 'remaining', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preforms.data.0.id', $c->id)
                ->where('preforms.data.1.id', $a->id));

        $this->actingAs($admin)->get(route('deliveries.index', ['date' => '2026-11-12']))
            ->assertInertia(fn (Assert $page) => $page->where('days.0.deliveries.0.remaining', '700.00'));

        $this->actingAs($admin)->get(route('print.preform', $a))->assertSee('$500.00');
        $this->actingAs($admin)->get(route('print.delivery-sheet', ['date' => '2026-11-12']))->assertSee('$700.00');

        $this->actingAs($admin)->get(route('customer-accounts.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('accounts.data.0.id', $customer->id)
                ->where('accounts.data.0.ordered', '1800.00')
                ->where('accounts.data.0.paid', '700.00')
                ->where('accounts.data.0.remaining', '1100.00')
                ->where('accounts.data.0.held', '100.00')
                ->where('summary.outstanding', '1100.00'));

        $ledger = CustomerLedger::for($customer);

        expect($ledger['summary']['remaining'])->toBe('1100.00')
            ->and(end($ledger['entries'])['balance'])->toBe('1100.00');

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.outstanding_balance', '1100.00'));
    });

    test('moving money changes nothing on the account; a refund raises what is owed', function () {
        ['customer' => $customer, 'b' => $b] = accountScenario();
        $remaining = fn (): string => CustomerLedger::for($customer)['summary']['remaining'];

        expect($remaining())->toBe('1100.00');

        accountPayment($b, '100.00', PaymentKind::Refund);

        expect($remaining())->toBe('1200.00')
            ->and($b->fresh()->heldAmount())->toBe('0.00');
    });
});

describe('the ledger', function () {
    test('lists charges and payments in date order with a running balance, voided ones struck', function () {
        ['customer' => $customer, 'a' => $a, 'b' => $b, 'c' => $c] = accountScenario();

        $rows = collect(CustomerLedger::for($customer)['entries'])
            ->map(fn (array $entry): array => [$entry['date'], $entry['type'], $entry['preform_number'], $entry['charge'], $entry['payment'], $entry['balance'], $entry['voided']])
            ->all();

        expect($rows)->toBe([
            ['2026-11-01', 'preform_created', $a->number, '1000.00', null, '1000.00', false],
            ['2026-11-01', 'payment', $a->number, null, '300.00', '700.00', false],
            ['2026-11-02', 'preform_created', $b->number, '500.00', null, '1200.00', false],
            ['2026-11-02', 'payment', $b->number, null, '250.00', '950.00', false],
            ['2026-11-03', 'preform_created', $c->number, '800.00', null, '1750.00', false],
            ['2026-11-04', 'payment', $a->number, null, '200.00', '1550.00', false],
            ['2026-11-04', 'payment', $a->number, null, '100.00', '1550.00', true],
            ['2026-11-05', 'preform_cancelled', $b->number, '-500.00', null, '1050.00', false],
            ['2026-11-06', 'refund', $b->number, null, '-50.00', '1100.00', false],
            ['2026-11-07', 'transfer', $b->number, null, null, '1100.00', false],
        ]);

        expect(CustomerLedger::describe(CustomerLedger::for($customer)['entries'][9]))
            ->toBe(__('customer_accounts.ledger.transfer', ['amount' => '$100.00', 'from' => '#'.$b->number, 'to' => '#'.$c->number]));
    });

    test('the account page shows it, with the preforms and the payments', function () {
        ['customer' => $customer] = accountScenario();

        $this->actingAs(accountsUser())->get(route('customer-accounts.show', $customer))
            ->assertInertia(fn (Assert $page) => $page
                ->component('customer-accounts/show')
                ->where('account.summary.remaining', '1100.00')
                ->has('account.preforms', 3)
                ->has('account.entries', 10)
                ->has('account.payments', 7));
    });
});

describe('the list', function () {
    test('shows customers who owe, largest balance first, and all of them on request', function () {
        $small = Preform::factory()->create(['total' => '200.00']);
        $large = Preform::factory()->create(['total' => '900.00']);
        $settled = Preform::factory()->create(['total' => '300.00']);
        accountPayment($settled, '300.00');
        Customer::factory()->create();

        $ids = fn (array $query = []): array => $this->actingAs(accountsUser())->get(route('customer-accounts.index', $query))
            ->viewData('page')['props']['accounts']['data'];

        expect(array_column($ids(), 'id'))->toBe([$large->customer_id, $small->customer_id])
            ->and(array_column($ids(['filter' => ['balance' => 'all'], 'sort' => 'remaining', 'direction' => 'asc']), 'id'))
            ->toBe([$settled->customer_id, $small->customer_id, $large->customer_id]);
    });

    test('filters by area, customer type and how long since the last payment; searches by name or phone', function () {
        $area = Area::factory()->create();
        $recent = Preform::factory()->for(Customer::factory()->create(['area_id' => $area->id, 'type' => CustomerType::Wholesale, 'name' => 'Rami Haddad', 'phone' => '03123456']))->create();
        $quiet = Preform::factory()->create();
        $never = Preform::factory()->create();
        accountPayment($recent, '100.00', attributes: ['paid_on' => '2026-11-01']);
        accountPayment($quiet, '100.00', attributes: ['paid_on' => '2026-09-26']);
        // A voided payment isn't a payment.
        accountPayment($never, '100.00', attributes: ['paid_on' => '2026-11-09', 'voided_at' => now()]);

        $ids = fn (array $query): array => collect($this->actingAs(accountsUser())->get(route('customer-accounts.index', $query))
            ->viewData('page')['props']['accounts']['data'])->pluck('id')->sort()->values()->all();

        expect($ids(['filter' => ['area' => (string) $area->id]]))->toBe([$recent->customer_id])
            ->and($ids(['filter' => ['type' => 'wholesale']]))->toBe([$recent->customer_id])
            ->and($ids(['filter' => ['quiet' => '30']]))->toBe([$quiet->customer_id, $never->customer_id])
            ->and($ids(['filter' => ['quiet' => '60']]))->toBe([$never->customer_id])
            ->and($ids(['search' => 'rami']))->toBe([$recent->customer_id])
            ->and($ids(['search' => '03 123']))->toBe([$recent->customer_id]);
    });

    test('summary: what is owed, and what came in this month and today', function () {
        $one = Preform::factory()->create(['total' => '1000.00']);
        $two = Preform::factory()->create(['total' => '500.00']);
        accountPayment($one, '100.00', PaymentKind::FirstPayment, ['paid_on' => '2026-11-10']);
        accountPayment($one, '50.00', attributes: ['paid_on' => '2026-11-03']);
        accountPayment($two, '70.00', attributes: ['paid_on' => '2026-10-31']);
        accountPayment($two, '30.00', attributes: ['paid_on' => '2026-11-10', 'voided_at' => now()]);
        // Money held on a cancelled preform is credit, not something owed.
        $credit = Preform::factory()->cancelled()->create(['total' => '400.00']);
        accountPayment($credit, '400.00', attributes: ['paid_on' => '2026-11-10']);
        accountPayment($credit, '25.00', PaymentKind::Refund, ['paid_on' => '2026-11-10']);

        expect(CustomerBalances::summary())->toBe([
            'outstanding' => '1280.00',
            'collected_month' => '550.00',
            'collected_today' => '500.00',
        ]);

        $this->actingAs(accountsUser())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.outstanding_balance', '1280.00')
                ->where('stats.collected_this_month', '550.00'));
    });
});

describe('who sees accounts', function () {
    test('sales and the factory get no account data anywhere', function (RoleName $role) {
        $preform = Preform::factory()->create();
        $user = accountsUser($role);

        $this->actingAs($user)->get(route('customer-accounts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('customer-accounts.show', $preform->customer_id))->assertForbidden();
        $this->actingAs($user)->getJson(route('customer-accounts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('print.customer-statement', $preform->customer_id))->assertForbidden();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->missing('stats.outstanding_balance')
                ->missing('stats.collected_this_month'));
    })->with([RoleName::Sales, RoleName::Factory]);

    test('the customer page sends the account only to those who may see it', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(accountsUser(RoleName::Sales))->get(route('customers.show', $preform->customer_id))
            ->assertInertia(fn (Assert $page) => $page->missing('account')->loadDeferredProps(fn (Assert $reload) => $reload->missing('account')));

        $this->actingAs(accountsUser())->get(route('customers.show', $preform->customer_id))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('account.summary.remaining', '1000.00')));
    });
});
