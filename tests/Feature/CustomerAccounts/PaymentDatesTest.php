<?php

use App\Enums\DisplayStatus;
use App\Enums\PaymentKind;
use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use App\Support\PrintFormat;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-20 10:00:00');
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
});

function beforeOrderError(Preform $preform): string
{
    return __('payments.errors.before_order_date', [
        'number' => $preform->displayNumber(),
        'date' => PrintFormat::date($preform->order_date),
    ]);
}

describe('a payment is never dated before its preform', function () {
    test('an instalment', function (string $date, bool $accepted) {
        $preform = Preform::factory()->create(['order_date' => '2026-11-10']);

        $response = $this->actingAs($this->accounting)->post(route('payments.store'), [
            'preform_id' => $preform->id,
            'amount' => '100',
            'method' => 'cash',
            'paid_on' => $date,
        ]);

        $accepted
            ? $response->assertSessionHasNoErrors()
            : $response->assertSessionHasErrors(['paid_on' => beforeOrderError($preform)]);

        expect(Payment::query()->count())->toBe($accepted ? 1 : 0);
    })->with([
        'the day before' => ['2026-11-09', false],
        'the order date' => ['2026-11-10', true],
    ]);

    test('a refund', function () {
        $preform = Preform::factory()->cancelled()->create(['order_date' => '2026-11-10']);
        Payment::factory()->for($preform)->create(['amount' => '300', 'paid_on' => '2026-11-10']);

        $this->actingAs($this->accounting)
            ->post(route('payments.refund', $preform), ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-11-09'])
            ->assertSessionHasErrors(['paid_on' => beforeOrderError($preform)]);

        expect(Payment::query()->where('kind', PaymentKind::Refund)->exists())->toBeFalse();
    });

    test('a move, against both preforms', function (string $late) {
        $customer = Customer::factory()->create();
        $from = Preform::factory()->cancelled()->create(['customer_id' => $customer->id, 'order_date' => $late === 'source' ? '2026-11-10' : '2026-11-01']);
        $to = Preform::factory()->create(['customer_id' => $customer->id, 'order_date' => $late === 'target' ? '2026-11-10' : '2026-11-01']);
        Payment::factory()->for($from)->create(['amount' => '300', 'paid_on' => '2026-11-10']);

        $this->actingAs($this->accounting)
            ->post(route('payments.transfer', $from), ['target_preform_id' => $to->id, 'amount' => '100', 'paid_on' => '2026-11-05'])
            ->assertSessionHasErrors(['paid_on' => beforeOrderError($late === 'source' ? $from : $to)]);

        expect(Payment::query()->count())->toBe(1);
    })->with(['source', 'target']);

    test('money collected on delivery, which is dated today', function () {
        $preform = Preform::factory()->create(['order_date' => '2026-11-25', 'delivery_date' => '2026-12-01']);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('deliveries.delivered', $preform), ['collected_amount' => '100', 'collected_method' => 'cash'])
            ->assertSessionHasErrors(['collected_amount' => beforeOrderError($preform)]);

        // Neither happens: not the payment, nor the delivery.
        expect($preform->fresh()->status)->toBe(PreformStatus::Active)
            ->and(Payment::query()->exists())->toBeFalse();
    });
});

describe('the order date cannot move past a payment', function () {
    $edit = fn (Preform $preform, string $orderDate): array => [
        'customer_id' => $preform->customer_id,
        'seller_id' => $preform->seller_id,
        'order_date' => $orderDate,
        'delivery_date' => '2026-12-01',
        'lines' => [['type' => 'custom', 'item_name' => 'TV unit', 'quantity' => 1, 'unit_price' => '1000']],
        'first_payment' => '50',
        'payment_method' => 'cash',
    ];

    test('an instalment holds it back', function (string $date, bool $accepted) use ($edit) {
        $preform = Preform::factory()->create(['order_date' => '2026-11-01']);
        Payment::factory()->for($preform)->create(['paid_on' => '2026-11-05']);
        $first = Payment::factory()->first()->for($preform)->create(['amount' => '50', 'paid_on' => '2026-11-01']);

        $response = $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('preforms.update', $preform), $edit($preform, $date));

        $accepted
            ? $response->assertSessionHasNoErrors()
            : $response->assertSessionHasErrors(['order_date' => __('preforms.errors.order_date_after_payment')]);

        expect($preform->fresh()->order_date->toDateString())->toBe($accepted ? $date : '2026-11-01')
            // The first payment is dated with the order.
            ->and($first->fresh()->paid_on->toDateString())->toBe($accepted ? $date : '2026-11-01');
    })->with([
        'onto the payment date' => ['2026-11-05', true],
        'past it' => ['2026-11-06', false],
    ]);

    test('a voided payment does not', function () use ($edit) {
        $preform = Preform::factory()->create(['order_date' => '2026-11-01']);
        Payment::factory()->for($preform)->create(['paid_on' => '2026-11-05', 'voided_at' => now()]);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('preforms.update', $preform), $edit($preform, '2026-11-08'))
            ->assertSessionHasNoErrors();
    });

    test('an older record dated before its order stays editable', function () use ($edit) {
        $preform = Preform::factory()->create(['order_date' => '2026-11-10']);
        Payment::factory()->for($preform)->create(['paid_on' => '2026-11-05']);

        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('preforms.update', $preform), $edit($preform, '2026-11-10'))
            ->assertSessionHasNoErrors();
    });
});

describe('a display item is never sold in the future', function () {
    test('the sale date is today at the latest', function (string $date, bool $accepted) {
        $item = ShowroomDisplayItem::factory()->create(['displayed_on' => '2026-11-01']);

        $response = $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->put(route('showroom-display.status', $item), [
                'status' => 'sold',
                'date' => $date,
                'customer_id' => Customer::factory()->create()->id,
            ]);

        $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('date');

        expect($item->fresh()->status)->toBe($accepted ? DisplayStatus::Sold : DisplayStatus::OnDisplay);
    })->with([
        'today' => ['2026-11-20', true],
        'tomorrow' => ['2026-11-21', false],
    ]);
});
