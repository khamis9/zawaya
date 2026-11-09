<?php

use App\Actions\Preforms\TakePreformNumber;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\PreformStatus;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

/**
 * A custom line: the shortest way to a known price.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customLine(string $price = '1000', array $overrides = []): array
{
    return ['type' => 'custom', 'item_name' => 'Custom TV unit', 'quantity' => 1, 'unit_price' => $price, ...$overrides];
}

/**
 * @param  list<array<string, mixed>>  $lines
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function preformPayload(Customer $customer, User $seller, array $lines, array $overrides = []): array
{
    return [
        'customer_id' => $customer->id,
        'seller_id' => $seller->id,
        'order_date' => '2026-11-01',
        'delivery_date' => '2026-12-01',
        'notes' => null,
        'lines' => $lines,
        ...$overrides,
    ];
}

function salesUser(): User
{
    return User::factory()->withRole(RoleName::Sales)->create();
}

describe('numbering', function () {
    test('preforms are numbered from 1 in order', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();

        foreach ([1, 2, 3] as $expected) {
            $this->actingAs($seller)
                ->post(route('preforms.store'), preformPayload($customer, $seller, [customLine()]))
                ->assertSessionHasNoErrors();

            expect(Preform::query()->latest('id')->value('number'))->toBe($expected);
        }
    });

    test('a save that fails gives its number back', function () {
        try {
            DB::transaction(function () {
                TakePreformNumber::handle();

                throw new RuntimeException('Saving failed');
            });
        } catch (RuntimeException) {
            // The rollback is what is being tested.
        }

        expect(TakePreformNumber::handle())->toBe(1);
    });

    test('the number of a deleted preform is never reused', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();
        $first = Preform::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('preforms.destroy', $first));

        $this->actingAs($seller)->post(route('preforms.store'), preformPayload($customer, $seller, [customLine()]));

        expect(Preform::query()->sole()->number)->toBe(2);
    });
});

describe('money', function () {
    test('the server calculates the totals and ignores any sent by the browser', function () {
        $seller = salesUser();
        $model = FurnitureModel::factory()->withPieces(['Bed', 'Wardrobe'])->create();
        [$bed, $wardrobe] = $model->pieces->all();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [
                customLine('100.50', ['quantity' => 3]),
                [
                    'type' => 'catalog',
                    'furniture_model_id' => $model->id,
                    'sale_unit' => 'pieces',
                    'pieces' => [
                        ['piece_id' => $bed->id, 'quantity' => 2, 'unit_price' => '500'],
                        ['piece_id' => $wardrobe->id, 'quantity' => 1, 'unit_price' => '899.99'],
                    ],
                ],
            ], ['subtotal' => '1', 'total' => '1', 'discount_amount' => '999']))
            ->assertSessionHasNoErrors();

        $preform = Preform::query()->sole();

        expect($preform->subtotal)->toBe('2201.49')
            ->and($preform->discount_amount)->toBe('0.00')
            ->and($preform->total)->toBe('2201.49')
            ->and($preform->lines[0]->line_total)->toBe('301.50')
            ->and($preform->lines[1]->line_total)->toBe('1899.99');
    });

    test('a discount comes off the subtotal', function (string $type, string $value, string $discount, string $total) {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [customLine('333.33')], [
                'discount_type' => $type,
                'discount_value' => $value,
            ]))
            ->assertSessionHasNoErrors();

        $preform = Preform::query()->sole();

        expect($preform->discount_amount)->toBe($discount)
            ->and($preform->total)->toBe($total)
            ->and($preform->discount_type->value)->toBe($type);
    })->with([
        'an amount' => ['amount', '33.33', '33.33', '300.00'],
        'a percentage rounded to the cent' => ['percent', '12.5', '41.67', '291.66'],
        'the whole subtotal' => ['percent', '100', '333.33', '0.00'],
    ]);

    test('a discount above the subtotal is refused', function (string $type, string $value) {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [customLine('100')], [
                'discount_type' => $type,
                'discount_value' => $value,
            ]))
            ->assertSessionHasErrors(['discount_value' => __('preforms.errors.discount_too_large')]);

        expect(Preform::query()->count())->toBe(0);
    })->with([
        'amount' => ['amount', '100.01'],
        'percentage' => ['percent', '100.01'],
    ]);
});

describe('payments', function () {
    test('the first payment is recorded in the payments table', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload($customer, $seller, [customLine('1000')], [
                'first_payment' => '300',
                'payment_method' => 'whish',
            ]))
            ->assertSessionHasNoErrors();

        $preform = Preform::query()->sole();
        $payment = Payment::query()->sole();

        expect($payment->preform_id)->toBe($preform->id)
            ->and($payment->customer_id)->toBe($customer->id)
            ->and($payment->kind)->toBe(PaymentKind::FirstPayment)
            ->and($payment->amount)->toBe('300.00')
            ->and($payment->method)->toBe(PaymentMethod::Whish)
            ->and($payment->paid_on->toDateString())->toBe('2026-11-01')
            ->and($payment->received_by)->toBe($seller->id)
            ->and($preform->remainingAmount())->toBe('700.00');
    });

    test('a first payment of zero records nothing', function () {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [customLine()], ['first_payment' => '0']))
            ->assertSessionHasNoErrors();

        expect(Payment::query()->count())->toBe(0)
            ->and(Preform::query()->sole()->remainingAmount())->toBe('1000.00');
    });

    test('the first payment can reach the total after the discount, not more', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();
        $discounted = ['discount_type' => 'amount', 'discount_value' => '100', 'payment_method' => 'cash'];

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload($customer, $seller, [customLine('1000')], [...$discounted, 'first_payment' => '900.01']))
            ->assertSessionHasErrors(['first_payment' => __('preforms.errors.payment_too_large')]);

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload($customer, $seller, [customLine('1000')], [...$discounted, 'first_payment' => '900']))
            ->assertSessionHasNoErrors();

        expect(Preform::query()->sole()->remainingAmount())->toBe('0.00');
    });

    test('a first payment needs a method', function () {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [customLine()], ['first_payment' => '50']))
            ->assertSessionHasErrors(['payment_method' => __('preforms.errors.payment_method_required')]);
    });

    test('an edit cannot bring the total below other payments', function () {
        $seller = salesUser();
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['amount' => '400', 'customer_id' => $preform->customer_id]);

        $this->actingAs($seller)
            ->put(route('preforms.update', $preform), preformPayload($preform->customer, $preform->seller, [customLine('300')]))
            ->assertSessionHasErrors(['first_payment' => __('preforms.errors.payment_too_large')]);
    });

    test('a first payment taken back stays recorded at zero and is logged', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();
        $this->actingAs($seller)->post(route('preforms.store'), preformPayload($customer, $seller, [customLine()], [
            'first_payment' => '300',
            'payment_method' => 'cash',
        ]));
        $preform = Preform::query()->sole();

        $this->actingAs($seller)
            ->put(route('preforms.update', $preform), preformPayload($customer, $seller, [customLine()], ['first_payment' => null]))
            ->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();
        $log = Activity::query()->where('subject_type', $payment->getMorphClass())->where('event', 'updated')->sole();

        expect($payment->amount)->toBe('0.00')
            ->and($log->attribute_changes->toArray()['old']['amount'])->toBe('300.00')
            ->and($preform->fresh()->remainingAmount())->toBe('1000.00');
    });

    test('payments cannot be deleted', function () {
        $payment = Payment::factory()->create();

        expect(fn () => $payment->delete())->toThrow(LogicException::class);
    });
});

describe('prices and snapshots', function () {
    /**
     * @return array<string, mixed>
     */
    function setLine(FurnitureModel $model, array $overrides = []): array
    {
        return ['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'set', 'quantity' => 1, ...$overrides];
    }

    test('a blank price is filled from the catalog for the customer type', function (callable $customer, ?string $wholesale, string $expected) {
        $seller = salesUser();
        $model = FurnitureModel::factory()->create(['set_retail_price' => '1000', 'set_wholesale_price' => $wholesale]);

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload($customer(), $seller, [setLine($model)]))
            ->assertSessionHasNoErrors();

        expect(Preform::query()->sole()->lines->sole()->unit_price)->toBe($expected);
    })->with([
        'retail' => [fn () => Customer::factory()->retail()->create(), '800', '1000.00'],
        'wholesale' => [fn () => Customer::factory()->wholesale()->create(), '800', '800.00'],
        'wholesale without a wholesale price falls back to retail' => [fn () => Customer::factory()->wholesale()->create(), null, '1000.00'],
    ]);

    test('a piece price is filled for the customer type', function () {
        $seller = salesUser();
        $model = FurnitureModel::factory()->create();
        $piece = FurnitureModelPiece::factory()->for($model)->create(['retail_price' => '500', 'wholesale_price' => '400']);

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->wholesale()->create(), $seller, [
                ['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'pieces', 'pieces' => [['piece_id' => $piece->id, 'quantity' => 2]]],
            ]))
            ->assertSessionHasNoErrors();

        expect(Preform::query()->sole()->total)->toBe('800.00');
    });

    test('a typed price wins over the catalog', function () {
        $seller = salesUser();
        $model = FurnitureModel::factory()->create(['set_retail_price' => '1000']);

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->retail()->create(), $seller, [setLine($model, ['unit_price' => '750'])]));

        expect(Preform::query()->sole()->total)->toBe('750.00');
    });

    test('catalog changes never alter an existing preform, even when it is edited', function () {
        $seller = salesUser();
        $customer = Customer::factory()->retail()->create();
        $model = FurnitureModel::factory()->create(['name' => 'Cedar', 'set_retail_price' => '1000']);
        $piece = FurnitureModelPiece::factory()->for($model)->create(['name' => 'Bed', 'retail_price' => '500']);

        $this->actingAs($seller)->post(route('preforms.store'), preformPayload($customer, $seller, [
            setLine($model),
            ['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'pieces', 'pieces' => [['piece_id' => $piece->id, 'quantity' => 1]]],
        ]));
        $preform = Preform::query()->sole();
        [$setLine, $pieceLine] = $preform->lines->all();

        $model->update(['name' => 'Renamed', 'set_retail_price' => '9000']);
        $piece->update(['name' => 'Renamed bed', 'retail_price' => '7000']);

        $this->actingAs($seller)
            ->put(route('preforms.update', $preform), preformPayload($customer, $seller, [
                setLine($model, ['id' => $setLine->id, 'notes' => 'Changed']),
                ['id' => $pieceLine->id, 'type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'pieces', 'pieces' => [['piece_id' => $piece->id, 'quantity' => 1]]],
            ]))
            ->assertSessionHasNoErrors();

        $lines = $preform->fresh()->lines;

        expect($lines[0]->id)->toBe($setLine->id)
            ->and($lines[0]->item_name)->toBe('Cedar')
            ->and($lines[0]->unit_price)->toBe('1000.00')
            ->and($lines[1]->pieces->sole()->piece_name)->toBe('Bed')
            ->and($lines[1]->pieces->sole()->unit_price)->toBe('500.00');
    });

    test('a custom line needs a name and a price', function () {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [['type' => 'custom', 'quantity' => 1]]))
            ->assertSessionHasErrors(['lines.0.item_name', 'lines.0.unit_price']);
    });

    test('pieces must belong to the chosen model', function () {
        $seller = salesUser();
        $model = FurnitureModel::factory()->create();
        $foreign = FurnitureModelPiece::factory()->create();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [
                ['type' => 'catalog', 'furniture_model_id' => $model->id, 'sale_unit' => 'pieces', 'pieces' => [['piece_id' => $foreign->id, 'quantity' => 1, 'unit_price' => '10']]],
            ]))
            ->assertSessionHasErrors(['lines.0.pieces' => __('preforms.errors.piece_not_in_model')]);
    });
});

