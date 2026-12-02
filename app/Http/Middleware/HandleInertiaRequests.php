<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\SaveFurnitureModelRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\CatalogLists;
use App\Support\Impersonation;
use App\Support\PhpIni;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $locale = Locale::tryFrom(app()->getLocale()) ?? Locale::default();
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => $locale->value,
            'direction' => $locale->direction(),
            'translations' => Inertia::once(fn (): array => $this->translations($locale))
                ->as("translations.{$locale->value}"),
            'auth' => [
                'user' => $user instanceof User ? $user->only('id', 'name', 'email') : null,
                'roles' => $user instanceof User ? $user->getRoleNames()->values()->all() : [],
                'permissions' => $user instanceof User ? $this->permissionsFor($user) : [],
            ],
            // Set while an administrator is logged in as this user (the banner).
            'impersonation' => $user instanceof User && Impersonation::isActive() ? ['name' => $user->name] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'uploads' => Inertia::once(fn (): array => [
                'max_image_bytes' => $this->maxImageBytes(),
                'max_post_bytes' => PhpIni::bytes('post_max_size'),
                // PHP drops files past this many in one request, without an error.
                'max_file_uploads' => (int) ini_get('max_file_uploads'),
            ]),
            // The managed product categories and living-room sizes (names in the user's language).
            'catalog' => fn (): ?array => $user instanceof User ? app(CatalogLists::class)->forClient() : null,
            // The bell's count, fresh on every visit (the bell refreshes itself in between).
            'notifications' => [
                'unread' => $user instanceof User ? $user->unreadNotifications()->count() : 0,
            ],
            'push' => Inertia::once(fn (): array => [
                'vapid_public_key' => config('webpush.vapid.public_key'),
            ]),
            // The language a document prints in when none is chosen (the print menu).
            'print' => [
                'default_language' => fn (): ?string => $user instanceof User
                    ? SystemSetting::current()->default_print_language->value
                    : null,
            ],
        ];
    }

    /**
     * The largest photo the server accepts: our 10 MB rule, or less when PHP's
     * upload_max_filesize / post_max_size are lower.
     */
    private function maxImageBytes(): int
    {
        $postMax = PhpIni::bytes('post_max_size');

        return (int) min(
            SaveFurnitureModelRequest::MAX_PHOTO_KB * 1024,
            UploadedFile::getMaxFilesize(),
            $postMax > 0 ? $postMax : PHP_INT_MAX,
        );
    }

    /**
     * Load the JSON translation catalogue for the given locale.
     *
     * @return array<string, string>
     */
    private function translations(Locale $locale): array
    {
        $path = lang_path("{$locale->value}.json");

        if (! is_file($path)) {
            return [];
        }

        /** @var array<string, string> $translations */
        $translations = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return $translations;
    }

    /**
     * The permission names the frontend uses to decide what to show. An
     * impersonated session never offers user and role administration, whatever
     * the employee's role (HandleImpersonation refuses it).
     *
     * @return list<string>
     */
    private function permissionsFor(User $user): array
    {
        if ($user->hasRole(RoleName::Admin)) {
            return PermissionName::values();
        }

        $impersonated = Impersonation::isActive();

        return array_values($user->getAllPermissions()
            ->map(fn (Permission $permission): string => $permission->name)
            ->reject(fn (string $name): bool => $impersonated && str_starts_with($name, 'users.'))
            ->all());
    }
}
