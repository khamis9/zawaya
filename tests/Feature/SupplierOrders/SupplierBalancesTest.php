<?php

use App\Actions\SupplierPayments\RecordSupplierPayment;
use App\Enums\RoleName;
use App\Enums\SupplierPaymentMethod;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\SupplierBalances;
use App\Support\SupplierLedger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function sbUser(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * Two suppliers:
 * - Aleppo: orders $500 (waiting), $300 (cancelled), $200 (received) and a $100
 *   one that was deleted; payments $250 and a voided $50 → owes $450;
 * - Byblos: an order of $100 and an advance payment of $300 → balance −$200
 *   (credit, which "owed" and the dashboard leave out).
 *
 * @return array{a: Supplier, b: Supplier}
 */
function sbScenario(): array
{
    $a = Supplier::factory()->create(['name' => 'Aleppo Fabrics']);
    $b = Supplier::factory()->create(['name' => 'Byblos Metal']);

    SupplierOrder::factory()->for($a)->create(['ordered_on' => '2026-11-01', 'total' => '500.00', 'voucher_number' => 'V-100']);
    SupplierOrder::factory()->for($a)->cancelled()->create(['ordered_on' => '2026-11-02', 'total' => '300.00']);
    SupplierOrder::factory()->for($a)->received()->create(['ordered_on' => '2026-11-03', 'total' => '200.00']);
    SupplierOrder::factory()->for($a)->create(['ordered_on' => '2026-11-04', 'total' => '100.00'])->delete();
    SupplierPayment::factory()->for($a)->create(['amount' => '250.00', 'paid_on' => '2026-11-05']);
    SupplierPayment::factory()->for($a)->voided()->create(['amount' => '50.00', 'paid_on' => '2026-11-06']);

    SupplierOrder::factory()->for($b)->create(['ordered_on' => '2026-11-02', 'total' => '100.00']);
    SupplierPayment::factory()->for($b)->create(['amount' => '300.00', 'paid_on' => '2026-11-07', 'is_advance' => true]);

    return ['a' => $a, 'b' => $b];
}

describe('one calculation everywhere', function () {
    test('the suppliers list, the dashboard, the ledger, the supplier page and the statement agree', function () {
        ['a' => $a, 'b' => $b] = sbScenario();
        $admin = sbUser(RoleName::Admin);

        expect(SupplierBalances::balanceCents($a))->toBe(45000)
            ->and(SupplierBalances::balanceCents($b))->toBe(-20000)
            // Only what we owe counts: the credit with Byblos is left out.
            ->and(SupplierBalances::outstandingCents())->toBe(45000)
            ->and(SupplierBalances::awaitingReceiptCount())->toBe(2);

        $this->actingAs($admin)->get(route('suppliers.index', ['sort' => 'balance', 'direction' => 'desc']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('suppliers.data.0.id', $a->id)
                ->where('suppliers.data.0.balance', '450.00')
                ->where('suppliers.data.1.id', $b->id)
                ->where('suppliers.data.1.balance', '-200.00'));

        $ledger = SupplierLedger::for($a);

        expect($ledger['summary'])->toBe(['ordered' => '700.00', 'paid' => '250.00', 'balance' => '450.00'])
            ->and(end($ledger['entries'])['balance'])->toBe('450.00')
            ->and(SupplierLedger::for($b)['summary']['balance'])->toBe('-200.00');

        $this->actingAs($admin)->get(route('suppliers.show', $a))
            ->assertInertia(fn (Assert $page) => $page
                ->where('account.summary.balance', '450.00')
                ->has('account.orders', 3)
                ->has('account.payments', 2));

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.owed_to_suppliers', '450.00')
                ->where('stats.supplier_orders_awaiting', 2));

        $this->actingAs($admin)->get(route('print.supplier-statement', $a))->assertOk()->assertSee('$450.00');
    });

    test('the ledger lists orders, payments, the cancellation reversal and the struck void with a running balance', function () {
        ['a' => $a] = sbScenario();

        $entries = collect(SupplierLedger::for($a)['entries']);

        expect($entries->pluck('type')->all())->toBe(['order_placed', 'order_placed', 'order_placed', 'payment', 'payment', 'order_cancelled'])
            ->and($entries->pluck('balance')->all())->toBe(['500.00', '800.00', '1000.00', '750.00', '750.00', '450.00'])
            ->and($entries[4]['voided'])->toBeTrue()
            ->and($entries[5]['charge'])->toBe('-300.00');
    });

    test('the same figures come out of the ledger once a payment is voided', function () {
        ['a' => $a] = sbScenario();
        $payment = SupplierPayment::query()->where('supplier_id', $a->id)->whereNull('voided_at')->sole();

        $this->actingAs(sbUser())->post(route('supplier-payments.void', $payment), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

        expect(SupplierBalances::balanceCents($a))->toBe(70000)
            ->and(SupplierLedger::for($a)['summary']['balance'])->toBe('700.00');
    });

    test('a user who may see suppliers but not their orders gets no money', function () {
        ['a' => $a] = sbScenario();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('suppliers.view');

        $this->actingAs($viewer)->get(route('suppliers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->missing('suppliers.data.0.balance'));

        $this->actingAs($viewer)->get(route('suppliers.show', $a))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('account', null));
    });

    test('sales sees no supplier figures on the dashboard', function () {
        sbScenario();

        $this->actingAs(sbUser(RoleName::Sales))->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->missing('stats.owed_to_suppliers')->missing('stats.supplier_orders_awaiting'));
    });
});

describe('paying a supplier', function () {
    function sbPay(Supplier $supplier, array $data = []): TestResponse
    {
        return test()->actingAs(sbUser())->post(route('supplier-payments.store', $supplier), [
            'amount' => '100.00',
            'method' => 'cash',
            'paid_on' => '2026-11-10',
            ...$data,
        ]);
    }

    test('a payment up to what we owe is recorded with who paid', function () {
        ['a' => $a] = sbScenario();

        sbPay($a, ['amount' => '450.00', 'note' => 'Settled'])->assertSessionHasNoErrors();

        $payment = SupplierPayment::query()->latest('id')->first();

        expect($payment->amount)->toBe('450.00')
            ->and($payment->is_advance)->toBeFalse()
            ->and($payment->paid_by)->not->toBeNull()
            ->and(SupplierBalances::balanceCents($a))->toBe(0);
    });

    test('more than we owe is refused unless it is ticked as an advance payment', function () {
        ['a' => $a] = sbScenario();

        sbPay($a, ['amount' => '450.01'])->assertSessionHasErrors('amount');
        expect(SupplierBalances::balanceCents($a))->toBe(45000);

        sbPay($a, ['amount' => '500.00', 'is_advance' => true])->assertSessionHasNoErrors();

        expect(SupplierBalances::balanceCents($a))->toBe(-5000)
            ->and(SupplierPayment::query()->latest('id')->first()->is_advance)->toBeTrue();
    });

    test('with nothing owed every payment has to be an advance', function () {
        ['b' => $b] = sbScenario();

        sbPay($b, ['amount' => '1.00'])->assertSessionHasErrors('amount');
        sbPay($b, ['amount' => '1.00', 'is_advance' => true])->assertSessionHasNoErrors();
    });

    test('the limit is checked in cents against the balance read under a lock, so back-to-back payments cannot beat it', function () {
        ['a' => $a] = sbScenario();
        $user = sbUser();

        RecordSupplierPayment::handle($a, '300.00', SupplierPaymentMethod::Cash, null, '2026-11-10', null, false, $user);

        expect(fn () => RecordSupplierPayment::handle($a, '150.01', SupplierPaymentMethod::Cash, null, '2026-11-10', null, false, $user))
            ->toThrow(ValidationException::class);

        RecordSupplierPayment::handle($a, '150.00', SupplierPaymentMethod::Cash, null, '2026-11-10', null, false, $user);

        expect(SupplierBalances::balanceCents($a))->toBe(0);
    });

    test('"other" needs a note, the date cannot be in the future, the amount must be money', function () {
        ['a' => $a] = sbScenario();

        sbPay($a, ['method' => 'other'])->assertSessionHasErrors('method_note');
        sbPay($a, ['method' => 'other', 'method_note' => 'Bank transfer'])->assertSessionHasNoErrors();
        sbPay($a, ['paid_on' => '2026-11-30'])->assertSessionHasErrors('paid_on');
        sbPay($a, ['amount' => '0'])->assertSessionHasErrors('amount');
        sbPay($a, ['amount' => '10.555'])->assertSessionHasErrors('amount');

        expect(SupplierPayment::query()->where('method', 'other')->sole()->method_note)->toBe('Bank transfer');
    });

    test('a payment is voided with a reason, stays on record, and logs one entry', function () {
        ['a' => $a] = sbScenario();
        $payment = SupplierPayment::query()->where('supplier_id', $a->id)->whereNull('voided_at')->sole();

        $this->actingAs(sbUser())->post(route('supplier-payments.void', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs(sbUser())->post(route('supplier-payments.void', $payment), ['reason' => 'Entered twice'])->assertSessionHasNoErrors();

        $payment->refresh();

        expect($payment->isVoided())->toBeTrue()
            ->and($payment->void_reason)->toBe('Entered twice')
            ->and($payment->voided_by)->not->toBeNull()
            ->and(SupplierPayment::query()->count())->toBe(3)
            ->and(Activity::query()->where('event', 'voided')->where('subject_type', $payment->getMorphClass())->count())->toBe(1);

        // Already voided: refused, nothing more is logged.
        $this->actingAs(sbUser())->post(route('supplier-payments.void', $payment), ['reason' => 'Again'])->assertSessionHasErrors('reason');
        expect(Activity::query()->where('event', 'voided')->count())->toBe(1);
    });

    test('payments are never deleted', function () {
        $payment = SupplierPayment::factory()->create();

        expect(fn () => $payment->delete())->toThrow(LogicException::class);
    });

    test('sales and the factory cannot pay or void', function (RoleName $role) {
        ['a' => $a] = sbScenario();
        $payment = SupplierPayment::query()->where('supplier_id', $a->id)->first();

        $this->actingAs(sbUser($role))->post(route('supplier-payments.store', $a), ['amount' => '1.00', 'method' => 'cash', 'paid_on' => '2026-11-10'])->assertForbidden();
        $this->actingAs(sbUser($role))->post(route('supplier-payments.void', $payment), ['reason' => 'x'])->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);

    test('a supplier with orders or payments cannot be deleted permanently', function () {
        ['a' => $a] = sbScenario();
        $empty = Supplier::factory()->create();

        expect($a->hasLinkedData())->toBeTrue()
            ->and($empty->hasLinkedData())->toBeFalse();
    });
});
