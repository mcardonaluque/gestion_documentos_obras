<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repara la clave foránea de los parámetros del catálogo API del tramitador.
 *
 * SQL Server conservó la referencia a la tabla histórica
 * `tramitador_api_operaciones_OLD` al reconstruirse el catálogo. La migración
 * enlaza `operacion_id` con la tabla activa sin modificar ni borrar registros.
 */
return new class extends Migration
{
    private const CONSTRAINT = 'FK_tramitador_api_parametros_operaciones';

    private const PARAMETROS_TABLE = 'tramitador_api_parametros';

    private const OPERACIONES_TABLE = 'tramitador_api_operaciones';

    protected $connection = 'Obras';

    /**
     * Garantiza que los parámetros apunten a la tabla de operaciones activa.
     */
    public function up(): void
    {
        $this->repararClaveForanea();
    }

    /**
     * Mantiene la referencia válida al revertir la migración.
     *
     * Restaurar la referencia histórica reintroduciría el error de integridad.
     * El rollback queda así en el estado seguro sin modificar datos.
     */
    public function down(): void
    {
        $this->repararClaveForanea();
    }

    /**
     * Reemplaza la restricción cuando no apunta a la tabla activa.
     */
    private function repararClaveForanea(): void
    {
        if ($this->claveForaneaEsValida()) {
            return;
        }

        $claveForaneaExiste = $this->claveForaneaExiste();

        Schema::table(self::PARAMETROS_TABLE, function (Blueprint $table) use ($claveForaneaExiste): void {
            if ($claveForaneaExiste) {
                $table->dropForeign(self::CONSTRAINT);
            }

            $table->foreign('operacion_id', self::CONSTRAINT)
                ->references('id')
                ->on(self::OPERACIONES_TABLE);
        });
    }

    /**
     * Comprueba que la restricción enlace la columna con la tabla activa.
     */
    private function claveForaneaEsValida(): bool
    {
        foreach (Schema::getForeignKeys(self::PARAMETROS_TABLE) as $foreignKey) {
            if (
                $foreignKey['name'] === self::CONSTRAINT
                && $foreignKey['foreign_table'] === self::OPERACIONES_TABLE
                && $foreignKey['columns'] === ['operacion_id']
                && $foreignKey['foreign_columns'] === ['id']
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Comprueba si ya existe la restricción con el nombre administrado.
     */
    private function claveForaneaExiste(): bool
    {
        foreach (Schema::getForeignKeys(self::PARAMETROS_TABLE) as $foreignKey) {
            if ($foreignKey['name'] === self::CONSTRAINT) {
                return true;
            }
        }

        return false;
    }
};
