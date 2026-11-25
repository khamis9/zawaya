<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;

/**
 * Every entry logged while an administrator is logged in as an employee keeps
 * the employee as causer and also records the real administrator, as the
 * `impersonated_by` property (config/activitylog.php registers this action).
 */
class LogActivityWithImpersonator extends LogActivityAction
{
    protected function beforeActivityLogged(Model $activity): void
    {
        parent::beforeActivityLogged($activity);

        $state = Impersonation::state();

        if ($state === null || ! $activity instanceof Activity) {
            return;
        }

        $activity->properties = collect($activity->properties)->put('impersonated_by', [
            'id' => $state['impersonator_id'],
            'name' => $state['impersonator_name'],
        ]);
    }
}
