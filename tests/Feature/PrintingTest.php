<?php

use App\Enums\LivingRoomSize;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\ProductCategory;
use App\Enums\ProductionOrderType;
use App\Enums\RoleName;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\User;
use App\Support\PdfRenderer;
use App\Support\ProductionOrderSheets;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function printUser(RoleName $role): User
{
    return User::factory()->withRole($role)->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function livingRoomOrder(array $attributes = []): ProductionOrder
{
    return ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::LivingRoom, ...$attributes]);
}

function preformWithPriceLine(): Preform
{
    $preform = Preform::factory()->create(['total' => '4321.00', 'subtotal' => '4321.00']);
    $preform->lines()->create([
        'item_name' => 'Milano sofa',
        'sale_unit' => SaleUnit::Set,
        'quantity' => 2,
        'color' => 'Sage',
        'notes' => 'Soft cushions',
        'unit_price' => '2160.50',
        'line_total' => '4321.00',
    ]);

    return $preform;
}

function sheetCount(TestResponse $response): int
{
    return substr_count((string) $response->getContent(), 'data-sheet');
}

describe('who can print', function () {
    test('sales prints a preform with its money', function () {
        $preform = preformWithPriceLine();
        $preform->payments()->create([
            'customer_id' => $preform->customer_id,
            'kind' => PaymentKind::FirstPayment,
            'amount' => '1000.00',
            'method' => PaymentMethod::Whish,
            'paid_on' => '2026-11-01',
        ]);

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', $preform))
            ->assertOk()
            ->assertSee('Milano sofa')
            ->assertSee('$4,321.00')
            ->assertSee('$1,000.00')
            ->assertSee('$3,321.00')
            ->assertSee('01/11/2026');
    });

    test('the factory cannot print preforms', function (string $route) {
        $preform = preformWithPriceLine();
        ProductionOrder::factory()->sent()->for($preform)->create();

        $this->actingAs(printUser(RoleName::Factory))
            ->get(route($route, $preform))
            ->assertForbidden();
    })->with(['print.preform', 'print.preform-orders', 'print.preform-with-orders']);

    test('printing orders from a preform needs access to orders too', function () {
        $preform = preformWithPriceLine();
        ProductionOrder::factory()->sent()->for($preform)->create();
        $accounting = printUser(RoleName::Accounting);

        $this->actingAs($accounting)->get(route('print.preform', $preform))->assertOk();
        $this->actingAs($accounting)->get(route('print.preform-orders', $preform))->assertForbidden();
    });

    test('the factory prints a sent order without any price or phone', function () {
        $preform = preformWithPriceLine();
        $order = livingRoomOrder(['preform_id' => $preform->id, 'model_name' => 'Milano']);

        $this->actingAs(printUser(RoleName::Factory))
            ->get(route('print.production-order', $order))
            ->assertOk()
            ->assertSee('Milano')
            ->assertSee($preform->customer->name)
            ->assertDontSee('$4,321.00')
            ->assertDontSee('2160.50')
            ->assertDontSee('$', false)
            ->assertDontSee($preform->customer->phone);
    });

    test('the factory cannot print a draft, alone or in a batch', function () {
        $draft = ProductionOrder::factory()->create();
        $sent = ProductionOrder::factory()->sent()->create();
        $factory = printUser(RoleName::Factory);

        $this->actingAs($factory)->get(route('print.production-order', $draft))->assertNotFound();
        $this->actingAs($factory)->get(route('print.production-orders', ['ids' => [$draft->id]]))->assertNotFound();

        $batch = $this->actingAs($factory)->get(route('print.production-orders', ['ids' => [$draft->id, $sent->id]]));

        $batch->assertOk()->assertSee($sent->model_name)->assertDontSee($draft->model_name);
    });

    test('nobody prints an order whose preform was deleted', function () {
        $order = ProductionOrder::factory()->sent()->create();
        $order->preform?->delete();

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.production-order', $order))
            ->assertNotFound();
    });

    test('the price list needs the showroom display permission', function () {
        $this->actingAs(printUser(RoleName::Factory))
            ->get(route('print.showroom-price-list'))
            ->assertForbidden();
    });
});

