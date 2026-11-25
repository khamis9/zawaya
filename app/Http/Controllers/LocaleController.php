<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleLocale;
use App\Http\Requests\UpdateLocaleRequest;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /**
     * Switch the interface language, saving it on the user when signed in. An
     * impersonating administrator changes only what they see: the employee's
     * saved language stays.
     */
    public function update(UpdateLocaleRequest $request): RedirectResponse
    {
        $locale = $request->locale();

        if (Impersonation::isActive()) {
            Impersonation::rememberLocale($locale);
        } else {
            $request->user()?->update(['locale' => $locale]);
        }

        $request->session()->put(HandleLocale::SESSION_KEY, $locale->value);

        return back();
    }
}
