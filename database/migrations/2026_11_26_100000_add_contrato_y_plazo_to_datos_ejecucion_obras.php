<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del contrato en la ficha de ejecución de la obra.
 *
 * - FechaContrato: fecha de firma del contrato. Se copia desde la contratación
 *   (PendienteContratacionObras) o la cesión al Ayuntamiento (ObrasCedidas).
 * - PlazoEjecucion / UnidadPlazoEjecucion: plazo de ejecución fijado en la
 *   contratación (d = días, m = meses, a = años). Cuenta desde la fecha de
 *   inicio del acta de replanteo.
 */
return new class extends Migration
{
    protected $connection = 'Obras';

    private const TABLA = 'Datos_Ejecucion_Obras';

    public function up(): void
    {
        Schema::connection($this->connection)->table(self::TABLA, function (Blueprint $table): void {
            if (! Schema::connection($this->connection)->hasColumn(self::TABLA, 'FechaContrato')) {
                $table->dateTime('FechaContrato')->nullable();
            }

            if (! Schema::connection($this->connection)->hasColumn(self::TABLA, 'PlazoEjecucion')) {
                $table->decimal('PlazoEjecucion', 6, 1)->nullable();
            }

            if (! Schema::connection($this->connection)->hasColumn(self::TABLA, 'UnidadPlazoEjecucion')) {
                $table->char('UnidadPlazoEjecucion', 1)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table(self::TABLA, function (Blueprint $table): void {
            $table->dropColumn(['FechaContrato', 'PlazoEjecucion', 'UnidadPlazoEjecucion']);
        });
    }
};
