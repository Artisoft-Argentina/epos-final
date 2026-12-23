<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Registra en el registro de actividad las altas, ediciones y bajas del modelo, solo con los campos
 * de ACTIVITY_FIELDS que cambiaron. Nunca se listan acá contraseñas, tokens ni claves.
 *
 * El modelo define ACTIVITY_LOG (módulo), ACTIVITY_FIELDS y activityLabel().
 */
trait RecordsActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(static::ACTIVITY_LOG)
            ->logOnly(static::ACTIVITY_FIELDS)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function tapActivity(Activity $activity, string $eventName): void
    {
        $activity->properties = $activity->properties->put('label', $this->activityLabel());
    }

    abstract public function activityLabel(): string;
}
