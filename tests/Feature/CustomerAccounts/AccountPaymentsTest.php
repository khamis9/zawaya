<?php

use App\Enums\PaymentKind;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');

    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->customer = Customer::factory()->create(['name' => 'Rami Haddad']);
    // $1,000 each; the newer one is created first so order dates decide, not ids.
    $this->newer = Preform::factory()->for($this->customer)->create(['order_date' => '2026-11-08']);
    $this->older = Preform::factory()->for($this->customer)->create(['order_date' => '2026-11-01']);
});

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function onAccountInput(string $amount, array $data = []): array
{
    return ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-11-10', 'note' => null, ...$data];
}

/**
 * @return list<array{preform_id: int, amount: string}>
 */
function split(Preform $older, string $first, Preform $newer, string $second): array
{
    return [
        ['preform_id' => $older->id, 'amount' => $first],
        ['preform_id' => $newer->id, 'amount' => $second],
    ];
}

function lastReceiptNumber(): int
{
    return (int) DB::table('document_counters')->where('key', 'receipts')->value('last_number');
}

describe('recording', function () {
    test('fills the oldest preform first, as one group with one receipt number', function () {
        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput('1250'))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $first = $this->older->payments()->sole();
        $second = $this->newer->payments()->sole();

        expect($first->amount)->toBe('1000.00')
            ->and($second->amount)->toBe('250.00')
            ->and($first->kind)->toBe(PaymentKind::Installment)
            ->and($second->kind)->toBe(PaymentKind::Installment)
            ->and($first->account_payment_id)->not->toBeNull()->toBe($second->account_payment_id)
            ->and($first->receipt_number)->toBe(1)
            ->and($second->receipt_number)->toBeNull()
            ->and($second->displayReceiptNumber())->toBe(1)
            ->and(lastReceiptNumber())->toBe(1);

        $this->actingAs($this->accounting)->get(route('customer-accounts.show', $this->customer))
            ->assertInertia(fn (Assert $page) => $page
                ->where('account.payments.0.receipt_number', 1)
                ->where('account.payments.1.receipt_number', 1)
                ->where('account.payments.0.account_payment_id', $first->account_payment_id));
    });

    test('shows a group of one row as a normal payment', function () {
        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput('400'))
            ->assertSessionHasNoErrors();

        // The list's label and the void dialog's scope question follow this key.
        $this->actingAs($this->accounting)->get(route('customer-accounts.show', $this->customer))
            ->assertInertia(fn (Assert $page) => $page
                ->where('account.payments.0.account_payment_id', null)
                ->where('account.payments.0.receipt_number', 1));
    });

    test('takes the split as typed, skipping a preform given nothing', function () {
        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput('400', ['allocations' => split($this->older, '0', $this->newer, '400')]))
            ->assertSessionHasNoErrors();

        expect($this->older->payments()->count())->toBe(0)
            ->and($this->newer->payments()->sole()->amount)->toBe('400.00');
    });

    test('is refused when the split is wrong or too much', function (string $amount, ?array $parts, string $error) {
        $data = $parts === null ? [] : ['allocations' => split($this->older, $parts[0], $this->newer, $parts[1])];

        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput($amount, $data))
            ->assertSessionHasErrors($error);

        expect(Payment::query()->count())->toBe(0)
            ->and(lastReceiptNumber())->toBe(0);
    })->with([
        'sum below the amount' => ['500', ['200', '200'], 'allocations'],
        'sum above the amount' => ['500', ['300', '300'], 'allocations'],
        'over a preform’s remaining' => ['1100', ['1100', '0'], 'allocations.0.amount'],
        'over the total remaining' => ['2000.01', null, 'amount'],
    ]);

    test('refuses a preform of another customer or one that owes nothing', function () {
        $stranger = Preform::factory()->create();
        $cancelled = Preform::factory()->for($this->customer)->cancelled()->create();

        foreach ([$stranger, $cancelled] as $preform) {
            $this->actingAs($this->accounting)
                ->post(route('payments.on-account', $this->customer), onAccountInput('100', [
                    'allocations' => [['preform_id' => $preform->id, 'amount' => '100']],
                ]))
                ->assertSessionHasErrors('allocations.0.amount');
        }

        expect(Payment::query()->count())->toBe(0);
    });

    test('saves nothing when one part fails', function () {
        // The first part is fine; the second would be dated before its order.
        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput('1500', [
                'paid_on' => '2026-11-05',
                'next_payment_on' => '2026-12-01',
                'allocations' => split($this->older, '1000', $this->newer, '500'),
            ]))
            ->assertSessionHasErrors('allocations.1.amount');

        expect(Payment::query()->count())->toBe(0)
            ->and(lastReceiptNumber())->toBe(0)
            ->and($this->older->fresh()->next_payment_on)->toBeNull();
    });

    test('sets the next payment date on every preform that still owes', function () {
        $untouched = Preform::factory()->for($this->customer)->create(['order_date' => '2026-11-09']);

        $this->actingAs($this->accounting)
            ->post(route('payments.on-account', $this->customer), onAccountInput('1100', ['next_payment_on' => '2026-12-01']))
            ->assertSessionHasNoErrors();

        expect($this->older->fresh()->next_payment_on)->toBeNull()
            ->and($this->newer->fresh()->next_payment_on->toDateString())->toBe('2026-12-01')
            ->and($untouched->fresh()->next_payment_on->toDateString())->toBe('2026-12-01');
    });

    test('needs the permission to record payments', function () {
        $sales = User::factory()->withRole(RoleName::Sales)->create();

        $this->actingAs($sales)
            ->post(route('payments.on-account', $this->customer), onAccountInput('100'))
            ->assertForbidden();
    });
});

