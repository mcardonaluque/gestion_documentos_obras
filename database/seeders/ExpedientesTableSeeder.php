<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Crea expedientes de prueba idempotentes a partir de fichas de inicio de obra.
 *
 * Toma los metadatos maestros existentes y conserva su municipio, estado,
 * forma de ejecución y equipo. El identificador se reconstruye de forma
 * determinista con plan, número, subreferencia y año.
 */
class ExpedientesTableSeeder extends Seeder
{
    /** Carga hasta 100 expedientes sin introducir valores aleatorios. */
    public function run(): void
    {
        $obras = DB::connection('Obras')
            ->table('DatosInicioDeObras')
            ->whereNotNull('expediente_id')
            ->whereNotNull('Codigo_Plan')
            ->where('Codigo_Plan', '<>', '')
            ->whereNotNull('numero_obra')
            ->whereNotNull('subreferencia')
            ->whereNotNull('ao_ejecucion')
            ->orderBy('expediente_id')
            ->limit(100)
            ->get([
                'Codigo_Plan',
                'numero_obra',
                'subreferencia',
                'ao_ejecucion',
                'nombre_obra1',
                'codigo_estado_obra',
                'municipio',
                'forma_ejecucion',
                'team_id',
            ]);

        $now = Carbon::now();
        $expedientes = $obras
            ->map(fn (object $obra): array => [
                'expediente_id' => self::buildExpedienteId($obra),
                'Codigo_Plan' => trim((string) $obra->Codigo_Plan),
                'ao_ejecucion' => $obra->ao_ejecucion,
                'referencia' => $obra->numero_obra,
                'subreferencia' => $obra->subreferencia,
                'nombre_obra' => $obra->nombre_obra1,
                'cod_estado' => $obra->codigo_estado_obra,
                'cod_estado_help' => $obra->codigo_estado_obra,
                'municipio' => $obra->municipio,
                'forma_ejecucion' => $obra->forma_ejecucion,
                'team_id' => $obra->team_id,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->filter(fn (array $expediente): bool => filled($expediente['expediente_id']))
            ->keyBy('expediente_id')
            ->values()
            ->all();

        if ($expedientes === []) {
            return;
        }

        $expedientesTable = DB::connection('Obras')->table('Expedientes');
        $existingIds = $expedientesTable
            ->whereIn('expediente_id', array_column($expedientes, 'expediente_id'))
            ->pluck('id', 'expediente_id')
            ->all();
        $nextId = (int) $expedientesTable->max('id');

        $expedientes = array_map(
            function (array $expediente) use ($existingIds, &$nextId): array {
                $expedienteId = (string) $expediente['expediente_id'];
                $expediente['id'] = isset($existingIds[$expedienteId])
                    ? (int) $existingIds[$expedienteId]
                    : ++$nextId;

                return $expediente;
            },
            $expedientes,
        );

        $expedientesTable->upsert(
            $expedientes,
            ['expediente_id'],
            [
                'Codigo_Plan',
                'ao_ejecucion',
                'referencia',
                'subreferencia',
                'nombre_obra',
                'cod_estado',
                'cod_estado_help',
                'municipio',
                'forma_ejecucion',
                'team_id',
                'updated_at',
            ],
        );
    }

    /**
     * Compone el identificador estable de una obra.
     *
     * @param  object{Codigo_Plan: mixed, numero_obra: mixed, subreferencia: mixed, ao_ejecucion: mixed}  $obra
     */
    public static function buildExpedienteId(object $obra): string
    {
        return implode('_', [
            trim((string) $obra->Codigo_Plan),
            (string) $obra->numero_obra,
            (string) $obra->subreferencia,
            (string) $obra->ao_ejecucion,
        ]);
    }
}
