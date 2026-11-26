<?php

use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\VoidPayment;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->sales = User::factory()->withRole(RoleName::Sales)->create();
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->preform = Preform::factory()->create();

    // $200 first, then through customer accounts: $150 kept and $75 voided.
    $this->actingAs($this->accounting);
    $this->first = Payment::factory()->first()->for($this->preform)->create(['amount' => '200', 'received_by' => $this->accounting->id]);
    $this->installment = RecordPayment::handle($this->preform, '150', PaymentMethod::Whish, '2026-11-05', 'Secret instalment', $this->accounting);
    $voided = RecordPayment::handle($this->preform, '75', PaymentMethod::Cash, '2026-11-06', null, $this->accounting);
    VoidPayment::handle($voided, 'Secret void reason', $this->accounting);
    auth()->logout();
});

test('without customer accounts only the first payment and the totals are sent', function () {
    $response = $this->actingAs($this->sales)->get(route('preforms.show', $this->preform));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('preform.paid', '350.00')
        ->where('preform.remaining', '650.00')
        ->missing('preform.held')
        ->has('payments', 1)
        ->where('payments.0.id', $this->first->id)
        ->where('payments.0.kind', 'first_payment')
        ->where('payments.0.amount', '200.00')
        ->where('payments.0.has_receipt', false)
        ->missing('payments.0.receipt_number'));

    // Nothing of the others anywhere in the page's data.
    $response->assertDontSee('Secret instalment')->assertDontSee('Secret void reason')->assertDontSee('150.00');
});

test('accounting sees every payment with its receipt number', function () {
    $this->actingAs($this->accounting)
        ->get(route('preforms.show', $this->preform))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preform.held', '0.00')
            ->has('payments', 3)
            ->where('payments.0.receipt_number', $this->first->receipt_number)
            ->where('payments.1.receipt_number', $this->installment->receipt_number));
});

test('the activity tab leaves the other payments out', function () {
    $paymentEntries = function (User $viewer): array {
        $entries = [];

        // Full closures: an arrow function would capture $entries by value.
        $this->actingAs($viewer)
            ->get(route('preforms.show', $this->preform))
            ->assertInertia(function (Assert $page) use (&$entries): void {
                $page->loadDeferredProps(function (Assert $reload) use (&$entries): void {
                    $reload->where('activity', function ($activity) use (&$entries): bool {
                        $entries = collect($activity)->where('subject.type', 'payment')->values()->all();

                        return true;
                    });
                });
            });

        return $entries;
    };

    $forSales = collect($paymentEntries($this->sales));
    $forAccounting = collect($paymentEntries($this->accounting));

    expect($forSales->pluck('subject.id')->unique()->values()->all())->toBe([$this->first->id])
        ->and($forSales->pluck('event'))->not->toContain('voided')
        ->and($forAccounting->pluck('subject.id')->unique())->toHaveCount(3)
        ->and($forAccounting->pluck('event'))->toContain('voided');
});

test('a voided first payment disappears too', function () {
    VoidPayment::handle($this->first, 'Wrong preform', $this->accounting);

    $this->actingAs($this->sales)
        ->get(route('preforms.show', $this->preform))
        ->assertInertia(fn (Assert $page) => $page
            ->has('payments', 0)
            ->where('preform.paid', '150.00')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('activity', fn ($entries) => collect($entries)->where('subject.type', 'payment')->isEmpty())));
});

test('the edit form gets the first payment without its receipt number', function () {
    $this->actingAs($this->sales)
        ->get(route('preforms.edit', $this->preform))
        ->assertInertia(fn (Assert $page) => $page
            ->where('first_payment.amount', '200.00')
            ->missing('first_payment.receipt_number')
            ->missing('preform.held'));
});

test('the printed preform shows the first payment and the remaining only', function () {
    $this->actingAs($this->sales)
        ->get(route('print.preform', [$this->preform, 'lang' => 'en']))
        ->assertOk()
        ->assertSee('$200.00')
        ->assertSee('$650.00')
        ->assertDontSee('$150.00')
        ->assertDontSee('$75.00')
        ->assertDontSee('Secret');
});

test('receipts and statements stay closed to them', function () {
    $this->actingAs($this->sales)->get(route('print.payment-receipt', $this->installment))->assertForbidden();
    $this->actingAs($this->sales)->get(route('print.customer-statement', $this->preform->customer_id))->assertForbidden();
});

test('a user page shows a manager without customer accounts the first payment only', function () {
    Role::findByName(RoleName::Sales->value)->givePermissionTo(PermissionName::UsersView->value);

    $this->actingAs($this->sales->fresh())
        ->get(route('admin.users.show', $this->accounting))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('activity', fn ($entries) => collect($entries)->where('subject.type', 'payment')->pluck('subject.id')->unique()->values()->all() === [$this->first->id])));
});
