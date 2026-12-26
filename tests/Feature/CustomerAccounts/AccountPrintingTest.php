<?php

use App\Actions\Payments\TransferPayment;
use App\Enums\PaymentKind;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use App\Support\AmountInWords;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
});

function statementUser(RoleName $role = RoleName::Accounting): User
{
    return User::factory()->withRole($role)->create();
}

describe('customer statement', function () {
    test('prints the account with its ledger and running balance', function () {
        $customer = Customer::factory()->create(['name' => 'Nadine Khoury']);
        $preform = Preform::factory()->for($customer)->create(['total' => '1500.00']);
        Payment::factory()->create(['preform_id' => $preform->id, 'kind' => PaymentKind::FirstPayment, 'amount' => '400.00', 'paid_on' => '2026-11-01']);
        Payment::factory()->create(['preform_id' => $preform->id, 'amount' => '75.00', 'paid_on' => '2026-11-05', 'voided_at' => now(), 'void_reason' => 'Typed twice']);

        $this->actingAs(statementUser())
            ->get(route('print.customer-statement', $customer))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=794">', false)
            ->assertSee('Nadine Khoury')
            ->assertSee(__('print.statement_title'))
            ->assertSee(__('customer_accounts.ledger.preform_created', ['number' => '#'.$preform->number]))
            ->assertSee('$1,500.00')
            ->assertSee('$1,100.00')
            ->assertSee('Typed twice');
    });

    test('comes back as a PDF named after the customer and the day', function () {
        $asked = fakePdfRenderer();
        $preform = Preform::factory()->create();

        $this->actingAs(statementUser())
            ->get(route('print.customer-statement', ['customer' => $preform->customer_id, 'format' => 'pdf', 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=statement-customer-'.$preform->customer_id.'-2026-11-10.pdf');

        expect($asked->url)->toBe(url('print/customer-accounts/'.$preform->customer_id));
    });
});

describe('payment receipt', function () {
    test('an A5 receipt with its number, amount, method and who received it', function () {
        $receiver = User::factory()->create(['name' => 'Maya Saad']);
        $payment = Payment::factory()->create(['amount' => '640.00', 'method' => 'whish', 'received_by' => $receiver->id, 'paid_on' => '2026-11-08']);

        $this->actingAs(statementUser())
            ->get(route('print.payment-receipt', $payment))
            ->assertOk()
            ->assertSee('<meta name="viewport" content="width=559">', false)
            ->assertSee('size: A5 portrait', false)
            ->assertSee(__('print.receipt_title'))
            ->assertSee('$640.00')
            ->assertSee(AmountInWords::dollars('640.00'))
            ->assertSee(__('preforms.methods.whish'))
            ->assertSee('Maya Saad')
            ->assertSee('08/11/2026')
            ->assertDontSee(__('print.receipt_voided'));
    });

    test('a voided payment still prints, marked voided; a refund has its own title', function () {
        $voided = Payment::factory()->create(['voided_at' => now(), 'void_reason' => 'Wrong customer']);
        $refund = Payment::factory()->create(['preform_id' => Preform::factory()->cancelled(), 'kind' => PaymentKind::Refund, 'amount' => '50.00']);

        $this->actingAs(statementUser())->get(route('print.payment-receipt', $voided))
            ->assertSee(__('print.receipt_voided'))
            ->assertSee('Wrong customer');

        $this->actingAs(statementUser())->get(route('print.payment-receipt', $refund))
            ->assertSee(__('print.refund_receipt_title'));
    });

    test('moves between preforms have no receipt', function () {
        $customer = Customer::factory()->create();
        $cancelled = Preform::factory()->cancelled()->for($customer)->create();
        Payment::factory()->create(['preform_id' => $cancelled->id, 'amount' => '100.00']);
        [$out, $in] = TransferPayment::handle($cancelled, Preform::factory()->for($customer)->create(), '100.00', '2026-11-10', null, statementUser());

        $this->actingAs(statementUser())->get(route('print.payment-receipt', $out))->assertNotFound();
        $this->actingAs(statementUser())->get(route('print.payment-receipt', $in))->assertNotFound();
    });

    test('comes back as a PDF named after its number', function () {
        $asked = fakePdfRenderer();
        $payment = Payment::factory()->create();

        $this->actingAs(statementUser())
            ->get(route('print.payment-receipt', ['payment' => $payment, 'format' => 'pdf', 'lang' => 'en']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=receipt-'.$payment->receipt_number.'.pdf');

        expect($asked->url)->toBe(url('print/payments/'.$payment->id.'/receipt').'?lang=en');
    });

    test('sales and the factory can not print receipts or statements', function (RoleName $role) {
        $payment = Payment::factory()->create();

        $this->actingAs(statementUser($role))->get(route('print.payment-receipt', $payment))->assertForbidden();
        $this->actingAs(statementUser($role))->get(route('print.payment-receipt', ['payment' => $payment, 'format' => 'pdf']))->assertForbidden();
        $this->actingAs(statementUser($role))->get(route('print.customer-statement', $payment->customer_id))->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);
});