describe('receipt', function () {
    test('lists every part with what remained, and never changes afterwards', function () {
        $this->actingAs($this->accounting)->post(route('payments.on-account', $this->customer), onAccountInput('1250'));
        [$first, $second] = [$this->older->payments()->sole(), $this->newer->payments()->sole()];

        $assertReceipt = function (Payment $payment) {
            $this->actingAs($this->accounting)->get(route('print.payment-receipt', $payment))
                ->assertOk()
                ->assertSee(__('print.on_account'))
                ->assertSeeInOrder(['$1,250.00', '#'.$this->older->number, '$1,000.00', '$0.00', '#'.$this->newer->number, '$250.00', '$750.00', __('print.total_remaining_after'), '$750.00'])
                ->assertDontSee(__('print.receipt_voided'));
        };

        $assertReceipt($first);
        $assertReceipt($second);

        $this->travel(1)->day();
        Payment::factory()->for($this->newer)->create(['amount' => '100.00', 'paid_on' => '2026-11-11']);

        $assertReceipt($first);
    });
});

test('a group of one row prints the ordinary receipt of its preform', function () {
    $this->actingAs($this->accounting)->post(route('payments.on-account', $this->customer), onAccountInput('400', ['next_payment_on' => '2026-12-01']));

    $this->actingAs($this->accounting)->get(route('print.payment-receipt', $this->older->payments()->sole()))
        ->assertOk()
        ->assertSeeInOrder([__('print.remaining_on_preform'), '$600.00', __('print.next_payment_date'), '01/12/2026'])
        ->assertDontSee(__('print.on_account'))
        ->assertDontSee(__('print.total_remaining_after'));
});

describe('voiding', function () {
    beforeEach(function () {
        $this->actingAs($this->accounting)->post(route('payments.on-account', $this->customer), onAccountInput('1250'));
        $this->first = $this->older->payments()->sole();
        $this->second = $this->newer->payments()->sole();
    });

    test('voids the whole payment by default', function () {
        $this->actingAs($this->accounting)
            ->post(route('payments.void', $this->second), ['reason' => 'Typed twice'])
            ->assertSessionHasNoErrors();

        expect($this->first->fresh()->isVoided())->toBeTrue()
            ->and($this->second->fresh()->isVoided())->toBeTrue()
            ->and($this->older->fresh()->remainingAmount())->toBe('1000.00')
            ->and($this->newer->fresh()->remainingAmount())->toBe('1000.00');

        $this->actingAs($this->accounting)->get(route('print.payment-receipt', $this->first))
            ->assertSee(__('print.receipt_voided'))
            ->assertSee('Typed twice');
    });

    test('can void one part only, which the receipt marks', function () {
        $this->actingAs($this->accounting)
            ->post(route('payments.void', $this->first), ['reason' => 'Wrong preform', 'scope' => 'one'])
            ->assertSessionHasNoErrors();

        expect($this->first->fresh()->isVoided())->toBeTrue()
            ->and($this->second->fresh()->isVoided())->toBeFalse();

        // The part still counting keeps the number, and the voided one is marked.
        $this->actingAs($this->accounting)->get(route('print.payment-receipt', $this->second))
            ->assertOk()
            ->assertSee('('.__('print.receipt_voided').')');

        // The rest can still be voided together afterwards.
        $this->actingAs($this->accounting)
            ->post(route('payments.void', $this->second), ['reason' => 'All of it'])
            ->assertSessionHasNoErrors();

        expect($this->second->fresh()->isVoided())->toBeTrue()
            ->and($this->first->fresh()->void_reason)->toBe('Wrong preform');
    });
});

test('a preform sharing a payment on account keeps its customer', function () {
    $this->actingAs($this->accounting)->post(route('payments.on-account', $this->customer), onAccountInput('1250'));
    $seller = User::factory()->withRole(RoleName::Sales)->create();

    $this->actingAs($seller)
        ->put(route('preforms.update', $this->older), [
            'customer_id' => Customer::factory()->create()->id,
            'seller_id' => $seller->id,
            'order_date' => '2026-11-01',
            'delivery_date' => '2026-12-01',
            'lines' => [['type' => 'custom', 'item_name' => 'TV unit', 'quantity' => 1, 'unit_price' => '1000']],
        ])
        ->assertSessionHasErrors(['customer_id' => __('preforms.errors.customer_has_account_payment')]);

    expect($this->older->fresh()->customer_id)->toBe($this->customer->id);
});
