<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class ActivityRecorder
{
    /**
     * Deja constancia de una acción que no es un cambio simple de un modelo (cambio de rol, de contraseña,
     * permisos, unión de clientes). Las propiedades nunca deben llevar contraseñas, tokens ni claves.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function record(string $module, string $description, ?Model $subject = null, array $properties = []): void
    {
        $activity = activity($module)->withProperties($properties);

        if ($subject) {
            $activity->performedOn($subject);
        }

        $activity->log($description);
    }
}