describe('language', function () {
    test('prints are in Arabic and right to left by default, whatever the screen language', function () {
        $sales = printUser(RoleName::Sales);

        $this->actingAs($sales)
            ->get(route('print.preform', preformWithPriceLine()))
            ->assertSee('dir="rtl"', false)
            ->assertSee('مجموع الاسعار')
            ->assertDontSee('Customer signature');

        expect($sales->fresh()->locale->value)->toBe('en');
    });

    test('a print can be in English', function () {
        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', [preformWithPriceLine(), 'lang' => 'en']))
            ->assertSee('dir="ltr"', false)
            ->assertSee('Customer signature')
            ->assertDontSee('مجموع الاسعار');
    });
});

describe('marks', function () {
    test('a cancelled preform is marked, with the reason', function () {
        $preform = Preform::factory()->cancelled()->create();

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', [$preform, 'lang' => 'en']))
            ->assertSee(__('print.cancelled_preform', [], 'en'))
            ->assertSee('Customer changed their mind');
    });

    test('an order carries its cancelled mark and updated mark', function () {
        $sales = printUser(RoleName::Sales);
        $cancelled = ProductionOrder::factory()->sent()->create(['cancelled_at' => now(), 'cancel_reason' => 'Line removed']);
        $updated = ProductionOrder::factory()->sent()->create(['updated_after_sending_at' => '2026-11-05 10:00:00']);
        $original = ProductionOrder::factory()->sent()->create();

        $this->actingAs($sales)->get(route('print.production-order', [$cancelled, 'lang' => 'en']))
            ->assertSee(__('print.cancelled_order', [], 'en'))
            ->assertSee('Line removed');

        $this->actingAs($sales)->get(route('print.production-order', [$updated, 'lang' => 'en']))
            ->assertSee(__('production_orders.updated_after_sending', [], 'en'))
            ->assertSee('05/11/2026');

        $this->actingAs($sales)->get(route('print.production-order', [$original, 'lang' => 'en']))
            ->assertDontSee(__('print.cancelled_order', [], 'en'))
            ->assertDontSee(__('production_orders.updated_after_sending', [], 'en'));
    });
});

