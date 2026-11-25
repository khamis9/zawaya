<?php

namespace App\Support;

use App\Enums\Locale;
use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * "Log in as": an administrator using an employee's account. The session is
 * signed in as the employee (their permissions, their screens); this state
 * remembers who the administrator really is, so every action can be recorded
 * against both and the administrator can go back.
 *
 * Who may do it is decided here, in one place (`allows`). The switching is done
 * by App\Actions\Users\StartImpersonation and StopImpersonation, and every
 * request is checked by App\Http\Middleware\HandleImpersonation.
 */
class Impersonation
{
    public const string SESSION_KEY = 'impersonation';

    /**
     * Whether this administrator may log in as this user: never as themselves,
     * another administrator, or a deactivated or archived account, and never on
     * top of another impersonation.
     */
    public static function allows(User $actor, User $target): bool
    {
        return self::state() === null
            && $actor->is_active
            && $actor->isAdmin()
            && ! $actor->is($target)
            && self::canBeUsed($target);
    }

    /**
     * Whether an account may be impersonated at all (checked again on every request).
     */
    public static function canBeUsed(User $target): bool
    {
        return $target->is_active && ! $target->trashed() && ! $target->isAdmin();
    }

    public static function begin(Session $session, User $admin, User $target): void
    {
        $session->put(self::SESSION_KEY, [
            'impersonator_id' => $admin->id,
            'impersonator_name' => $admin->name,
            'user_id' => $target->id,
            'fingerprint' => self::fingerprint($admin),
            'locale' => null,
        ]);
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    /**
     * The current request's impersonation, if any.
     *
     * @return array{impersonator_id: int, impersonator_name: string, user_id: int, fingerprint: string, locale: string|null}|null
     */
    public static function state(): ?array
    {
        $request = request();

        if (! $request->hasSession()) {
            return null;
        }

        /** @var array{impersonator_id: int, impersonator_name: string, user_id: int, fingerprint: string, locale: string|null}|null $state */
        $state = $request->session()->get(self::SESSION_KEY);

        return $state;
    }

    public static function isActive(): bool
    {
        return self::state() !== null;
    }

    /**
     * The administrator behind the current session, only while they still may
     * go back: an active administrator whose password hasn't changed since.
     */
    public static function trustedImpersonator(): ?User
    {
        $state = self::state();
        $admin = $state === null ? null : User::query()->find($state['impersonator_id']);

        if ($admin === null || ! $admin->is_active || ! $admin->isAdmin()) {
            return null;
        }

        return hash_equals($state['fingerprint'], self::fingerprint($admin)) ? $admin : null;
    }

    /**
     * Changes when the administrator's password does, which ends the impersonation.
     */
    public static function fingerprint(User $admin): string
    {
        return hash_hmac('sha256', $admin->password, (string) config('app.key'));
    }

    /**
     * A language chosen while impersonating. It lives in the session only: the
     * employee's saved language is theirs.
     */
    public static function locale(): ?Locale
    {
        return Locale::tryFrom((string) (self::state()['locale'] ?? ''));
    }

    public static function rememberLocale(Locale $locale): void
    {
        if (self::isActive()) {
            request()->session()->put(self::SESSION_KEY.'.locale', $locale->value);
        }
    }
}