describe('header rules', function () {
    test('the delivery date cannot be before the order date', function () {
        $seller = salesUser();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $seller, [customLine()], ['delivery_date' => '2026-10-31']))
            ->assertSessionHasErrors('delivery_date');
    });

    test('the seller must be an active user, unless already the seller', function () {
        $seller = salesUser();
        $inactive = User::factory()->inactive()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($seller)
            ->post(route('preforms.store'), preformPayload($customer, $inactive, [customLine()]))
            ->assertSessionHasErrors('seller_id');

        $preform = Preform::factory()->for($customer)->create(['seller_id' => $inactive->id]);

        $this->actingAs($seller)
            ->put(route('preforms.update', $preform), preformPayload($customer, $inactive, [customLine()]))
            ->assertSessionHasNoErrors();
    });

    test('an edit is one activity entry with the old and new values', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();
        $this->actingAs($seller)->post(route('preforms.store'), preformPayload($customer, $seller, [customLine('1000')]));
        $preform = Preform::query()->sole();
        $line = $preform->lines->sole();

        $this->actingAs($seller)->put(route('preforms.update', $preform), preformPayload($customer, $seller, [
            customLine('900', ['id' => $line->id]),
        ], ['discount_type' => 'amount', 'discount_value' => '50']));

        $entry = Activity::query()->where('subject_id', $preform->id)->where('subject_type', $preform->getMorphClass())->where('event', 'updated')->sole();
        $changes = $entry->attribute_changes->toArray();

        expect($entry->causer_id)->toBe($seller->id)
            ->and($changes['old']['total'])->toBe('1000.00')
            ->and($changes['attributes']['total'])->toBe('850.00')
            ->and($changes['attributes']['discount_amount'])->toBe('50.00')
            ->and($changes['old']['lines'][$line->id]['unit_price'])->toBe('1000.00')
            ->and($changes['attributes']['lines'][$line->id]['unit_price'])->toBe('900.00');
    });

    test('saving without changes logs nothing', function () {
        $seller = salesUser();
        $customer = Customer::factory()->create();
        $this->actingAs($seller)->post(route('preforms.store'), preformPayload($customer, $seller, [customLine('1000')]));
        $preform = Preform::query()->sole();

        $this->actingAs($seller)->put(route('preforms.update', $preform), preformPayload($customer, $seller, [
            customLine('1000', ['id' => $preform->lines->sole()->id]),
        ]));

        expect(Activity::query()->where('event', 'updated')->where('subject_type', $preform->getMorphClass())->count())->toBe(0);
    });
});