describe('batches', function () {
    test('living-room orders pair up, two per page', function (int $orders, int $pages) {
        $list = ProductionOrder::factory()->count($orders)->sent()->create(['type' => ProductionOrderType::LivingRoom]);

        expect(ProductionOrderSheets::for($list))->toHaveCount($pages);
    })->with([
        'one takes a page' => [1, 1],
        'two share a page' => [2, 1],
        'three give two pages' => [3, 2],
        'four give two pages' => [4, 2],
    ]);

    test('bedroom and generic orders get their own pages while living rooms still pair', function () {
        $living = fn () => livingRoomOrder();
        $bedroom = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::Bedroom]);
        $generic = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::Generic]);

        $sheets = ProductionOrderSheets::for([$living(), $bedroom, $living(), $generic]);

        expect($sheets)->toHaveCount(3)
            ->and($sheets[0]->view)->toBe('print.production-order.living-room')
            ->and($sheets[0]->data['orders'])->toHaveCount(2)
            ->and($sheets[1]->view)->toBe('print.production-order.bedroom')
            ->and($sheets[2]->view)->toBe('print.production-order.generic');
    });

    test('a living-room order with very long details gets a page to itself', function () {
        $long = livingRoomOrder(['details' => str_repeat('A long instruction for the workshop. ', 60)]);

        $sheets = ProductionOrderSheets::for([livingRoomOrder(), $long, livingRoomOrder()]);

        expect($sheets)->toHaveCount(2)
            ->and($sheets[0]->data['orders'])->toHaveCount(2)
            ->and($sheets[1]->data['fullPage'])->toBeTrue()
            ->and($sheets[1]->data['orders'][0]->is($long))->toBeTrue();
    });

    test('a mark takes room, so a nearly full order moves to its own page', function () {
        $details = implode("\n", array_fill(0, 14, 'A short line'));
        // Short names, so the header doesn't wrap and only the mark makes the difference.
        $preform = Preform::factory()->for(Customer::factory()->create(['name' => 'Maya', 'address' => 'Main street']))->create();
        $attributes = ['preform_id' => $preform->id, 'model_name' => 'Milano', 'color' => 'Sage', 'details' => $details];
        $plain = livingRoomOrder($attributes);
        $marked = livingRoomOrder([...$attributes, 'updated_after_sending_at' => now()]);

        expect(ProductionOrderSheets::for([$plain])[0]->data['fullPage'])->toBeFalse()
            ->and(ProductionOrderSheets::for([$marked])[0]->data['fullPage'])->toBeTrue();
    });

    test('pieces without a size share the half page until there are too many', function (int $pieces, bool $fullPage) {
        $preform = Preform::factory()->for(Customer::factory()->create(['name' => 'Maya', 'address' => 'Main street']))->create();
        $order = livingRoomOrder(['preform_id' => $preform->id, 'model_name' => 'Milano', 'color' => 'Sage', 'details' => null]);

        foreach (range(1, $pieces) as $number) {
            $order->items()->create(['name' => "Chair {$number}", 'quantity' => 1, 'position' => $number]);
        }

        expect(ProductionOrderSheets::for([$order])[0]->data['fullPage'])->toBe($fullPage);
    })->with([
        'a few fit' => [4, false],
        'many take a page' => [14, true],
    ]);

    test('selected orders print together with the pairing rules, in the order picked', function () {
        $first = livingRoomOrder(['model_name' => 'Aaa model']);
        $second = livingRoomOrder(['model_name' => 'Bbb model']);
        $third = livingRoomOrder(['model_name' => 'Ccc model']);

        $response = $this->actingAs(printUser(RoleName::Factory))
            ->get(route('print.production-orders', ['ids' => [$third->id, $first->id, $second->id]]));

        $response->assertOk()->assertSeeInOrder(['Ccc model', 'Aaa model', 'Bbb model']);
        expect(sheetCount($response))->toBe(2);
    });

    test('a preform prints with all its orders in one job', function () {
        $preform = preformWithPriceLine();
        livingRoomOrder(['preform_id' => $preform->id]);
        livingRoomOrder(['preform_id' => $preform->id]);
        ProductionOrder::factory()->create(['preform_id' => $preform->id, 'type' => ProductionOrderType::Bedroom]);
        $sales = printUser(RoleName::Sales);

        expect(sheetCount($this->actingAs($sales)->get(route('print.preform-orders', $preform))))->toBe(2)
            ->and(sheetCount($this->actingAs($sales)->get(route('print.preform-with-orders', $preform))))->toBe(3);
    });
});

