<?php

use App\Actions\RaiseDocumentNumber;
use App\Enums\Locale;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->withRole(RoleName::Admin)->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function businessPayload(array $overrides = []): array
{
    return [
        'shop_name_ar' => 'زوايا للمفروشات',
        'shop_name_en' => 'Zawaya Home Furniture',
        'phones' => ['03 123 456', '+961 71 234 567', null],
        'address_ar' => 'صيدا، الطريق العام',
        'address_en' => 'Saida, Main Road',
        'footer_note' => 'Goods are checked on delivery',
        ...$overrides,
    ];
}

/**
 * A manager given settings.manage through the matrix, who isn't an administrator.
 */
function settingsManager(): User
{
    Role::findByName(RoleName::Sales->value)->givePermissionTo(PermissionName::SettingsManage->value);

    return User::factory()->withRole(RoleName::Sales)->create();
}

describe('who may', function () {
    test('an administrator gets every tab', function () {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/index')
                ->has('areas')
                ->where('settings.default_print_language', 'ar')
                ->where('settings.default_delivery_lead_days', 0)
                ->where('numbering', ['preforms' => 1, 'receipts' => 1]));
    });

    test('someone else with settings.manage gets the areas only', function () {
        $this->actingAs(settingsManager())
            ->get(route('admin.settings.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('areas')
                ->where('settings', null)
                ->where('numbering', null));
    });

    test('only an administrator changes anything', function (string $route, array $parameters, array $data) {
        $this->actingAs(settingsManager())
            ->put(route($route, $parameters), $data)
            ->assertForbidden();

        expect(Activity::query()->where('log_name', 'settings')->exists())->toBeFalse();
    })->with([
        'business details' => ['admin.settings.business', [], ['shop_name_en' => 'Mine']],
        'numbering' => ['admin.settings.numbering', ['series' => 'preforms'], ['next' => 100]],
        'defaults' => ['admin.settings.defaults', [], ['default_print_language' => 'en', 'default_delivery_lead_days' => 5]],
    ]);

    test('sales cannot open the page', function () {
        $this->actingAs(User::factory()->withRole(RoleName::Sales)->create())
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    });
});

describe('business details', function () {
    test('are saved, tidied up and logged', function () {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.business'), businessPayload())
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('system_settings.toasts.business_saved'));

        $settings = SystemSetting::current();
        $entry = Activity::query()->where('log_name', 'settings')->sole();

        expect($settings->shop_name_ar)->toBe('زوايا للمفروشات')
            ->and($settings->phones)->toBe(['03123456', '71234567'])
            ->and($entry->causer_id)->toBe($this->admin->id)
            ->and($entry->attribute_changes['attributes']['shop_name_en'])->toBe('Zawaya Home Furniture');

        // Saving the same again changes and logs nothing.
        $this->actingAs($this->admin)->put(route('admin.settings.business'), businessPayload());

        expect(Activity::query()->where('log_name', 'settings')->count())->toBe(1);
    });

    test('show on the administrator activity timeline', function () {
        $this->actingAs($this->admin)->put(route('admin.settings.business'), businessPayload());

        $this->actingAs($this->admin)
            ->get(route('admin.users.show', $this->admin))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('activity.0.subject.type', 'settings')
                ->where('activity.0.changes', fn ($changes) => collect($changes)->firstWhere('field', 'phones')['new'] === '03 123 456 · 71 234 567')));
    });

    test('refuse a fourth phone, a bad one and text too long for the paper', function (array $overrides, string $field) {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.business'), businessPayload($overrides))
            ->assertSessionHasErrors($field);
    })->with([
        'four phones' => [['phones' => ['03111111', '03222222', '03333333', '03444444']], 'phones'],
        'not a phone' => [['phones' => ['hello']], 'phones.0'],
        'a long footer' => [['footer_note' => str_repeat('a', 201)], 'footer_note'],
        'a long name' => [['shop_name_en' => str_repeat('a', 101)], 'shop_name_en'],
    ]);
});

