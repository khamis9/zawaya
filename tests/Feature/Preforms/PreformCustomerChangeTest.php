<?php

use App\Actions\Preforms\PreparePreform;
use App\Actions\Preforms\SavePreform;
use App\Enums\PaymentKind;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ShowroomDisplayItem;
use App\Models\SupplierOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seller = User::factory()->withRole(RoleName::Sales)->create();
    $this->from = Customer::factory()->create(['name' => 'Rami Haddad']);
    $this->to = Customer::factory()->create(['name' => 'Maya Khoury']);
    $this->preform = Preform::factory()->create(['customer_id' => $this->from->id, 'seller_id' => $this->seller->id]);
});

/**
 * The preform form's data, with one $1,000 line.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function movePayload(Preform $preform, Customer $customer, array $overrides = []): array
{
    return [
        'customer_id' => $customer->id,
        'seller_id' => $preform->seller_id,
        'order_date' => $preform->order_date->toDateString(),
        'delivery_date' => $preform->delivery_date->toDateString(),
        'lines' => [['type' => 'custom', 'item_name' => 'TV unit', 'quantity' => 1, 'unit_price' => '1000']],
        ...$overrides,
    ];
}

/**
 * Everything that follows a preform to its customer.
 *
 * @return array{first: Payment, voided: Payment, order: SupplierOrder, maintenance: MaintenanceRequest, item: ShowroomDisplayItem}
 */
function recordsOf(Preform $preform): array
{
    $customer = $preform->customer_id;
    $order = SupplierOrder::factory()->create(['preform_id' => $preform->id, 'customer_id' => $customer]);
    $order->delete();

    return [
        'first' => Payment::factory()->first()->for($preform)->create(['amount' => '200']),
        'voided' => Payment::factory()->for($preform)->create(['voided_at' => now(), 'void_reason' => 'Twice']),
        // Deleted and archived records move too.
        'order' => $order,
        'maintenance' => MaintenanceRequest::factory()->create(['preform_id' => $preform->id, 'customer_id' => $customer]),
        'item' => ShowroomDisplayItem::factory()->sold()->create(['sold_preform_id' => $preform->id, 'sold_customer_id' => $customer]),
    ];
}

test('changing the customer moves everything recorded for the preform', function () {
    $records = recordsOf($this->preform);
    // The same customer's records that aren't this preform's stay.
    $otherRequest = MaintenanceRequest::factory()->create(['customer_id' => $this->from->id]);
    $otherSale = ShowroomDisplayItem::factory()->sold()->create(['sold_customer_id' => $this->from->id]);

    $this->actingAs($this->seller)
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->to, ['first_payment' => '200', 'payment_method' => 'cash']))
        ->assertSessionHasNoErrors();

    expect($this->preform->fresh()->customer_id)->toBe($this->to->id)
        ->and($records['first']->fresh()->customer_id)->toBe($this->to->id)
        ->and($records['voided']->fresh()->customer_id)->toBe($this->to->id)
        ->and(SupplierOrder::withTrashed()->find($records['order']->id)->customer_id)->toBe($this->to->id)
        ->and($records['maintenance']->fresh()->customer_id)->toBe($this->to->id)
        ->and($records['item']->fresh()->sold_customer_id)->toBe($this->to->id)
        ->and($otherRequest->fresh()->customer_id)->toBe($this->from->id)
        ->and($otherSale->fresh()->sold_customer_id)->toBe($this->from->id);
});

test('the move is logged on the preform and on both customers', function () {
    $this->actingAs($this->seller)
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->to));

    $entry = fn (string $event) => Activity::query()->where('event', $event)->sole();

    expect($entry('customer_changed')->subject->is($this->preform))->toBeTrue()
        ->and($entry('customer_changed')->causer_id)->toBe($this->seller->id)
        ->and($entry('customer_changed')->properties->only(['from', 'to'])->all())->toBe(['from' => 'Rami Haddad', 'to' => 'Maya Khoury'])
        ->and($entry('preform_moved_out')->subject->is($this->from))->toBeTrue()
        ->and($entry('preform_moved_out')->properties['preform'])->toBe($this->preform->displayNumber())
        ->and($entry('preform_moved_in')->subject->is($this->to))->toBeTrue();

    $this->actingAs($this->seller)->get(route('customers.show', $this->to))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('activity.0.event', 'preform_moved_in')
            ->where('activity.0.properties.from', 'Rami Haddad')
            ->where('activity.0.properties.preform', $this->preform->displayNumber())));
});

test('saving with the same customer moves and logs nothing', function () {
    $this->actingAs($this->seller)
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->from));

    expect(Activity::query()->whereIn('event', ['customer_changed', 'preform_moved_out', 'preform_moved_in'])->exists())->toBeFalse();
});

test('a preform with a transfer keeps its customer', function (PaymentKind $kind, bool $voided, string $locale) {
    $records = recordsOf($this->preform);
    Payment::factory()->for($this->preform)->create([
        'kind' => $kind,
        'method' => null,
        'amount' => '50',
        'voided_at' => $voided ? now() : null,
    ]);
    $this->seller->update(['locale' => $locale]);

    $this->actingAs($this->seller->fresh())
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->to, ['first_payment' => '200', 'payment_method' => 'cash']))
        ->assertSessionHasErrors(['customer_id' => __('preforms.errors.customer_has_transfers', [], $locale)]);

    expect($this->preform->fresh()->customer_id)->toBe($this->from->id)
        ->and($records['maintenance']->fresh()->customer_id)->toBe($this->from->id)
        ->and($records['first']->fresh()->customer_id)->toBe($this->from->id);
})->with([
    'money moved in' => [PaymentKind::TransferIn, false, 'en'],
    'money moved out, in Arabic' => [PaymentKind::TransferOut, false, 'ar'],
    'a voided move' => [PaymentKind::TransferIn, true, 'en'],
]);

test('a preform with a transfer can still be edited for the same customer', function () {
    Payment::factory()->for($this->preform)->create(['kind' => PaymentKind::TransferIn, 'method' => null, 'amount' => '50']);

    $this->actingAs($this->seller)
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->from, ['notes' => 'Call first']))
        ->assertSessionHasNoErrors();

    expect($this->preform->fresh()->notes)->toBe('Call first');
});

test('a transfer recorded after validation still stops the change, and nothing is saved', function () {
    $request = $this->actingAs($this->seller);
    $draft = null;
    $request->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->from));
    $draft = PreparePreform::handle(movePayload($this->preform, $this->to, ['notes' => 'Moved']), $this->to, $this->preform->fresh())['draft'];
    Payment::factory()->for($this->preform)->create(['kind' => PaymentKind::TransferIn, 'method' => null, 'amount' => '50']);

    expect(fn () => SavePreform::handle($this->preform->fresh(), $draft, $this->seller))->toThrow(ValidationException::class)
        ->and($this->preform->fresh()->customer_id)->toBe($this->from->id)
        ->and($this->preform->fresh()->notes)->toBeNull();
});

test('a maintenance request cannot name a preform that moved to someone else', function () {
    $this->actingAs($this->seller)
        ->put(route('preforms.update', $this->preform), movePayload($this->preform, $this->to));

    $this->actingAs($this->seller)
        ->post(route('maintenance.store'), [
            'customer_id' => $this->from->id,
            'preform_id' => $this->preform->id,
            'requested_on' => '2026-11-05',
            'details' => 'Loose leg',
        ])
        ->assertSessionHasErrors('preform_id');
});