describe('order contents', function () {
    test('a living-room order shows the quantity of each size', function () {
        $order = livingRoomOrder(['color' => 'Taupe', 'details' => 'Piping on the cushions']);
        $order->items()->create(['size_type' => LivingRoomSize::Large, 'quantity' => 7]);

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.production-order', [$order, 'lang' => 'en']))
            ->assertSee('Taupe')
            ->assertSee('Piping on the cushions')
            ->assertSeeInOrder(['Chaise', '7']);
    });

    test('pieces without a size print as lines under the size quantities', function () {
        $order = livingRoomOrder();
        $order->items()->create(['size_type' => LivingRoomSize::Large, 'quantity' => 1, 'position' => 0]);
        $order->items()->create(['name' => 'Dining chairs', 'quantity' => 6, 'position' => 1]);
        $factory = printUser(RoleName::Factory);

        $this->actingAs($factory)
            ->get(route('print.production-order', $order))
            ->assertOk()
            ->assertSeeInOrder(['size-quantity', 'size-pieces', '6 ×', 'Dining chairs'], false);
    });

    test('an order without such pieces keeps the plain size grid', function () {
        $order = livingRoomOrder();
        $order->items()->create(['size_type' => LivingRoomSize::Large, 'quantity' => 1]);

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.production-order', $order))
            ->assertDontSee('size-pieces', false);
    });

    test('at most four photos print, and none when asked for none', function () {
        Storage::fake('public');
        $order = livingRoomOrder();

        foreach (range(1, 5) as $number) {
            $order->addMedia(UploadedFile::fake()->image("photo{$number}.jpg", 40, 40))->toMediaCollection('images');
        }

        $sales = printUser(RoleName::Sales);
        $withPhotos = $this->actingAs($sales)->get(route('print.production-order', $order));
        $withoutPhotos = $this->actingAs($sales)->get(route('print.production-order', [$order, 'photos' => 0]));

        expect(substr_count((string) $withPhotos->getContent(), 'class="photo"'))->toBe(4)
            ->and(substr_count((string) $withoutPhotos->getContent(), 'class="photo"'))->toBe(0);
    });

    test('a bedroom order prints one box per piece with its notes', function () {
        $order = ProductionOrder::factory()->sent()->create(['type' => ProductionOrderType::Bedroom]);
        $order->items()->create(['name' => 'Wardrobe', 'quantity' => 1, 'notes' => 'Three doors']);
        $order->items()->create(['name' => 'Bed', 'quantity' => 1, 'notes' => 'Storage base']);

        $response = $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.production-order', [$order, 'lang' => 'en']));

        $response->assertSeeInOrder(['Wardrobe', 'Three doors', 'Bed', 'Storage base']);
        expect(substr_count((string) $response->getContent(), 'class="box"'))->toBe(2);
    });
});

describe('price list', function () {
    test('lists only what is on display, grouped by category', function () {
        $sofa = FurnitureModel::factory()->create(['name' => 'Milano', 'category' => ProductCategory::LivingRooms]);
        $table = FurnitureModel::factory()->create(['name' => 'Oak round', 'category' => ProductCategory::Tables]);
        $gone = FurnitureModel::factory()->create(['name' => 'Sold model', 'category' => ProductCategory::Tables]);

        ShowroomDisplayItem::factory()->create(['furniture_model_id' => $table->id, 'color' => 'Natural', 'price' => '900.00']);
        ShowroomDisplayItem::factory()->create(['furniture_model_id' => $sofa->id, 'color' => 'Sage', 'price' => '2500.00']);
        ShowroomDisplayItem::factory()->sold()->create(['furniture_model_id' => $gone->id]);

        $this->actingAs(printUser(RoleName::Accounting))
            ->get(route('print.showroom-price-list', ['lang' => 'en']))
            ->assertOk()
            ->assertSeeInOrder(['Living rooms', 'Milano', 'Sage', '$2,500.00', 'Tables', 'Oak round', 'Natural', '$900.00'])
            ->assertDontSee('Sold model');
    });

    test('never shows cost prices, even to an admin', function () {
        $model = FurnitureModel::factory()->create(['set_cost_price' => '1234.56']);
        ShowroomDisplayItem::factory()->create(['furniture_model_id' => $model->id]);
        $admin = printUser(RoleName::Admin);

        expect($admin->can(PermissionName::ModelsViewCost->value))->toBeTrue();

        $this->actingAs($admin)->get(route('print.showroom-price-list'))->assertDontSee('1,234.56');
    });
});

