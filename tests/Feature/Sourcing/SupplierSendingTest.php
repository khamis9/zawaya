<?php

use App\Actions\SupplierOrders\SaveSupplierOrder;
use App\Enums\Locale;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-11-10 09:00:00');
    SystemSetting::current()->update(['default_print_language' => Locale::En]);
    $this->accounting = User::factory()->withRole(RoleName::Accounting)->create();
    $this->customer = Customer::factory()->create(['name' => 'Walid Secretson', 'phone' => '71999888', 'address' => 'Hidden Street 7']);
    $this->preform = Preform::factory()->create(['customer_id' => $this->customer->id, 'number' => 4711]);
    $this->preformLine = $this->preform->lines()->create([
        'item_name' => 'Marble table',
        'quantity' => 1,
        'unit_price' => '900',
        'line_total' => '900',
        'notes' => 'White Carrara',
        'remarks' => 'INTERNAL discount promised',
    ]);
});

function sendingOrder(object $test, string $phone = '03123456'): SupplierOrder
{
    $supplier = Supplier::factory()->create(['name' => 'Zahle Marble', 'phone' => $phone]);

    return SaveSupplierOrder::handle(null, [
        'supplier_id' => $supplier->id,
        'customer_id' => null,
        'preform_id' => $test->preform->id,
        'ordered_on' => '2026-11-09',
        'expected_on' => '2026-11-20',
        'voucher_number' => 'VOUCHER-SECRET',
        'notes' => 'Office note about the price',
    ], [[
        'id' => null,
        'preform_line_id' => $test->preformLine->id,
        'description' => 'Marble tabletop',
        'details' => 'White Carrara',
        'quantity' => 2,
        'unit_price' => '321.00',
    ]], $test->accounting);
}

/** What must never reach the supplier. */
const NEVER_SENT = ['Walid', 'Secretson', '71 999 888', '71999888', 'Hidden Street', '4711', 'INTERNAL', 'VOUCHER-SECRET', 'Office note'];

describe('WhatsApp', function () {
    test('the link goes to the supplier\'s number with the items, and nothing about the customer or prices', function (string $stored, string $number) {
        $order = sendingOrder($this, $stored);

        $this->actingAs($this->accounting)
            ->get(route('supplier-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('whatsapp_url', function (string $url) use ($order, $number) {
                expect($url)->toStartWith('https://wa.me/'.$number.'?text=');
                $text = rawurldecode(Str::after($url, '?text='));

                expect($text)->toContain('Zahle Marble', $order->displayNumber(), '2 × Marble tabletop', 'White Carrara', '20/11/2026', 'The PDF is attached.')
                    ->not->toContain('321', '642', '$');

                foreach (NEVER_SENT as $secret) {
                    expect($text)->not->toContain($secret);
                }

                return true;
            }));
    })->with([
        'Lebanese' => ['03123456', '9613123456'],
        'foreign' => ['+971501234567', '971501234567'],
    ]);

    test('there is no link when the phone is blank', function () {
        // The column is required, so "no phone" can only be an empty value.
        $order = sendingOrder($this, '');

        $this->actingAs($this->accounting)
            ->get(route('supplier-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page->where('whatsapp_url', null));
    });

    test('opening the order or the PDF stamps nothing', function () {
        fakePdfRenderer();
        $order = sendingOrder($this);

        $this->actingAs($this->accounting)->get(route('supplier-orders.show', $order))->assertOk();
        $this->actingAs($this->accounting)->get(route('print.supplier-order', [$order, 'format' => 'pdf']))->assertOk();

        expect($order->fresh()->sent_at)->toBeNull();
    });
});

describe('the supplier\'s PDF', function () {
    test('it has the items and details, no customer and no prices', function () {
        $order = sendingOrder($this);

        $response = $this->actingAs($this->accounting)
            ->get(route('print.supplier-order', [$order, 'lang' => 'en']))
            ->assertOk()
            ->assertSee(['Zahle Marble', 'Marble tabletop', 'White Carrara', '20/11/2026'])
            ->assertDontSee(['321.00', '642.00']);

        foreach (NEVER_SENT as $secret) {
            // The number as the preform shows it; the digits alone can occur in asset names.
            $response->assertDontSee($secret === '4711' ? '#4711' : $secret);
        }
    });

    test('every photo of a line gets its own page after the table', function () {
        $order = sendingOrder($this);
        $line = $order->lines()->firstOrFail();

        foreach (range(1, 3) as $number) {
            $line->addMedia(UploadedFile::fake()->image("photo-{$number}.jpg"))->toMediaCollection('images');
        }

        $response = $this->actingAs($this->accounting)
            ->get(route('print.supplier-order', [$order, 'lang' => 'en']))
            ->assertOk();

        expect(substr_count($response->getContent(), 'class="supplier-photo"'))->toBe(3);
        expect(substr_count($response->getContent(), 'class="supplier-photo-page"'))->toBe(3);
        expect(strpos($response->getContent(), '</table>'))->toBeLessThan(strpos($response->getContent(), 'supplier-photo-page"'));
        expect(substr($response->getContent(), 0, strpos($response->getContent(), '</table>')))->not->toContain('<img class="supplier-photo"');
        $response->assertSee('Photo 2 of 3');
    });

    test('prices appear only when asked for', function () {
        $order = sendingOrder($this);

        $this->actingAs($this->accounting)
            ->get(route('print.supplier-order', [$order, 'lang' => 'en', 'prices' => '1']))
            ->assertOk()
            ->assertSee(['$321.00', '$642.00'])
            ->assertDontSee(['Walid', 'Hidden Street']);
    });

    test('it downloads under the order\'s number', function () {
        fakePdfRenderer();
        $order = sendingOrder($this);

        $this->actingAs($this->accounting)
            ->get(route('print.supplier-order', [$order, 'format' => 'pdf', 'download' => 1]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=supplier-order-'.$order->id.'.pdf');
    });

    test('it needs supplier_orders.view', function (RoleName $role) {
        $order = sendingOrder($this);

        $this->actingAs(User::factory()->withRole($role)->create())
            ->get(route('print.supplier-order', $order))
            ->assertForbidden();
    })->with([RoleName::Sales, RoleName::Factory]);
});
