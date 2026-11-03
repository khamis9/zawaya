<?php

namespace App\Http\Controllers;

use App\Http\Middleware\HandleLocale;
use App\Http\Requests\UpdateLocaleRequest;
use Illuminate\Http\RedirectResponse;

class LocaleController extends Controller
{
    /**
     * Switch the interface language, saving it on the user when signed in.
     */
    public function update(UpdateLocaleRequest $request): RedirectResponse
    {
        $locale = $request->locale();

        $request->user()?->update(['locale' => $locale]);

        $request->session()->put(HandleLocale::SESSION_KEY, $locale->value);

        return back();
    }
}
