<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DocumentoExpediente;
use App\Models\Subsanacion;
use App\Models\SubsanacionDocumento;
use App\Models\TBestadosdeDocumentos;
use Illuminate\Database\Seeder;

/**
 * Genera datos realistas de prueba para solicitudes y aportes de subsanación.
 *
 * Es idempotente: reconoce los registros creados mediante un motivo marcado
 * para no duplicarlos en ejecuciones posteriores.
 */
class SubsanacionesPruebaSeeder extends Seeder
{
    private const MOTIVO_PREFIJO = '[DATOS PRUEBA SUBSANACIÓN]';

    public function run(): void
    {
        $documentos = DocumentoExpediente::query()
            ->whereNotNull('expediente_id')
            ->where('expediente_id', '<>', '')
            ->orderBy('expediente_id')
            ->orderByDesc('idDocumento')
            ->get()
            ->groupBy('expediente_id');

        if ($documentos->isEmpty()) {
            $this->command->warn('No existen documentos de expediente para generar subsanaciones.');

            return;
        }

        $estadoId = (int) (TBestadosdeDocumentos::query()
            ->whereIn('nombre', ['Aprobado', 'Nuevo', 'Pendiente'])
            ->value('id') ?? 1);

        $creadas = 0;
        $aportesCreados = 0;
        $expedientesProcesados = 0;

        foreach ($documentos as $expedienteId => $documentosExpediente) {
            if ($expedientesProcesados >= 8) {
                break;
            }

            $documento = $documentosExpediente->first();

            if (! $documento instanceof DocumentoExpediente) {
                continue;
            }

            $expedientesProcesados++;
            $motivoPendiente = self::MOTIVO_PREFIJO.' Documento pendiente de subsanar';

            $subsanacionPendiente = Subsanacion::query()
                ->where('expediente_id', (string) $expedienteId)
                ->where('motivo_subsanacion', $motivoPendiente)
                ->first();

            if (! $subsanacionPendiente instanceof Subsanacion) {
                $subsanacionPendiente = $this->crearSubsanacion([
                    'expediente_id' => (string) $expedienteId,
                    'documento_id' => (string) $documento->getKey(),
                    'motivo_subsanacion' => $motivoPendiente,
                    'plazo_subsanacion' => 30,
                    'fecha_solicitud_subsanacion' => now()->subDays(5)->toDateString(),
                ]);
                $creadas++;
            }

            $debeTenerAportes = $expedientesProcesados % 2 === 0;

            if (! $debeTenerAportes) {
                continue;
            }

            $motivoResuelta = self::MOTIVO_PREFIJO.' Resolución con varios documentos aportados';

            $subsanacionResuelta = Subsanacion::query()
                ->where('expediente_id', (string) $expedienteId)
                ->where('motivo_subsanacion', $motivoResuelta)
                ->first();

            if (! $subsanacionResuelta instanceof Subsanacion) {
                $subsanacionResuelta = $this->crearSubsanacion([
                    'expediente_id' => (string) $expedienteId,
                    'documento_id' => (string) $documento->getKey(),
                    'motivo_subsanacion' => $motivoResuelta,
                    'plazo_subsanacion' => 45,
                    'fecha_solicitud_subsanacion' => now()->subDays(20)->toDateString(),
                ]);
                $creadas++;
            }

            $cantidadAportesExistentes = $subsanacionResuelta->documentosAportados()->count();

            if ($cantidadAportesExistentes >= 3) {
                continue;
            }

            $faltan = 3 - $cantidadAportesExistentes;

            for ($indice = 1; $indice <= $faltan; $indice++) {
                $estadoAporte = match ($indice) {
                    1 => SubsanacionDocumento::ESTADO_VALIDADO,
                    2 => SubsanacionDocumento::ESTADO_PENDIENTE,
                    default => SubsanacionDocumento::ESTADO_RECHAZADO,
                };

                $aporte = $this->crearDocumentoAportado(
                    $subsanacionResuelta,
                    $documento,
                    $estadoId,
                    $indice,
                );

                SubsanacionDocumento::query()->updateOrCreate(
                    [
                        'subsanacion_id' => $subsanacionResuelta->getKey(),
                        'documento_id' => (string) $aporte->getKey(),
                        'rol' => SubsanacionDocumento::ROL_APORTADO,
                    ],
                    [
                        'sustituye_documento_id' => (string) $documento->getKey(),
                        'estado' => $estadoAporte,
                        'fecha_validacion' => $estadoAporte === SubsanacionDocumento::ESTADO_PENDIENTE
                            ? null
                            : now()->subDays($indice),
                    ],
                );

                $aportesCreados++;
            }

            $subsanacionResuelta->forceFill([
                'documento_subsanacion_id' => (string) $subsanacionResuelta
                    ->documentosAportados()
                    ->where('estado', SubsanacionDocumento::ESTADO_VALIDADO)
                    ->value('documento_id'),
                'fecha_subsanacion' => now()->subDays(3)->toDateString(),
            ])->save();
        }

        $this->command->info("Subsanaciones creadas: {$creadas}");
        $this->command->info("Documentos aportados creados: {$aportesCreados}");
    }

