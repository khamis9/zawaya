<?php

use App\Enums\PreformStatus;
use App\Enums\ProductionOrderStatus;
use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('cancelling needs a reason', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('preforms.cancellation.store', Preform::factory()->create()), ['reason' => ''])
        ->assertSessionHasErrors('reason');
});

test('cancelling records who and why and is logged', function () {
    $seller = User::factory()->withRole(RoleName::Sales)->create();
    $preform = Preform::factory()->create();

    $this->actingAs($seller)
        ->post(route('preforms.cancellation.store', $preform), ['reason' => 'Moved abroad'])
        ->assertInertiaFlash('toast.message', __('preforms.cancellation.cancelled', ['number' => $preform->displayNumber()]));

    $preform->refresh();
    $entry = Activity::query()->where('event', 'cancelled')->where('subject_type', $preform->getMorphClass())->sole();

    expect($preform->status)->toBe(PreformStatus::Cancelled)
        ->and($preform->cancel_reason)->toBe('Moved abroad')
        ->and($preform->cancelled_by)->toBe($seller->id)
        ->and($preform->cancelled_at)->not->toBeNull()
        ->and($entry->causer_id)->toBe($seller->id)
        ->and($entry->properties['note'])->toBe('Moved abroad');
});

test('only active and pending preforms can be cancelled', function () {
    $preform = Preform::factory()->archived()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('preforms.cancellation.store', $preform), ['reason' => 'Too late'])
        ->assertInertiaFlash('toast.message', __('preforms.cancellation.not_allowed'));

    expect($preform->fresh()->status)->toBe(PreformStatus::Archived);
});

test('cancelling also cancels its production orders', function () {
    $preform = Preform::factory()->create();
    $sent = ProductionOrder::factory()->sent()->for($preform)->create();
    $draft = ProductionOrder::factory()->for($preform)->create();

    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->post(route('preforms.cancellation.store', $preform), ['reason' => 'Moved abroad']);

    expect($sent->fresh()->status())->toBe(ProductionOrderStatus::Cancelled)
        ->and($draft->fresh()->status())->toBe(ProductionOrderStatus::Cancelled);
});

test('payments stay recorded and the page shows what was paid', function () {
    $preform = Preform::factory()->create();
    Payment::factory()->first()->for($preform)->create(['amount' => '300', 'customer_id' => $preform->customer_id]);
    $seller = User::factory()->withRole(RoleName::Sales)->create();

    $this->actingAs($seller)->post(route('preforms.cancellation.store', $preform), ['reason' => 'Moved abroad']);

    expect(Payment::query()->sole()->amount)->toBe('300.00');

    $this->actingAs($seller)->get(route('preforms.show', $preform))
        ->assertInertia(fn (Assert $page) => $page
            ->where('preform.status', 'cancelled')
            ->where('preform.paid', '300.00')
            ->where('preform.cancel_reason', 'Moved abroad'));
});

test('users without the permission cannot cancel', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Accounting)->create())
        ->post(route('preforms.cancellation.store', Preform::factory()->create()), ['reason' => 'No'])
        ->assertForbidden();
});

test('only an administrator can restore a cancelled preform', function () {
    $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
        ->delete(route('preforms.cancellation.destroy', Preform::factory()->cancelled()->create()))
        ->assertForbidden();
});

test('restoring returns the preform to active and its orders to what they were', function () {
    $preform = Preform::factory()->cancelled()->create();
    $sent = ProductionOrder::factory()->sent()->cancelledWithPreform()->for($preform)->create();
    $draft = ProductionOrder::factory()->cancelledWithPreform()->for($preform)->create();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->delete(route('preforms.cancellation.destroy', $preform))
        ->assertInertiaFlash('toast.message', __('preforms.cancellation.restored', ['number' => $preform->displayNumber()]));

    $preform->refresh();

    expect($preform->status)->toBe(PreformStatus::Active)
        ->and($preform->cancel_reason)->toBeNull()
        ->and($sent->fresh()->status())->toBe(ProductionOrderStatus::Sent)
        ->and($draft->fresh()->status())->toBe(ProductionOrderStatus::Draft);
});

test('restoring only applies to cancelled preforms', function () {
    $preform = Preform::factory()->archived()->create();

    $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
        ->delete(route('preforms.cancellation.destroy', $preform))
        ->assertInertiaFlash('toast.message', __('preforms.cancellation.not_cancelled'));

    expect($preform->fresh()->status)->toBe(PreformStatus::Archived);
});
