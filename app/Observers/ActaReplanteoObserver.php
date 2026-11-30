<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\actadereplanteo;
use App\Services\Ejecucion\PlazoEjecucionService;
use Illuminate\Validation\ValidationException;

/**
 * Acta de replanteo: valida su fecha respecto a la firma del contrato y
 * propaga sus fechas a ejecución, inicio y plazo activo.
 *
 * Funciona igual se grabe desde el recurso de actas o desde la ficha de
 * ejecución (relation manager), porque actúa sobre el modelo.
 */
final class ActaReplanteoObserver
{
    public function __construct(private readonly PlazoEjecucionService $service)
    {
    }

    /**
     * Solo valida cuando cambia la fecha de inicio: así las actas históricas
     * que no cumplen la regla del mes se pueden seguir editando.
     */
    public function saving(actadereplanteo $acta): void
    {
        if ($acta->isDirty('Fecha_Inicio_Acta_Replanteo') && $acta->Fecha_Inicio_Acta_Replanteo !== null) {
            $error = $this->service->validarInicioActa(
                $acta->Fecha_Inicio_Acta_Replanteo,
                $this->service->fechaContrato((string) $acta->expediente_id),
            );

            if ($error !== null) {
                throw ValidationException::withMessages(['Fecha_Inicio_Acta_Replanteo' => $error]);
            }
        }

        $this->service->completarActa($acta);
    }

    public function saved(actadereplanteo $acta): void
    {
        $this->service->sincronizarActa($acta);
    }
}
