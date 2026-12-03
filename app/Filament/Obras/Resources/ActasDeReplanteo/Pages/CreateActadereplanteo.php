<?php

namespace App\Filament\Obras\Resources\ActasDeReplanteo\Pages;

use App\Filament\Obras\Resources\ActasDeReplanteo\ActasdereplanteoResource;
use App\Filament\Support\Concerns\NotifiesAndValidatesDates;
use App\Models\actadereplanteo;
use App\Models\DatosEjecucionObras;
use App\Models\Expediente;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Página de creación de actas de replanteo.
 *
 * Al crear el acta garantiza, en la misma transacción, que exista el registro
 * de Datos_Ejecucion_Obras del expediente: si no existe lo crea rellenando los
 * datos de la obra (plan, número de obra, subreferencia y año de ejecución)
 * desde el expediente, además del team y los indicadores del acta.
 */
class CreateActadereplanteo extends CreateRecord
{
    use NotifiesAndValidatesDates;

    protected static string $resource = ActasdereplanteoResource::class;

    /**
     * Crea el acta y, si falta, el registro de ejecución del expediente.
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::connection('Obras')->transaction(function () use ($data): actadereplanteo {
            $expedienteId = trim((string) ($data['expediente_id'] ?? ''));

            if (actadereplanteo::query()->whereKey($expedienteId)->exists()) {
                throw ValidationException::withMessages([
                    'data.expediente_id' => 'Ya existe un acta de replanteo para este expediente.',
                ]);
            }

            $ejecucion = DatosEjecucionObras::query()->find($expedienteId)
                ?? $this->crearDatosEjecucion($expedienteId, $data);

            // El acta hereda el team de la ejecución/expediente si no se informó.
            $data['team_id'] = $data['team_id'] ?? $ejecucion->team_id;

            return actadereplanteo::query()->create($data);
        });
    }

    /**
     * Crea el registro de Datos_Ejecucion_Obras con los datos de la obra del
     * expediente (plan, obra, subreferencia, año, team) y los indicadores del acta.
     *
     * @param  array<string, mixed>  $data  Datos del formulario del acta.
     */
    private function crearDatosEjecucion(string $expedienteId, array $data): DatosEjecucionObras
    {
        $expediente = Expediente::query()
            ->where('expediente_id', $expedienteId)
            ->first();

        if (! $expediente instanceof Expediente) {
            throw ValidationException::withMessages([
                'data.expediente_id' => 'No existe el expediente indicado; no se pueden crear los datos de ejecución.',
            ]);
        }

        // Misma cadena defensiva que DocumentoExpediente::applyExpedienteDefaults().
        $codigoPlan = trim((string) ($expediente->codigo_plan ?? ''));
        $numeroObra = $expediente->numero_obra ?? $expediente->referencia;
        $subreferencia = $expediente->subreferecnia ?? $expediente->subreferencia ?? 0;
        $aoEjecucion = $expediente->ao_ejecucion;

        if ($codigoPlan === '' || ! is_numeric($numeroObra) || ! is_numeric($aoEjecucion)) {
            throw ValidationException::withMessages([
                'data.expediente_id' => 'El expediente no tiene completos el plan, el número de obra o el año de ejecución.',
            ]);
        }

        $ejecucion = new DatosEjecucionObras;
        // El modelo no define $fillable: alta automatizada con forceFill.
        $ejecucion->forceFill([
            'expediente_id' => $expedienteId,
            'Codigo_Plan' => $codigoPlan,
            'numero_obra' => (int) $numeroObra,
            'subreferencia' => (int) (is_numeric($subreferencia) ? $subreferencia : 0),
            'ao_ejecucion' => (int) $aoEjecucion,
            'team_id' => $expediente->team_id,
            // Columnas NOT NULL: se inician con los indicadores del propio acta.
            'Indicador_Impresion_AR' => (bool) ($data['Indicador_Impresion_AR'] ?? false),
            'Indicador_Recepcion_AR' => (bool) ($data['Indicador_Recepcion_AR'] ?? false),
        ]);
        $ejecucion->save();

        return $ejecucion;
    }
}
