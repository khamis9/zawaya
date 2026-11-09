<?php

namespace App\Http\Controllers;

use App\Actions\Preforms\CancelPreform;
use App\Actions\Preforms\RestoreCancelledPreform;
use App\Enums\PreformStatus;
use App\Http\Requests\CancelPreformRequest;
use App\Models\Preform;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;

/**
 * Cancelling a preform and bringing it back. Kept apart from the rest of the
 * module so it can be removed cleanly if the client doesn't want it.
 */
class PreformCancellationController extends Controller
{
    public function store(CancelPreformRequest $request, Preform $preform): RedirectResponse
    {
        if (! $preform->status->isEditable()) {
            Toast::error('preforms.cancellation.not_allowed');

            return back();
        }

        CancelPreform::handle($preform, (string) $request->validated('reason'), $request->user());

        Toast::success('preforms.cancellation.cancelled', ['number' => $preform->displayNumber()]);

        return back();
    }

    public function destroy(Preform $preform): RedirectResponse
    {
        if ($preform->status !== PreformStatus::Cancelled) {
            Toast::error('preforms.cancellation.not_cancelled');

            return back();
        }

        RestoreCancelledPreform::handle($preform);

        Toast::success('preforms.cancellation.restored', ['number' => $preform->displayNumber()]);

        return back();
    }
}