describe('draft and cancelled orders', function () {
    test('a draft prints with a Draft mark, a sent order does not', function () {
        $sales = printUser(RoleName::Sales);
        $draft = ProductionOrder::factory()->create();
        $sent = ProductionOrder::factory()->sent()->create();
        $mark = __('print.draft_order', [], 'en');

        $this->actingAs($sales)->get(route('print.production-order', [$draft, 'lang' => 'en']))->assertSee($mark);
        $this->actingAs($sales)->get(route('print.production-order', [$sent, 'lang' => 'en']))->assertDontSee($mark);
    });

    test('print all orders leaves cancelled ones out unless asked, but a single one still prints', function () {
        $preform = preformWithPriceLine();
        ProductionOrder::factory()->sent()->create(['preform_id' => $preform->id, 'model_name' => 'Kept order']);
        $cancelled = ProductionOrder::factory()->sent()->cancelled()->create(['preform_id' => $preform->id, 'model_name' => 'Cancelled order']);
        $sales = printUser(RoleName::Sales);

        foreach (['print.preform-orders', 'print.preform-with-orders'] as $route) {
            $this->actingAs($sales)->get(route($route, $preform))->assertSee('Kept order')->assertDontSee('Cancelled order');
            $this->actingAs($sales)->get(route($route, [$preform, 'cancelled' => 1]))->assertSee('Kept order')->assertSee('Cancelled order');
        }

        $this->actingAs($sales)->get(route('print.production-order', [$cancelled, 'lang' => 'en']))
            ->assertSee('Cancelled order')
            ->assertSee(__('print.cancelled_order', [], 'en'));
    });

    test('a preform with only cancelled orders has nothing to print in a batch', function () {
        $preform = preformWithPriceLine();
        ProductionOrder::factory()->sent()->cancelled()->create(['preform_id' => $preform->id]);

        $this->actingAs(printUser(RoleName::Sales))->get(route('print.preform-orders', $preform))->assertNotFound();
    });
});

describe('delivery sheet', function () {
    test('prints the day in route order with what to collect and the total', function () {
        $second = Preform::factory()->create(['delivery_date' => '2026-11-12', 'delivery_position' => 2, 'total' => '700.00', 'delivery_note' => 'Ring twice']);
        $first = Preform::factory()->create(['delivery_date' => '2026-11-12', 'delivery_position' => 1, 'total' => '500.00']);
        Preform::factory()->create(['delivery_date' => '2026-11-13']);
        Preform::factory()->pending()->create(['delivery_date' => '2026-11-12']);
        $sales = printUser(RoleName::Sales);

        $response = $this->actingAs($sales)->get(route('print.delivery-sheet', ['date' => '2026-11-12', 'lang' => 'en']));

        $response->assertOk()
            ->assertSeeInOrder([$first->customer->name, $second->customer->name])
            ->assertSee('Ring twice')
            ->assertSee('$500.00')
            ->assertSee('$700.00')
            ->assertSee('$1,200.00')
            ->assertSee(__('print.to_collect', [], 'en'))
            ->assertSee('12/11/2026');
    });

    test('amounts can be left off the sheet', function () {
        Preform::factory()->create(['delivery_date' => '2026-11-12', 'total' => '777.00']);

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.delivery-sheet', ['date' => '2026-11-12', 'amounts' => 0, 'lang' => 'en']))
            ->assertOk()
            ->assertDontSee('$777.00')
            ->assertDontSee(__('print.to_collect', [], 'en'))
            ->assertDontSee(__('print.total_to_collect', [], 'en'));
    });

    test('someone who may not see preforms never gets amounts, even if they ask', function () {
        Preform::factory()->create(['delivery_date' => '2026-11-12', 'total' => '777.00']);
        $driver = User::factory()->create();
        $driver->givePermissionTo('deliveries.view');

        $this->actingAs($driver)
            ->get(route('print.delivery-sheet', ['date' => '2026-11-12', 'lang' => 'en']))
            ->assertOk()
            ->assertDontSee('$777.00')
            ->assertDontSee(__('print.to_collect', [], 'en'));
    });

    test('the factory cannot print it', function () {
        $this->actingAs(printUser(RoleName::Factory))->get(route('print.delivery-sheet'))->assertForbidden();
    });
});