describe('printed documents', function () {
    beforeEach(function () {
        $this->customer = Customer::factory()->create();
        $this->preform = Preform::factory()->create(['customer_id' => $this->customer->id]);
        $this->payment = Payment::factory()->first()->for($this->preform)->create();
        $this->supplier = Supplier::factory()->create();
    });

    $documents = [
        'preform' => fn () => route('print.preform', $this->preform),
        'receipt' => fn () => route('print.payment-receipt', $this->payment),
        'customer statement' => fn () => route('print.customer-statement', $this->customer),
        'supplier statement' => fn () => route('print.supplier-statement', $this->supplier),
    ];

    test('carry the business details in the print language', function (Closure $url) {
        SystemSetting::current()->update([...businessPayload(), 'phones' => ['03123456', '71234567']]);
        $url = $url->call($this);

        $this->actingAs($this->admin)->get($url.'?lang=en')
            ->assertOk()
            ->assertSeeInOrder(['Zawaya Home Furniture', 'Saida, Main Road', '03 123 456', '71 234 567', 'Goods are checked on delivery'])
            ->assertDontSee('زوايا للمفروشات');

        $this->actingAs($this->admin)->get($url.'?lang=ar')
            ->assertOk()
            ->assertSeeInOrder(['زوايا للمفروشات', 'صيدا، الطريق العام', '03 123 456', 'Goods are checked on delivery'])
            ->assertDontSee('Saida, Main Road');
    })->with($documents);

    test('are unchanged while nothing is filled in', function (Closure $url) {
        $this->actingAs($this->admin)->get($url->call($this))
            ->assertOk()
            ->assertDontSee('letterhead')
            ->assertDontSee('footer-note');
    })->with($documents);

    test('take a name or address from the other language when one is missing', function () {
        SystemSetting::current()->update(['shop_name_en' => 'Zawaya Home Furniture', 'address_ar' => 'صيدا']);

        $this->actingAs($this->admin)->get(route('print.preform', [$this->preform, 'lang' => 'ar']))
            ->assertSee('Zawaya Home Furniture')
            ->assertSee('صيدا');
    });

    test('are titled "Preform" in English and "بروفورما" in Arabic, on screen and as the PDF', function () {
        $this->actingAs($this->admin)->get(route('print.preform', [$this->preform, 'lang' => 'en']))
            ->assertSee('<h1 class="preform-title">Preform</h1>', escape: false);

        $this->actingAs($this->admin)->get(route('print.preform', [$this->preform, 'lang' => 'ar']))
            ->assertSee('<h1 class="preform-title">بروفورما</h1>', escape: false);

        // The PDF is the same page, asked for by the same URL.
        $asked = fakePdfRenderer();
        $this->actingAs($this->admin)->get(route('print.preform', [$this->preform, 'lang' => 'ar', 'format' => 'pdf']))->assertOk();

        expect($asked->url)->toContain('lang=ar');
    });
});

