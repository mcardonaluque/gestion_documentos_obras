<?php

declare(strict_types=1);

namespace App\Services\Ejecucion;

use App\Models\actadereplanteo;
use App\Models\DatosDeInicioDeObras;
use App\Models\DatosEjecucionObras;
use App\Models\NormativaPpac;
use App\Models\PlazoObraActivo;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plazo de ejecución contractual de la obra.
 *
 * Secuencia de trabajo:
 * 1. Contratación (PendienteContratacionObras) o cesión al Ayuntamiento
 *    (ObrasCedidas) graban la fecha de firma del contrato (FechaContrato), que
 *    se copia a Datos_Ejecucion_Obras junto al plazo de ejecución (si aún no lo
 *    tiene, se toma del proyecto: Proyectos.plazo / UnidadPlazo).
 * 2. El acta de replanteo se firma como máximo un mes después del contrato. Su
 *    fecha de inicio marca el comienzo del plazo; la fecha final, si no se
 *    indica, es inicio + plazo de ejecución.
 * 3. Al grabar el acta se actualizan Datos_Ejecucion_Obras, DatosInicioDeObras
 *    (fechas previstas de comienzo, terminación y prórroga) y el plazo activo
 *    de ejecución (PlazosObraActivos) sobre el que se piden las prórrogas.
 *
 * Las copias se hacen con update directo (sin eventos) porque son datos
 * derivados: así no se vuelven a disparar observers ni reglas de fechas.
 */
final class PlazoEjecucionService
{
    /** Meses máximos entre la firma del contrato y el acta de replanteo. */
    public const MESES_MAX_ACTA_TRAS_CONTRATO = 1;

    /**
     * Fuente con la que se marca el plazo activo creado desde el acta. La columna
     * solo admite normativa/prorroga/manual (CHECK en PlazosObraActivos).
     */
    public const FUENTE_ACTA = 'manual';

    private static ?bool $columnasContrato = null;

    /**
     * Fecha fin contractual: inicio + plazo (d = días, m = meses, a = años).
     * Las fracciones de mes se cuentan como días (0,5 meses = 15 días).
     */
    public function fechaFinContractual(CarbonInterface $inicio, float|int|string|null $plazo, ?string $unidad): ?Carbon
    {
        $valor = is_numeric($plazo) ? (float) $plazo : 0.0;

        if ($valor <= 0) {
            return null;
        }

        $fecha = Carbon::parse($inicio)->startOfDay();
        $enteros = (int) floor($valor);
        $dias = (int) round(($valor - $enteros) * 30);

        return match (strtolower(trim((string) $unidad))) {
            'd' => $fecha->addDays((int) round($valor)),
            'a' => $fecha->addYearsNoOverflow($enteros)->addDays((int) round(($valor - $enteros) * 365)),
            default => $fecha->addMonthsNoOverflow($enteros)->addDays($dias),
        };
    }

    /**
     * Comprueba que el acta de replanteo esté entre la firma del contrato y un
     * mes después. Devuelve el mensaje de error o null si es correcta (o si no
     * consta la fecha del contrato).
     */
    public function validarInicioActa(?CarbonInterface $inicioActa, ?CarbonInterface $fechaContrato): ?string
    {
        if ($inicioActa === null || $fechaContrato === null) {
            return null;
        }

        $acta = Carbon::parse($inicioActa)->startOfDay();
        $contrato = Carbon::parse($fechaContrato)->startOfDay();
        $maxima = $contrato->copy()->addMonthsNoOverflow(self::MESES_MAX_ACTA_TRAS_CONTRATO);

        if ($acta->lessThan($contrato)) {
            return 'El acta de replanteo no puede ser anterior a la firma del contrato ('
                . $contrato->format('d/m/Y') . ').';
        }

        if ($acta->greaterThan($maxima)) {
            return 'El acta de replanteo debe firmarse como máximo un mes después del contrato ('
                . $contrato->format('d/m/Y') . '): fecha máxima ' . $maxima->format('d/m/Y') . '.';
        }

        return null;
    }

    /**
     * Regla de formulario (Filament/Laravel) para la fecha de inicio del acta,
     * para que el error se vea en el propio campo. No valida si la fecha no ha
     * cambiado respecto a la grabada (actas históricas).
     *
     * @param Closure(): mixed $expedienteId Devuelve el expediente del acta.
     * @param mixed $fechaGrabada Fecha de inicio ya guardada (edición) o null.
     */
    public static function reglaInicioActa(Closure $expedienteId, mixed $fechaGrabada = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($expedienteId, $fechaGrabada): void {
            $expediente = trim((string) $expedienteId());

            if (blank($value) || $expediente === '') {
                return;
            }

            $fecha = Carbon::parse($value)->startOfDay();

            if (filled($fechaGrabada) && Carbon::parse($fechaGrabada)->startOfDay()->equalTo($fecha)) {
                return;
            }

            $service = app(self::class);
            $error = $service->validarInicioActa($fecha, $service->fechaContrato($expediente));

            if ($error !== null) {
                $fail($error);
            }
        };
    }