describe('showroom orders log print', function () {
    test('prints on landscape paper, grouped by delivery date, with the filters of the screen', function () {
        $this->travelTo('2026-11-10 09:00:00');
        Preform::factory()->create(['delivery_date' => '2026-11-12']);
        $pending = Preform::factory()->pending()->create(['delivery_date' => '2026-11-12']);
        Preform::factory()->create(['delivery_date' => '2026-11-14']);
        Preform::factory()->create(['delivery_date' => '2026-11-01']);
        $sales = printUser(RoleName::Sales);

        $all = $this->actingAs($sales)->get(route('print.showroom-orders-log', ['lang' => 'en']));
        $all->assertOk()->assertSee('A4 landscape', false)->assertSee('12/11/2026')->assertSee('14/11/2026');
        expect(substr_count((string) $all->getContent(), 'class="group"'))->toBe(2)
            ->and($all->getContent())->not->toContain('01/11/2026</span>'.PHP_EOL);

        $filtered = $this->actingAs($sales)->get(route('print.showroom-orders-log', ['filter' => ['status' => 'pending'], 'lang' => 'en']));
        expect(substr_count((string) $filtered->getContent(), 'class="group"'))->toBe(1);
        $filtered->assertSee($pending->customer->name)->assertSee(__('status.pending', [], 'en'));
    });

    test('follows the same permission as the log', function () {
        $this->actingAs(printUser(RoleName::Accounting))->get(route('print.showroom-orders-log'))->assertForbidden();
        $this->actingAs(printUser(RoleName::Sales))->get(route('print.showroom-orders-log'))->assertOk();
    });
});

describe('one sheet per page on any device', function () {
    test('print pages use a fixed A4 layout viewport, not the device width', function () {
        $sales = printUser(RoleName::Sales);
        $portrait = $this->actingAs($sales)->get(route('print.preform', preformWithPriceLine()));
        $landscape = $this->actingAs($sales)->get(route('print.showroom-orders-log'));

        // 210mm and 297mm at 96dpi. A phone then lays the page out like the paper.
        $portrait->assertSee('<meta name="viewport" content="width=794">', false)->assertDontSee('device-width', false);
        $landscape->assertSee('<meta name="viewport" content="width=1123">', false)->assertDontSee('device-width', false);
    });

    test('a page-filling document stops well short of the printable height', function () {
        $content = (string) $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', preformWithPriceLine()))
            ->getContent();

        preg_match('/var FULL_PAGE = (\d+) \* MILLIMETRE/', $content, $filled);

        // A4 less 10mm margins is 277mm. The rest is room for margins a browser adds.
        expect((int) ($filled[1] ?? 999))->toBeLessThanOrEqual(258);
    });

    test('no print rule sizes anything to the full page height', function () {
        $css = (string) file_get_contents(resource_path('css/print.css'));

        // What applies on screen only (the paper preview) may be as tall as the paper.
        while (($start = strpos($css, '@media screen')) !== false) {
            $open = strpos($css, '{', $start);
            $depth = 0;

            for ($end = $open; $end < strlen($css); $end++) {
                $depth += match ($css[$end]) {
                    '{' => 1,
                    '}' => -1,
                    default => 0,
                };

                if ($depth === 0) {
                    break;
                }
            }

            $css = substr($css, 0, $start).substr($css, $end + 1);
        }

        preg_match_all('/(?<![-\w])(?:min-|max-)?height:\s*(\d+(?:\.\d+)?)mm/', $css, $heights);

        // Landscape A4 has only 190mm of height to work with, portrait 277mm.
        expect(collect($heights[1])->map(fn (string $height): float => (float) $height)->max())->toBeLessThanOrEqual(190);
    });
});