describe('status flow', function () {
    test('allowed status changes are applied and logged with the note', function (callable $factory, string $target) {
        $user = salesUser();
        $preform = $factory();

        $this->actingAs($user)
            ->put(route('preforms.status', $preform), ['status' => $target, 'note' => 'Called the customer'])
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('event', 'status_changed')->sole();

        expect($preform->fresh()->status->value)->toBe($target)
            ->and($entry->causer_id)->toBe($user->id)
            ->and($entry->properties['note'])->toBe('Called the customer');
    })->with([
        'active to pending' => [fn () => Preform::factory()->create(), 'pending'],
        'active to archived' => [fn () => Preform::factory()->create(), 'archived'],
        'pending to active' => [fn () => Preform::factory()->pending()->create(), 'active'],
        'pending to archived' => [fn () => Preform::factory()->pending()->create(), 'archived'],
        'reopening an archived preform' => [fn () => Preform::factory()->archived()->create(), 'active'],
    ]);

    test('other status changes are refused', function (callable $factory, string $target) {
        $preform = $factory();
        $before = $preform->status;

        $this->actingAs(salesUser())
            ->put(route('preforms.status', $preform), ['status' => $target])
            ->assertInertiaFlash('toast.message', __('preforms.errors.invalid_status_change'));

        expect($preform->fresh()->status)->toBe($before);
    })->with([
        'archived to pending' => [fn () => Preform::factory()->archived()->create(), 'pending'],
        'cancelled to active' => [fn () => Preform::factory()->cancelled()->create(), 'active'],
    ]);

    test('the status route cannot cancel', function () {
        $this->actingAs(salesUser())
            ->put(route('preforms.status', Preform::factory()->create()), ['status' => 'cancelled'])
            ->assertSessionHasErrors('status');
    });

    test('archived and cancelled preforms are read-only', function (callable $factory) {
        $seller = salesUser();
        $preform = $factory();

        $this->actingAs($seller)
            ->put(route('preforms.update', $preform), preformPayload($preform->customer, $preform->seller, [customLine('50')]))
            ->assertRedirect(route('preforms.show', $preform))
            ->assertInertiaFlash('toast.message', __('preforms.errors.read_only'));

        $this->actingAs($seller)
            ->get(route('preforms.edit', $preform))
            ->assertRedirect(route('preforms.show', $preform));

        expect($preform->fresh()->total)->toBe('1000.00');
    })->with([
        'archived' => [fn () => Preform::factory()->archived()->create()],
        'cancelled' => [fn () => Preform::factory()->cancelled()->create()],
    ]);

    test('pending preforms stay editable', function () {
        $preform = Preform::factory()->pending()->create();

        $this->actingAs(salesUser())
            ->put(route('preforms.update', $preform), preformPayload($preform->customer, $preform->seller, [customLine('50')]))
            ->assertSessionHasNoErrors();

        expect($preform->fresh()->total)->toBe('50.00');
    });
});