    /**
     * Crea una subsanación asignando manualmente su clave, ya que la tabla
     * heredada no usa una columna identity en SQL Server.
     *
     * @param  array<string, mixed>  $data
     */
    private function crearSubsanacion(array $data): Subsanacion
    {
        $subsanacion = new Subsanacion;
        $subsanacion->incrementing = false;

        Subsanacion::withoutEvents(function () use ($subsanacion, $data): void {
            $subsanacion->forceFill([
                ...$data,
                'id' => ((int) (Subsanacion::query()->max('id') ?? 0)) + 1,
            ]);
            $subsanacion->fillDatosObraDesdeDocumento();
            $subsanacion->save();
        });

        if (filled($subsanacion->documento_id)) {
            SubsanacionDocumento::query()->updateOrCreate(
                [
                    'subsanacion_id' => $subsanacion->getKey(),
                    'documento_id' => (string) $subsanacion->documento_id,
                    'rol' => SubsanacionDocumento::ROL_OBJETO,
                ],
                [
                    'estado' => SubsanacionDocumento::ESTADO_VALIDADO,
                ],
            );
        }

        return $subsanacion;
    }

    private function crearDocumentoAportado(
        Subsanacion $subsanacion,
        DocumentoExpediente $documentoObjeto,
        int $estadoId,
        int $indice,
    ): DocumentoExpediente {
        $nextId = ((int) (DocumentoExpediente::query()->max('idDocumento') ?? 0)) + 1;

        $descripciones = [
            'Aporte válido de subsanación',
            'Aporte pendiente de validación',
            'Aporte rechazado de subsanación',
        ];

        $aporte = new DocumentoExpediente;
        $aporte->incrementing = false;

        DocumentoExpediente::withoutEvents(function () use (
            $aporte,
            $subsanacion,
            $documentoObjeto,
            $estadoId,
            $nextId,
            $indice,
            $descripciones,
        ): void {
            $descripcion = '[DATOS PRUEBA] '.$descripciones[$indice - 1];

            $payload = DocumentoExpediente::applyExpedienteDefaults([
                'expediente_id' => $subsanacion->expediente_id,
                'Codigo_Plan' => $documentoObjeto->Codigo_Plan ?? $documentoObjeto->cod_plan,
                'referencia' => $documentoObjeto->referencia,
                'subreferencia' => $documentoObjeto->subreferencia,
                'ao_ejecucion' => $documentoObjeto->ao_ejecucion,
                'descripcion' => $descripcion,
                'nombre_documento' => $descripcion,
                'fechaincorporacion' => now()->subDays(10 - $indice)->toDateString(),
                'cod_documento' => $documentoObjeto->cod_documento,
                'estado' => $estadoId,
                'team_id' => $subsanacion->team_id,
                'fase' => $documentoObjeto->fase,
                'codigo_estado_obra' => $documentoObjeto->codigo_estado_obra,
                'archivo' => 'documentos-expedientes/prueba-subsanacion-'.$nextId.'.pdf',
                'csv' => 'CSV-PRUEBA-SUB-'.$nextId,
            ]);

            $aporte->forceFill([
                ...$payload,
                'idDocumento' => $nextId,
                'nsecuencia' => DocumentoExpediente::nextSequenceForExpediente($subsanacion->expediente_id),
            ]);
            $aporte->save();
        });

        return $aporte;
    }
}
