<?php

namespace App\Http\Controllers;

use App\Actions\Preforms\CancelPreform;
use App\Actions\Preforms\RestoreCancelledPreform;
use App\Enums\PreformStatus;
use App\Http\Requests\CancelPreformRequest;
use App\Models\Preform;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling a preform and bringing it back. Kept apart from the rest of the
 * module so it can be removed cleanly if the client doesn't want it.
 */
class PreformCancellationController extends Controller
{
    public function store(CancelPreformRequest $request, Preform $preform): RedirectResponse
    {
        // Under the row lock: a delivery committed meanwhile (archived) can't
        // then be cancelled, and the other way round.
        $cancelled = DB::transaction(function () use ($request, $preform): bool {
            if (! $preform->refreshLocked()->isEditable()) {
                return false;
            }

            CancelPreform::handle($preform, (string) $request->validated('reason'), $request->user());

            return true;
        });

        if (! $cancelled) {
            Toast::error('preforms.cancellation.not_allowed');

            return back();
        }

        Toast::success('preforms.cancellation.cancelled', ['number' => $preform->displayNumber()]);

        return back();
    }

    public function destroy(Preform $preform): RedirectResponse
    {
        $restored = DB::transaction(function () use ($preform): bool {
            if ($preform->refreshLocked()->status !== PreformStatus::Cancelled) {
                return false;
            }

            RestoreCancelledPreform::handle($preform);

            return true;
        });

        if (! $restored) {
            Toast::error('preforms.cancellation.not_cancelled');

            return back();
        }

        Toast::success('preforms.cancellation.restored', ['number' => $preform->displayNumber()]);

        return back();
    }
}