describe('the list', function () {
    test('it opens on active preforms and tabs switch the status', function () {
        Preform::factory()->create();
        $pending = Preform::factory()->pending()->create();
        $user = salesUser();

        $this->actingAs($user)->get(route('preforms.index'))
            ->assertInertia(fn (Assert $page) => $page->component('preforms/index')->has('preforms.data', 1));

        $this->actingAs($user)->get(route('preforms.index', ['filter' => ['status' => 'pending']]))
            ->assertInertia(fn (Assert $page) => $page->has('preforms.data', 1)->where('preforms.data.0.id', $pending->id));
    });

    test('it searches by number, customer name and phone', function (callable $term) {
        $customer = Customer::factory()->create(['name' => 'Rami Haddad', 'phone' => '03123456']);
        $match = Preform::factory()->for($customer)->create();
        Preform::factory()->create();

        $this->actingAs(salesUser())
            ->get(route('preforms.index', ['search' => $term($match)]))
            ->assertInertia(fn (Assert $page) => $page->has('preforms.data', 1)->where('preforms.data.0.id', $match->id));
    })->with([
        'number with hash' => [fn (Preform $preform) => '#'.$preform->number],
        'name' => [fn () => 'haddad'],
        'phone' => [fn () => '03 123 456'],
    ]);

    test('it filters by delivery date range and ignores a malformed date', function () {
        Preform::factory()->create(['delivery_date' => '2026-12-01']);
        $late = Preform::factory()->create(['delivery_date' => '2027-02-01']);
        $user = salesUser();

        $this->actingAs($user)->get(route('preforms.index', ['filter' => ['delivery_from' => '2027-01-01']]))
            ->assertInertia(fn (Assert $page) => $page->has('preforms.data', 1)->where('preforms.data.0.id', $late->id));

        $this->actingAs($user)->get(route('preforms.index', ['filter' => ['delivery_from' => 'not-a-date']]))
            ->assertInertia(fn (Assert $page) => $page->has('preforms.data', 2));
    });

    test('remaining and paid are worked out from the payments', function () {
        $preform = Preform::factory()->create();
        Payment::factory()->first()->for($preform)->create(['amount' => '250.50', 'customer_id' => $preform->customer_id]);

        $this->actingAs(salesUser())->get(route('preforms.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('preforms.data.0.paid', '250.50')
                ->where('preforms.data.0.remaining', '749.50'));
    });
});

describe('permissions', function () {
    test('roles get the agreed default permissions', function (RoleName $role, array $allowed, array $denied) {
        $user = User::factory()->withRole($role)->create();

        foreach ($allowed as $permission) {
            expect($user->can($permission->value))->toBeTrue("{$role->value} should have {$permission->value}");
        }

        foreach ($denied as $permission) {
            expect($user->can($permission->value))->toBeFalse("{$role->value} should not have {$permission->value}");
        }
    })->with([
        'sales' => [
            RoleName::Sales,
            [PermissionName::PreformsView, PermissionName::PreformsCreate, PermissionName::PreformsUpdate, PermissionName::PreformsCancel, PermissionName::ProductionOrdersView, PermissionName::ProductionOrdersCreate, PermissionName::ProductionOrdersUpdate, PermissionName::ProductionOrdersSend],
            [PermissionName::PreformsDelete, PermissionName::ProductionOrdersDelete],
        ],
        'accounting' => [
            RoleName::Accounting,
            [PermissionName::PreformsView],
            [PermissionName::PreformsCreate, PermissionName::PreformsUpdate, PermissionName::PreformsCancel, PermissionName::PreformsDelete, PermissionName::ProductionOrdersView, PermissionName::ProductionOrdersSend],
        ],
        'factory' => [
            RoleName::Factory,
            [PermissionName::ProductionOrdersView],
            [PermissionName::PreformsView, PermissionName::PreformsCancel, PermissionName::ProductionOrdersCreate, PermissionName::ProductionOrdersUpdate, PermissionName::ProductionOrdersSend, PermissionName::ProductionOrdersDelete],
        ],
    ]);

    test('routes enforce the permissions', function (RoleName $role, string $method, string $route) {
        $preform = Preform::factory()->create();

        $this->actingAs(User::factory()->withRole($role)->create())
            ->{$method}(route($route, $preform))
            ->assertForbidden();
    })->with([
        'accounting cannot open the form' => [RoleName::Accounting, 'get', 'preforms.edit'],
        'accounting cannot change a status' => [RoleName::Accounting, 'put', 'preforms.status'],
        'sales cannot delete' => [RoleName::Sales, 'delete', 'preforms.destroy'],
        'factory cannot see a preform' => [RoleName::Factory, 'get', 'preforms.show'],
    ]);

    test('seeding adds the new permissions without undoing matrix edits', function () {
        $sales = Role::findByName(RoleName::Sales->value);
        $sales->revokePermissionTo(PermissionName::CustomersUpdate->value);
        Permission::findByName(PermissionName::PreformsCancel->value)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolesAndPermissionsSeeder::class);

        $sales = Role::findByName(RoleName::Sales->value)->fresh();

        expect($sales->hasPermissionTo(PermissionName::PreformsCancel->value))->toBeTrue()
            ->and($sales->hasPermissionTo(PermissionName::CustomersUpdate->value))->toBeFalse();
    });
});