    /**
     * Fecha de firma del contrato del expediente: la de la ficha de ejecución
     * o, en su defecto, la más reciente de contratación o cesión.
     */
    public function fechaContrato(string $expedienteId): ?Carbon
    {
        $fechas = [
            DB::connection('Obras')->table('PendienteContratacionObras')->where('expediente_id', $expedienteId)->value('FechaContrato'),
            DB::connection('Obras')->table('ObrasCedidas')->where('expediente_id', $expedienteId)->value('FechaContrato'),
        ];

        if ($this->tieneColumnasContrato()) {
            $fechas[] = DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->value('FechaContrato');
        }

        $fechas = array_values(array_filter($fechas, static fn (mixed $fecha): bool => filled($fecha)));

        if ($fechas === []) {
            return null;
        }

        return collect($fechas)->map(static fn (mixed $fecha): Carbon => Carbon::parse($fecha))->max();
    }

    /**
     * Plazo de ejecución del expediente: el de la ficha de ejecución (contrato)
     * o, si no consta, el del proyecto.
     *
     * @return array{plazo: ?float, unidad: ?string}
     */
    public function plazoContractual(string $expedienteId): array
    {
        if ($this->tieneColumnasContrato()) {
            $ejecucion = DatosEjecucionObras::query()
                ->where('expediente_id', $expedienteId)
                ->first(['PlazoEjecucion', 'UnidadPlazoEjecucion']);

            if ($ejecucion !== null && is_numeric($ejecucion->PlazoEjecucion) && (float) $ejecucion->PlazoEjecucion > 0) {
                return ['plazo' => (float) $ejecucion->PlazoEjecucion, 'unidad' => $ejecucion->UnidadPlazoEjecucion ?: 'm'];
            }
        }

        $proyecto = DB::connection('Obras')->table('Proyectos')
            ->where('expediente_id', $expedienteId)
            ->first(['plazo', 'UnidadPlazo']);

        if ($proyecto !== null && is_numeric($proyecto->plazo) && (float) $proyecto->plazo > 0) {
            return ['plazo' => (float) $proyecto->plazo, 'unidad' => trim((string) $proyecto->UnidadPlazo) ?: 'm'];
        }

        return ['plazo' => null, 'unidad' => null];
    }

    /**
     * Copia la fecha de firma del contrato (desde contratación o cesión) a la
     * ficha de ejecución y, si no tiene plazo, le asigna el del proyecto.
     * Si la obra aún no tiene ficha de ejecución, se crea desde la de inicio.
     */
    public function sincronizarContrato(string $expedienteId, mixed $fechaContrato): void
    {
        if ($expedienteId === '' || ! $this->tieneColumnasContrato()) {
            return;
        }

        $this->asegurarFichaEjecucion($expedienteId);

        $cambios = ['FechaContrato' => self::sqlFecha($fechaContrato)];
        $actual = DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->first(['PlazoEjecucion']);

        if ($actual !== null && ! (is_numeric($actual->PlazoEjecucion) && (float) $actual->PlazoEjecucion > 0)) {
            $plazo = $this->plazoContractual($expedienteId);

            if ($plazo['plazo'] !== null) {
                $cambios['PlazoEjecucion'] = $plazo['plazo'];
                $cambios['UnidadPlazoEjecucion'] = $plazo['unidad'];
            }
        }

        DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->update($cambios);
    }

    /**
     * Antes de guardar el acta: si no tiene fecha final, la calcula con el plazo
     * de ejecución (inicio + plazo).
     */
    public function completarActa(actadereplanteo $acta): void
    {
        if ($acta->Fecha_Inicio_Acta_Replanteo === null || $acta->Fecha_Final_Acta_Replanteo !== null) {
            return;
        }

        $plazo = $this->plazoContractual((string) $acta->expediente_id);
        $fin = $this->fechaFinContractual($acta->Fecha_Inicio_Acta_Replanteo, $plazo['plazo'], $plazo['unidad']);

        if ($fin !== null) {
            $acta->Fecha_Final_Acta_Replanteo = $fin;
        }
    }

    /**
     * Después de guardar el acta: propaga sus fechas a la ficha de ejecución, a
     * la de inicio y al plazo activo de ejecución.
     */
    public function sincronizarActa(actadereplanteo $acta): void
    {
        $expedienteId = (string) $acta->expediente_id;

        if ($expedienteId === '') {
            return;
        }

        $inicio = $acta->Fecha_Inicio_Acta_Replanteo;
        $final = $acta->Fecha_Final_Acta_Replanteo;
        $prorroga = $acta->Fecha_Prorroga_Acta_Replanteo;

        DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->update([
            'Fecha_Inicio_Acta_Replanteo' => self::sqlFecha($inicio),
            'Fecha_Final_Acta_Replanteo' => self::sqlFecha($final),
            'Fecha_Prorroga_Acta_Replanteo' => self::sqlFecha($prorroga),
            'Indicador_Impresion_AR' => $acta->Indicador_Impresion_AR,
            'Indicador_Recepcion_AR' => $acta->Indicador_Recepcion_AR,
        ]);

        DatosDeInicioDeObras::query()->where('expediente_id', $expedienteId)->update([
            'fecha_prev_comienzo_obra' => self::sqlFecha($inicio),
            'fecha_prev_term_obra' => self::sqlFecha($final),
            'fecha_prev_prorroga' => self::sqlFecha($prorroga),
        ]);

        if ($inicio !== null && $final !== null) {
            $this->actualizarPlazoActivo($expedienteId, Carbon::parse($inicio), Carbon::parse($final), $prorroga ? Carbon::parse($prorroga) : null, $acta->team_id);
        }
    }

