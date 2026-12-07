<?php

use App\Actions\CashBox\CloseCashDay;
use App\Actions\CashBox\RecordCashEntry;
use App\Enums\CashBoxEntryType;
use App\Enums\PaymentMethod;
use App\Enums\RoleName;
use App\Models\CashBoxClosing;
use App\Models\CashBoxEntry;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\CashBox;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->accountant = User::factory()->withRole(RoleName::Accounting)->create();
    $this->yesterday = now()->subDay()->toDateString();
    $this->today = now()->toDateString();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function closingEntry(CashBoxEntryType $type, string $amount, string $date, array $overrides = []): CashBoxEntry
{
    return RecordCashEntry::handle([
        'type' => $type,
        'method' => PaymentMethod::Cash,
        'amount' => $amount,
        'date' => $date,
        ...$overrides,
    ], User::factory()->create());
}

describe('closing the day', function () {
    test('the expected cash is the box up to the end of that day', function () {
        $preform = Preform::factory()->create();
        closingEntry(CashBoxEntryType::OpeningBalance, '100.00', now()->subDays(3)->toDateString());
        Payment::factory()->for($preform)->create(['amount' => '40.00', 'method' => PaymentMethod::Cash, 'paid_on' => $this->yesterday]);
        Payment::factory()->for($preform)->create(['amount' => '999.00', 'method' => PaymentMethod::Cash, 'paid_on' => $this->today]);
        SupplierPayment::factory()->create(['amount' => '15.00', 'method' => 'cash', 'paid_on' => $this->yesterday]);

        $closing = CloseCashDay::handle($this->yesterday, '120.00', 'Short', false, $this->accountant);

        expect($closing->expected_cash)->toBe('125.00')
            ->and($closing->counted_cash)->toBe('120.00')
            ->and($closing->difference)->toBe('-5.00')
            ->and($closing->closed_by)->toBe($this->accountant->id)
            ->and(CashBoxEntry::query()->count())->toBe(1);
    });

    test('a difference is recorded as an adjustment only when asked', function () {
        closingEntry(CashBoxEntryType::OpeningBalance, '100.00', $this->yesterday);

        CloseCashDay::handle($this->yesterday, '90.00', 'Missing ten', true, $this->accountant);

        $adjustment = CashBoxEntry::query()->where('type', CashBoxEntryType::Adjustment->value)->sole();
        expect($adjustment->direction)->toBe('out')
            ->and($adjustment->amount)->toBe('10.00')
            ->and($adjustment->entry_date->toDateString())->toBe($this->yesterday)
            ->and(CashBox::balances($this->yesterday)['cash'])->toBe('90.00');
    });

    test('only one closing a day and never a future day', function () {
        CloseCashDay::handle($this->yesterday, '0.00', null, false, $this->accountant);

        expect(fn () => CloseCashDay::handle($this->yesterday, '0.00', null, false, $this->accountant))
            ->toThrow(ValidationException::class);
        expect(fn () => CloseCashDay::handle(now()->addDay()->toDateString(), '0.00', null, false, $this->accountant))
            ->toThrow(ValidationException::class);
        expect(CashBoxClosing::query()->count())->toBe(1);
    });

    test('the preview and the closing need the manage permission', function () {
        $sales = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($sales)->get(route('cash-box.closings.preview', ['date' => $this->yesterday]))->assertForbidden();
        $this->actingAs($this->accountant)->get(route('cash-box.closings.preview', ['date' => $this->yesterday]))
            ->assertOk()->assertJson(['expected_cash' => '0.00', 'closed' => false]);

        $this->actingAs($this->accountant)
            ->post(route('cash-box.closings.store'), ['date' => $this->yesterday, 'counted_cash' => '12.50'])
            ->assertRedirect();
        expect(CashBoxClosing::query()->sole()->difference)->toBe('12.50');
    });
});

describe('reopening', function () {
    test('only an administrator reopens a day, and it is logged', function () {
        $closing = CloseCashDay::handle($this->yesterday, '0.00', null, false, $this->accountant);

        $this->actingAs($this->accountant)->delete(route('cash-box.closings.destroy', $closing))->assertForbidden();
        expect(CashBoxClosing::query()->count())->toBe(1);

        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $this->actingAs($admin)->delete(route('cash-box.closings.destroy', $closing))->assertRedirect();

        expect(CashBoxClosing::query()->count())->toBe(0)
            ->and(Activity::query()->where('event', 'reopened')->count())->toBe(1);
    });
});

describe('the warning', function () {
    test('the last day with movements before today must be closed', function () {
        expect(CashBox::unclosedDay())->toBeNull();

        closingEntry(CashBoxEntryType::Deposit, '10.00', now()->subDays(2)->toDateString());
        expect(CashBox::unclosedDay())->toBe(now()->subDays(2)->toDateString());

        CloseCashDay::handle(now()->subDays(2)->toDateString(), '10.00', null, false, $this->accountant);
        expect(CashBox::unclosedDay())->toBeNull();
    });
});

describe('the daily report', function () {
    test('totals add up from opening to closing and exclude voided rows', function () {
        $preform = Preform::factory()->create();
        closingEntry(CashBoxEntryType::OpeningBalance, '100.00', now()->subDays(2)->toDateString());
        Payment::factory()->for($preform)->create(['amount' => '60.00', 'method' => PaymentMethod::Cash, 'paid_on' => $this->yesterday]);
        Payment::factory()->for($preform)->create(['amount' => '25.00', 'method' => PaymentMethod::Whish, 'paid_on' => $this->yesterday]);
        Payment::factory()->for($preform)->create(['amount' => '500.00', 'method' => PaymentMethod::Cash, 'paid_on' => $this->yesterday, 'voided_at' => now(), 'void_reason' => 'x']);
        SupplierPayment::factory()->create(['amount' => '10.00', 'method' => 'cash', 'paid_on' => $this->yesterday]);
        closingEntry(CashBoxEntryType::Expense, '5.00', $this->yesterday, ['category' => 'transport']);
        closingEntry(CashBoxEntryType::Expense, '3.00', $this->yesterday, ['category' => 'stationery']);

        $report = CashBox::dayReport($this->yesterday, $this->accountant);

        expect($report['opening'])->toBe(['cash' => '100.00', 'whish' => '0.00'])
            ->and($report['in'])->toBe(['cash' => '60.00', 'whish' => '25.00'])
            ->and($report['out'])->toBe(['cash' => '18.00', 'whish' => '0.00'])
            ->and($report['closing'])->toBe(['cash' => '142.00', 'whish' => '25.00'])
            ->and(collect($report['groups'])->where('type', 'expense')->count())->toBe(2);
    });

    test('the report prints for the cash box, shows the count and refuses future days', function () {
        CloseCashDay::handle($this->yesterday, '7.00', 'Counted twice', false, $this->accountant);

        $this->actingAs($this->accountant)
            ->get(route('print.cash-report', $this->yesterday))
            ->assertOk()
            ->assertSee('Counted twice');

        $this->actingAs($this->accountant)->get(route('print.cash-report', now()->addDay()->toDateString()))->assertNotFound();
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('print.cash-report', $this->yesterday))->assertForbidden();
    });
});