describe('deleting', function () {
    test('a preform with payments has to be cancelled instead', function () {
        $preform = Preform::factory()->create();
        Payment::factory()->for($preform)->create(['customer_id' => $preform->customer_id]);

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->delete(route('preforms.destroy', $preform))
            ->assertInertiaFlash('toast.message', __('preforms.errors.cannot_delete'));

        expect($preform->fresh()->trashed())->toBeFalse();
    });

    test('a deleted preform can be restored and hides from others meanwhile', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $preform = Preform::factory()->create();

        $this->actingAs($admin)->delete(route('preforms.destroy', $preform))->assertRedirect(route('preforms.index'));

        expect(Preform::query()->find($preform->id))->toBeNull();

        $this->actingAs(salesUser())->get(route('preforms.show', $preform))->assertNotFound();

        $this->actingAs($admin)->put(route('preforms.restore', $preform));

        expect($preform->fresh()->trashed())->toBeFalse()
            ->and($preform->fresh()->status)->toBe(PreformStatus::Active);
    });
});

describe('linked data', function () {
    test('a customer with preforms cannot be deleted permanently', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $preform = Preform::factory()->create();
        $preform->customer->delete();

        $this->actingAs($admin)
            ->delete(route('customers.force-delete', $preform->customer_id))
            ->assertInertiaFlash('toast.message', __('customers.errors.has_linked_data'));

        expect(Customer::withTrashed()->find($preform->customer_id))->not->toBeNull();
    });

    test('a model used on a preform line cannot be deleted permanently', function () {
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        $model = FurnitureModel::factory()->create();
        $preform = Preform::factory()->create();
        $preform->lines()->create(['furniture_model_id' => $model->id, 'item_name' => $model->name, 'line_total' => '1000']);
        $model->delete();

        $this->actingAs($admin)
            ->delete(route('models.force-delete', $model))
            ->assertInertiaFlash('toast.message', __('models.errors.has_linked_data'));

        expect(FurnitureModel::withTrashed()->find($model->id))->not->toBeNull();
    });

    test('a user who created or sold preforms has linked data', function (string $column) {
        $user = User::factory()->create();

        Preform::factory()->create([$column => $user->id]);

        expect($user->hasLinkedData())->toBeTrue();
    })->with(['created_by', 'seller_id']);

    test('a user who received a payment has linked data', function () {
        $user = User::factory()->create();

        Payment::factory()->create(['received_by' => $user->id]);

        expect($user->hasLinkedData())->toBeTrue();
    });
});