describe('pdf', function () {
    test('a preform comes back as a PDF named after its number, shown or saved', function () {
        $asked = fakePdfRenderer();
        $preform = preformWithPriceLine();
        $sales = printUser(RoleName::Sales);

        $shown = $this->actingAs($sales)->get(route('print.preform', [$preform, 'format' => 'pdf']));

        $shown->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($shown->getContent())->toStartWith('%PDF')
            ->and($shown->headers->get('Content-Disposition'))->toBe('inline; filename=preform-'.$preform->number.'.pdf');

        $saved = $this->actingAs($sales)->get(route('print.preform', [$preform, 'format' => 'pdf', 'download' => 1]));

        expect($saved->headers->get('Content-Disposition'))->toBe('attachment; filename=preform-'.$preform->number.'.pdf');
        expect($asked->url)->toBe(url('/print/preforms/'.$preform->id));
    });

    test('Chromium is sent to the same print page, with the visitor session and every option but the PDF ones', function () {
        $asked = fakePdfRenderer();
        $preform = Preform::factory()->create();
        ProductionOrder::factory()->sent()->for($preform)->create();

        $session = config('session.cookie');

        $this->actingAs(printUser(RoleName::Admin))
            ->withHeader('Cookie', "remember_web_abc=keep-me-home; {$session}=abc123; XSRF-TOKEN=xyz")
            ->get(route('print.preform-orders', [$preform, 'format' => 'pdf', 'download' => 1, 'lang' => 'en', 'photos' => 0, 'cancelled' => 1]))
            ->assertOk();

        // Only the session cookie goes to Chromium, never "remember me" or the rest.
        expect($asked->cookies)->toBe([$session => 'abc123']);

        parse_str((string) parse_url((string) $asked->url, PHP_URL_QUERY), $query);

        expect(parse_url((string) $asked->url, PHP_URL_PATH))->toBe('/print/preforms/'.$preform->id.'/production-orders')
            ->and($query)->toBe(['lang' => 'en', 'photos' => '0', 'cancelled' => '1']);
    });

    test('a picked batch and the delivery sheet keep their parameters', function () {
        $asked = fakePdfRenderer();
        $order = ProductionOrder::factory()->sent()->create();
        $admin = printUser(RoleName::Admin);

        $this->actingAs($admin)->get(route('print.production-orders', ['ids' => [$order->id], 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        parse_str((string) parse_url((string) $asked->url, PHP_URL_QUERY), $query);
        expect($query)->toBe(['ids' => [(string) $order->id]]);

        $sheet = $this->actingAs($admin)->get(route('print.delivery-sheet', ['date' => '2026-11-10', 'amounts' => 0, 'format' => 'pdf']));
        expect($sheet->headers->get('Content-Disposition'))->toBe('inline; filename=delivery-sheet-2026-11-10.pdf');
        parse_str((string) parse_url((string) $asked->url, PHP_URL_QUERY), $query);
        expect($query)->toBe(['date' => '2026-11-10', 'amounts' => '0']);
    });

    test('files are named after what they hold', function () {
        fakePdfRenderer();
        $admin = printUser(RoleName::Admin);
        $preform = Preform::factory()->create(['number' => 16]);
        $order = ProductionOrder::factory()->sent()->for($preform)->create();

        $names = collect([
            route('print.preform-orders', [$preform, 'format' => 'pdf']) => 'production-orders-preform-16',
            route('print.preform-with-orders', [$preform, 'format' => 'pdf']) => 'preform-16-with-orders',
            route('print.production-order', [$order, 'format' => 'pdf']) => 'production-order-'.$order->id,
            route('print.showroom-orders-log', ['format' => 'pdf']) => 'showroom-orders-log-'.today()->toDateString(),
            route('print.showroom-price-list', ['format' => 'pdf']) => 'showroom-price-list-'.today()->toDateString(),
        ]);

        foreach ($names as $url => $name) {
            expect($this->actingAs($admin)->get($url)->headers->get('Content-Disposition'))->toBe('inline; filename='.$name.'.pdf');
        }
    });

    test('the PDF is made on the host the request came in on, so photos and fonts load from there', function () {
        $asked = fakePdfRenderer();
        $preform = Preform::factory()->create();
        $sales = printUser(RoleName::Sales);

        $this->actingAs($sales)->get('http://192.168.1.20:8000/print/preforms/'.$preform->id.'?format=pdf')->assertOk();

        expect($asked->url)->toBe('http://192.168.1.20:8000/print/preforms/'.$preform->id);

        config(['zawaya.pdf.base_url' => 'http://127.0.0.1']);
        $this->actingAs($sales)->get('http://192.168.1.20:8000/print/preforms/'.$preform->id.'?format=pdf')->assertOk();

        expect($asked->url)->toBe('http://127.0.0.1/print/preforms/'.$preform->id);
    });

    test('a PDF needs the same permission as its print page', function (string $route, Closure $parameters) {
        $asked = fakePdfRenderer();
        $pdf = [...$parameters(), 'format' => 'pdf'];

        $this->get(route($route, $pdf))->assertRedirect(route('login'));

        // A user with no role can print nothing.
        $this->actingAs(User::factory()->create())->get(route($route, $pdf))->assertForbidden();

        expect($asked->url)->toBeNull();
    })->with([
        'preform' => ['print.preform', fn () => ['preform' => Preform::factory()->create()]],
        'orders of a preform' => ['print.preform-orders', fn () => ['preform' => Preform::factory()->create()]],
        'preform with orders' => ['print.preform-with-orders', fn () => ['preform' => Preform::factory()->create()]],
        'one order' => ['print.production-order', fn () => ['order' => ProductionOrder::factory()->sent()->create()]],
        'picked orders' => ['print.production-orders', fn () => ['ids' => [1]]],
        'orders log' => ['print.showroom-orders-log', fn () => []],
        'delivery sheet' => ['print.delivery-sheet', fn () => []],
        'price list' => ['print.showroom-price-list', fn () => []],
    ]);

    test('the factory gets the PDF of a sent order only, and never one of a preform', function () {
        $asked = fakePdfRenderer();
        $factory = printUser(RoleName::Factory);
        $sent = ProductionOrder::factory()->sent()->create();
        $draft = ProductionOrder::factory()->create();

        $this->actingAs($factory)->get(route('print.preform', [$sent->preform, 'format' => 'pdf']))->assertForbidden();
        $this->actingAs($factory)->get(route('print.production-order', [$draft, 'format' => 'pdf']))->assertNotFound();
        expect($asked->url)->toBeNull();

        $this->actingAs($factory)->get(route('print.production-order', [$sent, 'format' => 'pdf']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Chromium opens the page as the factory, so it is the page without prices.
        expect($asked->url)->toBe(url('/print/production-orders/'.$sent->id));
    });

    test('someone who may not see preforms never gets amounts in the delivery PDF either', function () {
        $asked = fakePdfRenderer();
        Preform::factory()->create(['delivery_date' => '2026-11-12', 'total' => '777.00']);
        $driver = User::factory()->create();
        $driver->givePermissionTo(PermissionName::DeliveriesView->value);

        $this->actingAs($driver)->get(route('print.delivery-sheet', ['date' => '2026-11-12', 'format' => 'pdf']))->assertOk();

        // The page Chromium opens is the one that decides, and it leaves amounts off for this person.
        $this->actingAs($driver)->get((string) $asked->url)->assertOk()->assertDontSee('$777.00');
    });

    test('nothing to print is still a 404, before any rendering', function () {
        $asked = fakePdfRenderer();
        $preform = Preform::factory()->create();

        $this->actingAs(printUser(RoleName::Admin))
            ->get(route('print.preform-orders', [$preform, 'format' => 'pdf']))
            ->assertNotFound();

        expect($asked->url)->toBeNull();
    });

    test('when rendering fails the person is told, in the print language, and offered the print page', function () {
        Exceptions::fake();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('render')->andThrow(new RuntimeException('Chromium timed out')));
        $preform = Preform::factory()->create();
        $sales = printUser(RoleName::Sales);

        $this->actingAs($sales)
            ->get(route('print.preform', [$preform, 'format' => 'pdf', 'download' => 1, 'lang' => 'en']))
            ->assertStatus(500)
            ->assertSee('The PDF could not be made')
            ->assertSee('Open the print page instead')
            ->assertSee('href="/print/preforms/'.$preform->id.'?lang=en"', false);

        Exceptions::assertReported(RuntimeException::class);
    });

    test('the failure notice is in Arabic unless the print is in English', function () {
        Exceptions::fake();
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('render')->andThrow(new RuntimeException('Chromium timed out')));

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', [Preform::factory()->create(), 'format' => 'pdf']))
            ->assertStatus(500)
            ->assertSee('تعذّر إنشاء ملف PDF');
    });

    test('the print page itself is unchanged, and tells the PDF render when it is ready', function () {
        $preform = Preform::factory()->create();

        $this->actingAs(printUser(RoleName::Sales))
            ->get(route('print.preform', $preform))
            ->assertOk()
            ->assertSee('data-sheet', false)
            ->assertSee("dataset.ready = '1'", false);
    });
});
