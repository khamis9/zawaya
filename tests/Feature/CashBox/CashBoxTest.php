<?php

use App\Actions\CashBox\RecordCashEntry;
use App\Enums\CashBoxEntryType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Enums\SupplierPaymentMethod;
use App\Models\CashBoxEntry;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AmountInWords;
use App\Support\CashBox;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->accountant = User::factory()->withRole(RoleName::Accounting)->create();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function cashEntry(CashBoxEntryType $type, string $amount, array $overrides = []): CashBoxEntry
{
    return RecordCashEntry::handle([
        'type' => $type,
        'method' => PaymentMethod::Cash,
        'amount' => $amount,
        'date' => now()->toDateString(),
        ...$overrides,
    ], User::factory()->create());
}

function boxBalances(): array
{
    return CashBox::balances();
}

describe('balances', function () {
    test('customer payments, refunds and supplier payments move the box by method', function () {
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['amount' => '100.00', 'method' => PaymentMethod::Cash]);
        Payment::factory()->for($preform)->first()->create(['amount' => '50.00', 'method' => PaymentMethod::Whish]);
        Payment::factory()->for($preform)->create(['kind' => PaymentKind::Refund, 'amount' => '30.00', 'method' => PaymentMethod::Cash]);
        SupplierPayment::factory()->create(['amount' => '20.00', 'method' => SupplierPaymentMethod::Cash]);
        SupplierPayment::factory()->create(['amount' => '10.00', 'method' => SupplierPaymentMethod::Whish]);

        expect(boxBalances())->toMatchArray(['cash' => '50.00', 'whish' => '40.00', 'total' => '90.00']);
    });

    test('voided payments, supplier payments and entries count for nothing', function () {
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['amount' => '100.00', 'voided_at' => now(), 'void_reason' => 'Mistake']);
        SupplierPayment::factory()->voided()->create(['amount' => '40.00']);
        $entry = cashEntry(CashBoxEntryType::Deposit, '25.00');

        expect(boxBalances()['cash'])->toBe('25.00');

        $this->actingAs($this->accountant)
            ->post(route('cash-box.entries.void', $entry), ['reason' => 'Entered twice'])
            ->assertSessionHasNoErrors();

        expect(boxBalances()['cash'])->toBe('0.00');
    });

    test('transfers between preforms never touch the box', function () {
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['kind' => PaymentKind::TransferOut, 'amount' => '60.00', 'method' => PaymentMethod::Cash]);
        Payment::factory()->for($preform)->create(['kind' => PaymentKind::TransferIn, 'amount' => '60.00', 'method' => PaymentMethod::Cash]);

        expect(boxBalances()['total'])->toBe('0.00');
    });

    test('a supplier paid by "other" is not in the box', function () {
        SupplierPayment::factory()->create(['amount' => '70.00', 'method' => SupplierPaymentMethod::Other, 'method_note' => 'Bank transfer']);

        expect(boxBalances()['total'])->toBe('0.00')
            ->and(CashBox::rows([], $this->accountant))->toHaveCount(0);
    });

    test('manual entries are signed by their type and adjustments by their direction', function () {
        cashEntry(CashBoxEntryType::OpeningBalance, '500.00');
        cashEntry(CashBoxEntryType::Deposit, '100.00', ['method' => PaymentMethod::Whish]);
        cashEntry(CashBoxEntryType::Expense, '35.50', ['category' => 'transport']);
        cashEntry(CashBoxEntryType::Adjustment, '4.50', ['direction' => 'out', 'note' => 'Counted short']);
        cashEntry(CashBoxEntryType::Adjustment, '1.00', ['direction' => 'in', 'note' => 'Found a coin']);

        expect(boxBalances())->toMatchArray(['cash' => '461.00', 'whish' => '100.00']);
    });

    test('there is one opening balance until it is voided', function () {
        cashEntry(CashBoxEntryType::OpeningBalance, '500.00');

        expect(fn () => cashEntry(CashBoxEntryType::OpeningBalance, '10.00'))->toThrow(ValidationException::class);
    });
});