test('the dashboard counts open and pending preforms for those who may see them', function () {
    Preform::factory()->count(2)->create();
    Preform::factory()->pending()->create();
    Preform::factory()->archived()->create();

    $this->actingAs(salesUser())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.open_preforms', 2)
            ->where('stats.pending_preforms', 1));

    $this->actingAs(User::factory()->withRole(RoleName::Factory)->create())->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->missing('stats.open_preforms'));
});

test('the customer page lists their preforms', function () {
    $preform = Preform::factory()->create();

    $this->actingAs(salesUser())
        ->get(route('customers.show', $preform->customer))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('preforms')
            ->loadDeferredProps('default', fn (Assert $reload) => $reload->where('preforms.0.number', $preform->number)));
});

describe('seller list', function () {
    test('the form offers only active users who may write preforms', function () {
        $sales = salesUser();
        $admin = User::factory()->withRole(RoleName::Admin)->create();
        User::factory()->withRole(RoleName::Accounting)->create(['name' => 'Accountant']);
        User::factory()->withRole(RoleName::Factory)->create(['name' => 'Factory worker']);
        User::factory()->withRole(RoleName::Sales)->inactive()->create(['name' => 'Gone']);

        $this->actingAs($sales)->get(route('preforms.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('sellers', fn ($sellers) => collect($sellers)->pluck('id')->sort()->values()->all() === collect([$sales->id, $admin->id])->sort()->values()->all()));
    });

    test('someone without the permission cannot be chosen as seller', function (RoleName $role) {
        $sales = salesUser();
        $other = User::factory()->withRole($role)->create();

        $this->actingAs($sales)
            ->post(route('preforms.store'), preformPayload(Customer::factory()->create(), $other, [customLine()]))
            ->assertSessionHasErrors('seller_id');

        expect(Preform::query()->count())->toBe(0);
    })->with([RoleName::Accounting, RoleName::Factory]);

    test('an existing seller who lost the permission stays on the preform', function () {
        $sales = salesUser();
        $former = User::factory()->withRole(RoleName::Accounting)->create();
        $preform = Preform::factory()->create(['seller_id' => $former->id]);

        $this->actingAs($sales)->get(route('preforms.edit', $preform))
            ->assertInertia(fn (Assert $page) => $page->where('sellers', fn ($sellers) => collect($sellers)->pluck('id')->contains($former->id)));

        $this->actingAs($sales)
            ->put(route('preforms.update', $preform), preformPayload($preform->customer, $former, [customLine()]))
            ->assertSessionHasNoErrors();
    });
});
