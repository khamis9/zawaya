<?php

use App\Actions\Preforms\PreformDraft;
use App\Actions\Preforms\SavePreform;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\ActivityHistory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function payer(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function paymentOn(Preform $preform, string $amount, PaymentKind $kind = PaymentKind::Installment, array $attributes = []): Payment
{
    return Payment::factory()->create(['preform_id' => $preform->id, 'amount' => $amount, 'kind' => $kind, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function paymentInput(Preform $preform, array $data = []): array
{
    return ['preform_id' => $preform->id, 'amount' => '250', 'method' => 'cash', 'paid_on' => '2026-11-10', 'note' => null, ...$data];
}

describe('recording a payment', function () {
    test('accounting records money received on a preform, with a receipt number and the receiver', function () {
        $preform = Preform::factory()->create();
        paymentOn($preform, '300.00', PaymentKind::FirstPayment);
        $accounting = payer();

        $this->actingAs($accounting)
            ->post(route('payments.store'), paymentInput($preform, ['amount' => '250.50', 'method' => 'whish', 'note' => 'Second visit']))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'success');

        $payment = $preform->payments()->where('kind', PaymentKind::Installment)->sole();

        expect($payment->amount)->toBe('250.50')
            ->and($payment->method)->toBe(PaymentMethod::Whish)
            ->and($payment->received_by)->toBe($accounting->id)
            ->and($payment->customer_id)->toBe($preform->customer_id)
            ->and($payment->receipt_number)->toBe(2)
            ->and($preform->fresh()->remainingAmount())->toBe('449.50')
            ->and(Activity::query()->where('subject_type', $payment->getMorphClass())->where('subject_id', $payment->id)->where('event', 'created')->exists())->toBeTrue();
    });

    test('a payment can not be more than what is still owed', function () {
        $preform = Preform::factory()->create();
        paymentOn($preform, '900.00', PaymentKind::FirstPayment);

        $this->actingAs(payer())
            ->post(route('payments.store'), paymentInput($preform, ['amount' => '100.01']))
            ->assertSessionHasErrors('amount');

        $this->actingAs(payer())
            ->post(route('payments.store'), paymentInput($preform, ['amount' => '100']))
            ->assertSessionHasNoErrors();

        expect($preform->fresh()->remainingAmount())->toBe('0.00');
    });

    test('needs an amount, a method and a date that is not in the future', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(payer())
            ->post(route('payments.store'), paymentInput($preform, ['amount' => '0', 'method' => null, 'paid_on' => '2026-11-11']))
            ->assertSessionHasErrors(['amount', 'method', 'paid_on']);

        expect($preform->payments()->count())->toBe(0);
    });

    test('no payments on a cancelled or deleted preform', function () {
        $cancelled = Preform::factory()->cancelled()->create();
        $deleted = Preform::factory()->create();
        $deleted->delete();

        $this->actingAs(payer())->post(route('payments.store'), paymentInput($cancelled))->assertSessionHasErrors('amount');
        $this->actingAs(payer())->post(route('payments.store'), paymentInput($deleted))->assertSessionHasErrors('preform_id');

        expect(Payment::query()->count())->toBe(0);
    });

    test('pending and delivered preforms take payments (customers pay over time)', function (string $state) {
        $preform = Preform::factory()->{$state}()->create();

        $this->actingAs(payer())->post(route('payments.store'), paymentInput($preform))->assertSessionHasNoErrors();

        expect($preform->fresh()->remainingAmount())->toBe('750.00');
    })->with(['pending', 'archived']);

    test('sales and the factory can not record payments', function (RoleName $role) {
        $preform = Preform::factory()->create();

        $this->actingAs(payer($role))->post(route('payments.store'), paymentInput($preform))->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);
});

describe('voiding', function () {
    test('a voided payment stays on record and no longer counts, with who, when and why', function () {
        $preform = Preform::factory()->create();
        $payment = paymentOn($preform, '400.00');
        $accounting = payer();

        $this->actingAs($accounting)
            ->post(route('payments.void', $payment), ['reason' => 'Entered twice'])
            ->assertSessionHasNoErrors();

        $payment->refresh();
        $entry = Activity::query()->where('subject_id', $payment->id)->where('event', 'voided')->sole();

        expect($payment->isVoided())->toBeTrue()
            ->and($payment->voided_by)->toBe($accounting->id)
            ->and($payment->void_reason)->toBe('Entered twice')
            ->and($preform->fresh()->remainingAmount())->toBe('1000.00')
            ->and($entry->properties['note'])->toBe('Entered twice')
            ->and(ActivityHistory::forPreform($preform)->pluck('id'))->toContain($entry->id);
    });

    test('needs a reason, can not be done twice, and is not open to sales', function () {
        $payment = paymentOn(Preform::factory()->create(), '400.00');

        $this->actingAs(payer())->post(route('payments.void', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs(payer(RoleName::Sales))->post(route('payments.void', $payment), ['reason' => 'x'])->assertForbidden();

        $this->actingAs(payer())->post(route('payments.void', $payment), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->actingAs(payer())->post(route('payments.void', $payment), ['reason' => 'Again'])->assertSessionHasErrors('reason');

        expect($payment->fresh()->void_reason)->toBe('Wrong');
    });

    test('a voided first payment can be entered again', function () {
        $preform = Preform::factory()->create();
        $first = paymentOn($preform, '300.00', PaymentKind::FirstPayment);

        $this->actingAs(payer())->post(route('payments.void', $first), ['reason' => 'Wrong amount']);
        paymentOn($preform, '350.00', PaymentKind::FirstPayment);

        expect($preform->fresh()->remainingAmount())->toBe('650.00');
    });

    test('voiding a refund is refused once the preform was paid again, so it is never paid past its total', function () {
        // Paid in full, cancelled and refunded, restored, paid in full again.
        $preform = Preform::factory()->create();
        paymentOn($preform, '1000.00', PaymentKind::FirstPayment);
        $refund = paymentOn($preform, '1000.00', PaymentKind::Refund);
        paymentOn($preform, '1000.00');

        $this->actingAs(payer())
            ->post(route('payments.void', $refund), ['reason' => 'Refund entered by mistake'])
            ->assertSessionHasErrors(['reason' => __('payments.errors.void_overpays', ['number' => $preform->displayNumber()])]);

        expect($refund->fresh()->isVoided())->toBeFalse()
            ->and($preform->fresh()->remainingAmount())->toBe('0.00');
    });

    test('money that was already refunded can not be voided', function () {
        $preform = Preform::factory()->cancelled()->create();
        $payment = paymentOn($preform, '300.00');
        paymentOn($preform, '300.00', PaymentKind::Refund);

        $this->actingAs(payer())
            ->post(route('payments.void', $payment), ['reason' => 'x'])
            ->assertSessionHasErrors('reason');

        expect($payment->fresh()->isVoided())->toBeFalse();
    });
});

describe('editing a preform while money comes in', function () {
    test('an instalment recorded after the edit was checked still counts against the new total', function () {
        $preform = Preform::factory()->create();
        paymentOn($preform, '200.00', PaymentKind::FirstPayment);

        // The edit lowering the total to $600 was validated with only the
        // first payment; meanwhile accounting records $700.
        $draft = new PreformDraft(
            attributes: [...$preform->only(['customer_id', 'seller_id', 'order_date', 'delivery_date', 'notes']), 'subtotal' => '600.00', 'discount_type' => null, 'discount_value' => null, 'discount_amount' => '0.00', 'total' => '600.00'],
            lines: [],
            firstPayment: '200.00',
            paymentMethod: PaymentMethod::Cash,
        );
        paymentOn($preform, '700.00');

        expect(fn () => DB::transaction(fn () => SavePreform::handle($preform->refreshLocked(), $draft, payer(RoleName::Sales))))
            ->toThrow(ValidationException::class);

        expect($preform->fresh()->total)->toBe('1000.00')
            ->and($preform->fresh()->remainingAmount())->toBe('100.00');
    });
});

describe('money on a cancelled preform', function () {
    test('a refund gives back up to what the cancelled preform holds', function () {
        $preform = Preform::factory()->cancelled()->create();
        paymentOn($preform, '300.00', PaymentKind::FirstPayment);
        $accounting = payer();

        expect($preform->fresh()->heldAmount())->toBe('300.00')
            ->and($preform->fresh()->remainingAmount())->toBe('0.00');

        $this->actingAs($accounting)
            ->post(route('payments.refund', $preform), ['amount' => '300.01', 'method' => 'cash', 'paid_on' => '2026-11-10'])
            ->assertSessionHasErrors('amount');

        $this->actingAs($accounting)
            ->post(route('payments.refund', $preform), ['amount' => '200', 'method' => 'cash', 'paid_on' => '2026-11-10', 'note' => 'Handed back'])
            ->assertSessionHasNoErrors();

        $refund = $preform->payments()->where('kind', PaymentKind::Refund)->sole();

        expect($refund->amount)->toBe('200.00')
            ->and($refund->receipt_number)->not->toBeNull()
            ->and($preform->fresh()->heldAmount())->toBe('100.00');
    });

    test('nothing can be refunded from a preform that is not cancelled, nor by sales', function () {
        $active = Preform::factory()->create();
        paymentOn($active, '300.00');

        $this->actingAs(payer())
            ->post(route('payments.refund', $active), ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-11-10'])
            ->assertSessionHasErrors('amount');

        $this->actingAs(payer(RoleName::Sales))
            ->post(route('payments.refund', $active), ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-11-10'])
            ->assertForbidden();
    });

    test('money moves to another preform of the same customer, logged on both', function () {
        $customer = Customer::factory()->create();
        $cancelled = Preform::factory()->cancelled()->for($customer)->create();
        $target = Preform::factory()->for($customer)->create(['total' => '800.00']);
        paymentOn($cancelled, '300.00', PaymentKind::FirstPayment);

        $this->actingAs(payer())
            ->post(route('payments.transfer', $cancelled), ['target_preform_id' => $target->id, 'amount' => '250', 'paid_on' => '2026-11-10'])
            ->assertSessionHasNoErrors();

        $out = $cancelled->payments()->where('kind', PaymentKind::TransferOut)->sole();
        $in = $target->payments()->where('kind', PaymentKind::TransferIn)->sole();

        expect($out->related_payment_id)->toBe($in->id)
            ->and($in->related_payment_id)->toBe($out->id)
            ->and($in->receipt_number)->toBeNull()
            ->and($cancelled->fresh()->heldAmount())->toBe('50.00')
            ->and($target->fresh()->remainingAmount())->toBe('550.00')
            ->and(ActivityHistory::forPreform($cancelled)->where('subject_id', $out->id)->isNotEmpty())->toBeTrue()
            ->and(ActivityHistory::forPreform($target)->where('subject_id', $in->id)->isNotEmpty())->toBeTrue();
    });

    test('a move needs a live preform of the same customer with enough left to pay', function () {
        $customer = Customer::factory()->create();
        $cancelled = Preform::factory()->cancelled()->for($customer)->create();
        paymentOn($cancelled, '300.00');
        $stranger = Preform::factory()->create();
        $otherCancelled = Preform::factory()->cancelled()->for($customer)->create();
        $almostPaid = Preform::factory()->for($customer)->create(['total' => '100.00']);

        $move = fn (Preform $target, string $amount = '100') => $this->actingAs(payer())
            ->post(route('payments.transfer', $cancelled), ['target_preform_id' => $target->id, 'amount' => $amount, 'paid_on' => '2026-11-10']);

        $move($stranger)->assertSessionHasErrors('target_preform_id');
        $move($otherCancelled)->assertSessionHasErrors('target_preform_id');
        $move($cancelled)->assertSessionHasErrors('target_preform_id');
        $move($almostPaid, '100.01')->assertSessionHasErrors('amount');

        expect(Payment::query()->where('kind', PaymentKind::TransferIn)->count())->toBe(0);
    });

    test('voiding one side of a move voids both, and the money is back on the cancelled preform', function () {
        $customer = Customer::factory()->create();
        $cancelled = Preform::factory()->cancelled()->for($customer)->create();
        $target = Preform::factory()->for($customer)->create();
        paymentOn($cancelled, '300.00');

        $this->actingAs(payer())->post(route('payments.transfer', $cancelled), ['target_preform_id' => $target->id, 'amount' => '300', 'paid_on' => '2026-11-10']);
        $in = $target->payments()->where('kind', PaymentKind::TransferIn)->sole();

        $this->actingAs(payer())->post(route('payments.void', $in), ['reason' => 'Wrong preform'])->assertSessionHasNoErrors();

        expect(Payment::query()->whereNotNull('voided_at')->count())->toBe(2)
            ->and($cancelled->fresh()->heldAmount())->toBe('300.00')
            ->and($target->fresh()->remainingAmount())->toBe('1000.00');
    });
});

describe('collected on delivery', function () {
    test('marking delivered from the preform page records what was collected in the same step', function () {
        $preform = Preform::factory()->create();
        paymentOn($preform, '300.00', PaymentKind::FirstPayment);
        $admin = payer(RoleName::Admin);

        $this->actingAs($admin)
            ->put(route('preforms.status', $preform), ['status' => 'archived', 'collected_amount' => '700', 'collected_method' => 'cash'])
            ->assertSessionHasNoErrors();

        $collected = $preform->payments()->where('kind', PaymentKind::Installment)->sole();

        expect($preform->fresh()->status)->toBe(PreformStatus::Archived)
            ->and($collected->amount)->toBe('700.00')
            ->and($collected->paid_on->toDateString())->toBe('2026-11-10')
            ->and($collected->note)->toBe(__('payments.collected_on_delivery'))
            ->and($preform->fresh()->remainingAmount())->toBe('0.00');
    });

    test('from the delivery schedule too, and nothing is recorded without an amount', function () {
        $preform = Preform::factory()->create(['delivery_date' => '2026-11-10']);
        $other = Preform::factory()->create(['delivery_date' => '2026-11-10']);

        $this->actingAs(payer(RoleName::Admin))
            ->post(route('deliveries.delivered', $preform), ['collected_amount' => '1000', 'collected_method' => 'whish'])
            ->assertSessionHasNoErrors();
        $this->actingAs(payer(RoleName::Admin))
            ->post(route('deliveries.delivered', $other), ['collected_amount' => ''])
            ->assertSessionHasNoErrors();

        expect($preform->fresh()->remainingAmount())->toBe('0.00')
            ->and($other->fresh()->status)->toBe(PreformStatus::Archived)
            ->and($other->payments()->count())->toBe(0);
    });

    test('too much collected keeps the preform as it was', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(payer(RoleName::Admin))
            ->put(route('preforms.status', $preform), ['status' => 'archived', 'collected_amount' => '1000.01', 'collected_method' => 'cash'])
            ->assertSessionHasErrors('collected_amount');

        expect($preform->fresh()->status)->toBe(PreformStatus::Active)
            ->and($preform->payments()->count())->toBe(0);
    });

    test('an amount needs a method', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(payer(RoleName::Admin))
            ->put(route('preforms.status', $preform), ['status' => 'archived', 'collected_amount' => '100'])
            ->assertSessionHasErrors('collected_method');

        expect($preform->fresh()->status)->toBe(PreformStatus::Active);
    });

    test('sales can mark delivered but not record an amount', function () {
        $preform = Preform::factory()->create(['delivery_date' => '2026-11-10']);

        $this->actingAs(payer(RoleName::Sales))
            ->post(route('deliveries.delivered', $preform), ['collected_amount' => '100', 'collected_method' => 'cash'])
            ->assertForbidden();

        expect($preform->fresh()->status)->toBe(PreformStatus::Active);

        $this->actingAs(payer(RoleName::Sales))
            ->post(route('deliveries.delivered', $preform), [])
            ->assertSessionHasNoErrors();

        expect($preform->fresh()->status)->toBe(PreformStatus::Archived);
    });
});