describe('advances', function () {
    test('an advance stays open until returned, in parts, and never more than is open', function () {
        $employee = Employee::factory()->create();
        $advance = cashEntry(CashBoxEntryType::Advance, '200.00', ['employee_id' => $employee->id]);

        expect(boxBalances())->toMatchArray(['cash' => '-200.00', 'open_advances' => '200.00']);

        cashEntry(CashBoxEntryType::AdvanceReturn, '50.00', ['employee_id' => $employee->id, 'advance_id' => $advance->id]);

        expect(boxBalances())->toMatchArray(['cash' => '-150.00', 'open_advances' => '150.00']);

        $this->actingAs($this->accountant)
            ->post(route('cash-box.entries.store'), [
                'type' => 'advance_return', 'method' => 'cash', 'amount' => '150.01', 'date' => now()->toDateString(),
                'employee_id' => $employee->id, 'advance_id' => $advance->id,
            ])
            ->assertSessionHasErrors('amount');

        cashEntry(CashBoxEntryType::AdvanceReturn, '150.00', ['employee_id' => $employee->id, 'advance_id' => $advance->id]);

        expect(boxBalances())->toMatchArray(['cash' => '0.00', 'open_advances' => '0.00'])
            ->and(CashBox::advances($employee->id)->sole())->toMatchArray(['amount' => '200.00', 'returned' => '200.00', 'open' => '0.00']);
    });

    test('a return must name an open advance of the same employee', function () {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $advance = cashEntry(CashBoxEntryType::Advance, '80.00', ['employee_id' => $employee->id]);

        expect(fn () => cashEntry(CashBoxEntryType::AdvanceReturn, '10.00', ['employee_id' => $other->id, 'advance_id' => $advance->id]))
            ->toThrow(ValidationException::class);
    });

    test('an advance with live returns cannot be voided until they are', function () {
        $employee = Employee::factory()->create();
        $advance = cashEntry(CashBoxEntryType::Advance, '80.00', ['employee_id' => $employee->id]);
        $return = cashEntry(CashBoxEntryType::AdvanceReturn, '30.00', ['employee_id' => $employee->id, 'advance_id' => $advance->id]);

        $this->actingAs($this->accountant)
            ->post(route('cash-box.entries.void', $advance), ['reason' => 'Mistake'])
            ->assertSessionHasErrors('reason');

        $this->post(route('cash-box.entries.void', $return), ['reason' => 'Mistake'])->assertSessionHasNoErrors();
        $this->post(route('cash-box.entries.void', $advance), ['reason' => 'Mistake'])->assertSessionHasNoErrors();

        expect(boxBalances())->toMatchArray(['cash' => '0.00', 'open_advances' => '0.00']);
    });

    test('the employee page lists advances with returned and open amounts', function () {
        $employee = Employee::factory()->create();
        $advance = cashEntry(CashBoxEntryType::Advance, '120.00', ['employee_id' => $employee->id]);
        cashEntry(CashBoxEntryType::AdvanceReturn, '20.00', ['employee_id' => $employee->id, 'advance_id' => $advance->id]);

        $this->actingAs($this->accountant)
            ->get(route('employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page
                ->component('employees/show')
                ->where('advances.0.amount', '120.00')
                ->where('advances.0.returned', '20.00')
                ->where('advances.0.open', '100.00'));
    });
});

describe('the log', function () {
    test('it merges every source and filters by direction, method, type, employee and dates', function () {
        $employee = Employee::factory()->create();
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['amount' => '100.00', 'method' => PaymentMethod::Cash, 'paid_on' => '2026-11-01']);
        SupplierPayment::factory()->create(['amount' => '20.00', 'method' => SupplierPaymentMethod::Whish, 'paid_on' => '2026-11-05']);
        cashEntry(CashBoxEntryType::Advance, '40.00', ['employee_id' => $employee->id, 'date' => '2026-11-10']);

        $all = CashBox::rows([], $this->accountant);

        expect($all)->toHaveCount(3)
            ->and($all->first()['type'])->toBe('advance')
            ->and(CashBox::rows(['direction' => 'in'], $this->accountant))->toHaveCount(1)
            ->and(CashBox::rows(['method' => 'whish'], $this->accountant)->sole()['type'])->toBe('supplier_payment')
            ->and(CashBox::rows(['type' => 'customer_payment'], $this->accountant))->toHaveCount(1)
            ->and(CashBox::rows(['employee' => $employee->id], $this->accountant))->toHaveCount(1)
            ->and(CashBox::rows(['from' => '2026-11-04', 'to' => '2026-11-06'], $this->accountant))->toHaveCount(1);
    });

    test('the page sends balances and rows to people who may view the box', function () {
        cashEntry(CashBoxEntryType::Deposit, '75.00');

        $this->actingAs($this->accountant)
            ->get(route('cash-box.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('cash-box/index')
                ->where('balances.cash', '75.00')
                ->where('can_manage', true)
                ->has('rows', 1));
    });
});

describe('permissions', function () {
    test('sales and the factory have no cash box', function (RoleName $role) {
        $user = User::factory()->withRole($role)->create();

        $this->actingAs($user)->get(route('cash-box.index'))->assertForbidden();
        $this->post(route('cash-box.entries.store'), ['type' => 'deposit', 'method' => 'cash', 'amount' => '5', 'date' => now()->toDateString()])->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);

    test('viewing is not managing', function () {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permission::findOrCreate('cash_box.view', 'web'));

        $this->actingAs($viewer)->get(route('cash-box.index'))
            ->assertInertia(fn (Assert $page) => $page->where('can_manage', false));
        $this->post(route('cash-box.entries.store'), ['type' => 'deposit', 'method' => 'cash', 'amount' => '5', 'date' => now()->toDateString()])->assertForbidden();
        expect(CashBoxEntry::query()->count())->toBe(0);
    });

    test('accounting records an expense that needs a category', function () {
        $this->actingAs($this->accountant)
            ->post(route('cash-box.entries.store'), ['type' => 'expense', 'method' => 'cash', 'amount' => '12.00', 'date' => now()->toDateString()])
            ->assertSessionHasErrors('category');

        $this->post(route('cash-box.entries.store'), ['type' => 'expense', 'method' => 'cash', 'amount' => '12.00', 'date' => now()->toDateString(), 'category' => 'stationery'])
            ->assertSessionHasNoErrors();

        expect(CashBoxEntry::query()->sole()->created_by)->toBe($this->accountant->id);
    });

    test('an entry cannot be dated in the future', function () {
        $this->actingAs($this->accountant)
            ->post(route('cash-box.entries.store'), ['type' => 'deposit', 'method' => 'cash', 'amount' => '12.00', 'date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('date');
    });
});

describe('payment vouchers', function () {
    test('an expense voucher prints the number, amount, payee and category, and keeps its number', function () {
        $expense = cashEntry(CashBoxEntryType::Expense, '35.50', ['category' => 'transport', 'paid_to' => 'Taxi driver', 'note' => 'Delivery fuel']);

        $first = $this->actingAs($this->accountant)->get(route('print.cash-voucher', ['entry', $expense->id]));

        $first->assertOk()
            ->assertSee(__('print.voucher_title'))
            ->assertSee('Taxi driver')
            ->assertSee('Delivery fuel')
            ->assertSee('$35.50')
            ->assertSee(AmountInWords::dollars('35.50'))
            ->assertSee(__('cash_box.categories.transport'));

        $number = $expense->fresh()->voucher_number;
        $this->get(route('print.cash-voucher', ['entry', $expense->id]))->assertOk();

        expect($number)->toBe(1)->and($expense->fresh()->voucher_number)->toBe(1);
    });

    test('supplier payments and refunds have vouchers in the same series', function () {
        $supplierPayment = SupplierPayment::factory()->create(['amount' => '90.00']);
        $refund = Payment::factory()->create(['kind' => PaymentKind::Refund, 'amount' => '30.00', 'method' => PaymentMethod::Whish]);

        $this->actingAs($this->accountant)
            ->get(route('print.cash-voucher', ['supplier-payment', $supplierPayment->id]))
            ->assertOk()->assertSee($supplierPayment->supplier->name)->assertSee('$90.00');
        $this->get(route('print.cash-voucher', ['refund', $refund->id]))
            ->assertOk()->assertSee($refund->customer->name)->assertSee('$30.00');

        expect($supplierPayment->fresh()->voucher_number)->toBe(1)->and($refund->fresh()->voucher_number)->toBe(2);
    });

    test('a returned advance prints as a cash receipt, a deposit has nothing to print', function () {
        $employee = Employee::factory()->create();
        $advance = cashEntry(CashBoxEntryType::Advance, '100.00', ['employee_id' => $employee->id]);
        $return = cashEntry(CashBoxEntryType::AdvanceReturn, '40.00', ['employee_id' => $employee->id, 'advance_id' => $advance->id]);
        $deposit = cashEntry(CashBoxEntryType::Deposit, '10.00');

        $this->actingAs($this->accountant)
            ->get(route('print.cash-voucher', ['entry', $return->id]))
            ->assertOk()->assertSee(__('print.cash_receipt_title'))->assertSee($employee->full_name);
        $this->get(route('print.cash-voucher', ['entry', $deposit->id]))->assertNotFound();
        $this->get(route('print.cash-voucher', ['entry', $advance->id]))->assertOk()->assertSee(__('print.voucher_title'));
    });

    test('people without the cash box cannot print vouchers', function () {
        $expense = cashEntry(CashBoxEntryType::Expense, '5.00', ['category' => 'other']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('print.cash-voucher', ['entry', $expense->id]))
            ->assertForbidden();
    });
});