    /**
     * Refleja una prórroga de ejecución concedida en el acta de replanteo y en
     * las fichas de ejecución e inicio (fecha de prórroga).
     */
    public function registrarProrrogaEjecucion(string $expedienteId, CarbonInterface $nuevoLimite): void
    {
        $fecha = self::sqlFecha(Carbon::parse($nuevoLimite)->startOfDay());

        actadereplanteo::query()->where('expediente_id', $expedienteId)->update(['Fecha_Prorroga_Acta_Replanteo' => $fecha]);
        DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->update(['Fecha_Prorroga_Acta_Replanteo' => $fecha]);
        DatosDeInicioDeObras::query()->where('expediente_id', $expedienteId)->update(['fecha_prev_prorroga' => $fecha]);
    }

    /** Indica si ya se ha ejecutado la migración de las columnas del contrato. */
    public function tieneColumnasContrato(): bool
    {
        return self::$columnasContrato ??= Schema::connection('Obras')->hasColumn('Datos_Ejecucion_Obras', 'FechaContrato');
    }

    /**
     * Crea o actualiza el plazo activo de ejecución desde el acta.
     *
     * - dias_base: días entre inicio y fin contractual (plazo inicial).
     * - Si el plazo ya tenía prórrogas, se conservan los días acumulados.
     * - Si no, una fecha de prórroga del acta posterior al fin cuenta como prórroga.
     */
    private function actualizarPlazoActivo(string $expedienteId, Carbon $inicio, Carbon $final, ?Carbon $prorroga, mixed $teamId): void
    {
        $inicio = $inicio->copy()->startOfDay();
        $final = $final->copy()->startOfDay();
        $diasBase = max(0, (int) $inicio->diffInDays($final, false));

        $plazo = PlazoObraActivo::query()
            ->where('expediente_id', $expedienteId)
            ->where('fase', 'ejecucion')
            ->where('activo', true)
            ->orderByDesc('fecha_fin')
            ->first() ?? new PlazoObraActivo([
                'expediente_id' => $expedienteId,
                'fase' => 'ejecucion',
                'activo' => true,
                'dias_prorroga_acumulados' => 0,
            ]);

        $acumulados = (int) ($plazo->dias_prorroga_acumulados ?? 0);
        $conProrrogas = $plazo->exists && $acumulados > 0;

        if (! $conProrrogas && $prorroga !== null && $prorroga->copy()->startOfDay()->greaterThan($final)) {
            $acumulados = (int) $final->diffInDays($prorroga->copy()->startOfDay());
        }

        $plazo->fill([
            'fecha_inicio' => $inicio,
            'fecha_fin' => $final->copy()->addDays($acumulados),
            'dias_base' => $diasBase,
            'dias_prorroga_acumulados' => $acumulados,
        ]);
        $plazo->fuente_ultima_actualizacion = $acumulados > 0 ? 'prorroga' : self::FUENTE_ACTA;
        $obra = DatosDeInicioDeObras::query()->where('expediente_id', $expedienteId)->first(['ao_ejecucion', 'Codigo_Plan', 'team_id']);
        $plazo->team_id ??= is_numeric($teamId) ? (int) $teamId : ($obra?->team_id !== null ? (int) $obra->team_id : null);

        if ($plazo->normativa_ppac_id === null) {
            $plazo->normativa_ppac_id = NormativaPpac::resolveFor($obra?->ao_ejecucion, $obra?->Codigo_Plan)?->getKey();
        }

        $plazo->save();
    }

    /**
     * Fecha en formato 'Ymd H:i:s': las columnas smalldatetime/datetime de SQL
     * Server con idioma español leen 'Y-m-d' como año-día-mes.
     */
    private static function sqlFecha(mixed $fecha): ?string
    {
        return filled($fecha) ? Carbon::parse($fecha)->format('Ymd H:i:s') : null;
    }

    /** Crea la ficha de ejecución desde la de inicio si todavía no existe. */
    private function asegurarFichaEjecucion(string $expedienteId): void
    {
        if (DatosEjecucionObras::query()->where('expediente_id', $expedienteId)->exists()) {
            return;
        }

        $inicio = DatosDeInicioDeObras::query()->where('expediente_id', $expedienteId)->first();

        if ($inicio === null) {
            return;
        }

        DatosEjecucionObras::query()->insert([
            'expediente_id' => $expedienteId,
            'Codigo_Plan' => $inicio->Codigo_Plan,
            'numero_obra' => $inicio->numero_obra,
            'subreferencia' => $inicio->subreferencia,
            'ao_ejecucion' => $inicio->ao_ejecucion,
            'team_id' => $inicio->team_id,
        ]);
    }
}