describe('document numbering', function () {
    test('raising the next preform number is used by the next preform and logged', function () {
        Preform::factory()->create();

        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', 'preforms'), ['next' => 500])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', __('system_settings.toasts.preforms_number_raised', ['number' => 500]));

        $entry = Activity::query()->where('log_name', 'settings')->sole();

        expect(RaiseDocumentNumber::next('preforms'))->toBe(500)
            ->and(Preform::factory()->create()->number)->toBe(500)
            ->and(Preform::factory()->create()->number)->toBe(501)
            ->and($entry->causer_id)->toBe($this->admin->id)
            ->and($entry->attribute_changes->toArray())->toBe(['attributes' => ['next_preform_number' => 500], 'old' => ['next_preform_number' => 2]]);
    });

    test('raising the next receipt number is used by the next receipt', function () {
        // Nothing numbered yet, so there is no counter row.
        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', 'receipts'), ['next' => 1200])
            ->assertSessionHasNoErrors();

        expect(Payment::factory()->create()->receipt_number)->toBe(1200);
    });

    test('it is never lowered, nor left as it is', function (int $next) {
        Preform::factory()->count(3)->create();

        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', 'preforms'), ['next' => $next])
            ->assertSessionHasErrors(['next' => __('system_settings.errors.number_not_higher', ['number' => 4])]);

        expect(RaiseDocumentNumber::next('preforms'))->toBe(4)
            ->and(Activity::query()->where('log_name', 'settings')->exists())->toBeFalse();
    })->with([1, 3, 4]);

    test('it never lands on a number already used', function (string $series) {
        // A number ahead of the counter, as an import of old records would leave.
        $series === 'preforms'
            ? Preform::factory()->create(['number' => 90])
            : Payment::factory()->create(['receipt_number' => 90]);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', $series), ['next' => 90])
            ->assertSessionHasErrors(['next' => __('system_settings.errors.number_used', ['number' => 90])]);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', $series), ['next' => 91])
            ->assertSessionHasNoErrors();
    })->with(['preforms', 'receipts']);

    test('it takes whole numbers only, for a series that exists', function () {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.numbering', 'preforms'), ['next' => '12.5'])
            ->assertSessionHasErrors('next');

        $this->actingAs($this->admin)
            ->put('/admin/settings/numbering/invoices', ['next' => 5])
            ->assertNotFound();
    });
});

describe('defaults', function () {
    test('are saved and logged', function () {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.defaults'), ['default_print_language' => 'en', 'default_delivery_lead_days' => 14])
            ->assertSessionHasNoErrors();

        $entry = Activity::query()->where('log_name', 'settings')->sole();

        expect(SystemSetting::current()->default_print_language)->toBe(Locale::En)
            ->and($entry->attribute_changes['old']['default_delivery_lead_days'])->toBe(0)
            ->and($entry->attribute_changes['attributes']['default_delivery_lead_days'])->toBe(14);
    });

    test('refuse an unknown language and an impossible lead time', function (array $data, string $field) {
        $this->actingAs($this->admin)
            ->put(route('admin.settings.defaults'), ['default_print_language' => 'ar', 'default_delivery_lead_days' => 0, ...$data])
            ->assertSessionHasErrors($field);
    })->with([
        [['default_print_language' => 'fr'], 'default_print_language'],
        [['default_delivery_lead_days' => -1], 'default_delivery_lead_days'],
        [['default_delivery_lead_days' => 366], 'default_delivery_lead_days'],
    ]);

    test('the print language is used only when none is chosen', function () {
        $preform = Preform::factory()->create();

        $this->actingAs($this->admin)->get(route('print.preform', $preform))->assertSee('<html lang="ar" dir="rtl">', escape: false);

        SystemSetting::current()->update(['default_print_language' => Locale::En]);

        $this->actingAs($this->admin)->get(route('print.preform', $preform))
            ->assertSee('<html lang="en" dir="ltr">', escape: false)
            // The toolbar's other-language link now has to name Arabic.
            ->assertSee('lang=ar', escape: false);
        $this->actingAs($this->admin)->get(route('print.preform', [$preform, 'lang' => 'ar']))->assertSee('<html lang="ar" dir="rtl">', escape: false);
    });

    test('the print menu is told the default language', function () {
        SystemSetting::current()->update(['default_print_language' => Locale::En]);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('print.default_language', 'en'));
    });

    test('a new preform is given the delivery lead time', function () {
        SystemSetting::current()->update(['default_delivery_lead_days' => 21]);

        $this->actingAs($this->admin)->get(route('preforms.create'))
            ->assertInertia(fn (Assert $page) => $page->where('delivery_lead_days', 21));

        // An existing preform keeps its own date.
        $this->actingAs($this->admin)->get(route('preforms.edit', Preform::factory()->create()))
            ->assertInertia(fn (Assert $page) => $page->missing('delivery_lead_days'));
    });
});
