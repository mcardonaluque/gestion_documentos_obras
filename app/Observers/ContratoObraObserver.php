<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Ejecucion\PlazoEjecucionService;
use Illuminate\Database\Eloquent\Model;

/**
 * Contratación (PendienteContratacionObra) y cesión al Ayuntamiento
 * (ObraCedida): al grabar la fecha de firma del contrato (FechaContrato) se
 * copia a la ficha de ejecución de la obra (Datos_Ejecucion_Obras).
 */
final class ContratoObraObserver
{
    public function __construct(private readonly PlazoEjecucionService $service)
    {
    }

    public function saved(Model $contrato): void
    {
        if (! $contrato->wasRecentlyCreated && ! $contrato->wasChanged('FechaContrato')) {
            return;
        }

        $this->service->sincronizarContrato(
            (string) $contrato->getAttribute('expediente_id'),
            $contrato->getAttribute('FechaContrato'),
        );
    }
}
