<?php

use App\Actions\Media\SyncPhoto;
use App\Enums\RoleName;
use App\Http\Middleware\ThrottlePasswordConfirmation;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Preform;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(function () {
    Request::setTrustedHosts([]);
});

describe('headers', function () {
    test('pages and print pages can not be framed by another site and carry the hardening headers', function () {
        $preform = Preform::factory()->create();

        foreach (['/login', null] as $url) {
            $response = $url === null
                ? $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())->get(route('print.preform', $preform))
                : $this->get($url);

            $response->assertOk()
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'same-origin');

            expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
                ->and($response->headers->get('Strict-Transport-Security'))->toBeNull();
        }
    });

    test('HSTS is only sent over HTTPS', function () {
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    });
});

describe('trusted hosts', function () {
    test('the app answers for its own host, its subdomains and TRUSTED_HOSTS, never a forged Host', function () {
        config(['app.url' => 'https://zawaya.example', 'app.trusted_hosts' => ['192.168.1.20']]);
        Request::setTrustedHosts(array_filter(app(TrustHosts::class)->hosts()));

        $hostOf = fn (string $url): string => Request::create($url)->getHost();

        expect($hostOf('https://zawaya.example/login'))->toBe('zawaya.example')
            ->and($hostOf('https://www.zawaya.example/login'))->toBe('www.zawaya.example')
            ->and($hostOf('http://192.168.1.20/login'))->toBe('192.168.1.20')
            ->and(fn () => $hostOf('https://attacker.example/print/warehouse?format=pdf'))->toThrow(SuspiciousOperationException::class)
            ->and(fn () => $hostOf('https://zawaya.example.attacker.example/'))->toThrow(SuspiciousOperationException::class);
    });
});

describe('password confirmation', function () {
    test('guessing the password to unlock security settings is limited', function () {
        $user = User::factory()->create();

        foreach (range(1, ThrottlePasswordConfirmation::MAX_ATTEMPTS) as $attempt) {
            $this->actingAs($user)
                ->post(route('password.confirm.store'), ['password' => 'wrong-'.$attempt])
                ->assertSessionHasErrors('password');
        }

        $this->actingAs($user)
            ->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertTooManyRequests();
    });
});

describe('uploaded photos', function () {
    test('the stored original keeps no EXIF, so no GPS position is published', function () {
        Storage::fake('public');
        $model = FurnitureModel::factory()->create();

        // A real JPEG with an EXIF block holding a location.
        $jpeg = UploadedFile::fake()->image('sofa.jpg', 40, 30)->getContent();
        $exif = "Exif\0\0".'II*'."\0".'GPS 33.8938 N 35.5018 E';
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'exif').'.jpg';
        file_put_contents($path, $withExif);

        SyncPhoto::handle($model, new UploadedFile($path, 'sofa.jpg', 'image/jpeg', null, true));

        $stored = file_get_contents((string) $model->fresh()->getFirstMedia('photo')?->getPath());

        expect($stored)->not->toContain('GPS 33.8938')
            ->and($stored)->not->toContain("Exif\0\0")
            ->and(getimagesizefromstring($stored))->toMatchArray([0 => 40, 1 => 30]);
    });

    test('a photo too large in pixels is refused with a message instead of exhausting memory', function () {
        Storage::fake('public');
        $request = MaintenanceRequest::factory()->create();

        $this->actingAs(User::factory()->withRole(RoleName::Admin)->create())
            ->post(route('maintenance.update', $request), [
                '_method' => 'put',
                'customer_id' => $request->customer_id,
                'requested_on' => $request->requested_on->toDateString(),
                'details' => 'Loose leg',
                'images' => [UploadedFile::fake()->image('panorama.jpg', 12001, 1)],
            ])
            ->assertSessionHasErrors('images.0');
    });
});
