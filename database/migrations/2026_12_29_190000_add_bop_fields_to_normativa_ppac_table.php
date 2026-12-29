<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Añade al registro del Plan Provincial el número y la fecha del BOP.
 *
 * Los campos permiten identificar la publicación oficial vinculada a la
 * normativa PPAC. SQL Server almacena la fecha como smalldatetime, igual que
 * el resto de fechas administrativas de la tabla.
 */
return new class extends Migration
{
    private const TABLA = 'NormativaPPAC';

    public function up(): void
    {
        if (! Schema::connection('Obras')->hasTable(self::TABLA)) {
            return;
        }

        if (! Schema::connection('Obras')->hasColumn(self::TABLA, 'bop')) {
            DB::connection('Obras')->statement(
                'ALTER TABLE [NormativaPPAC] ADD [bop] nvarchar(50) NULL'
            );
        }

        if (! Schema::connection('Obras')->hasColumn(self::TABLA, 'fecha_bod')) {
            DB::connection('Obras')->statement(
                'ALTER TABLE [NormativaPPAC] ADD [fecha_bod] smalldatetime NULL'
            );
        }
    }

    public function down(): void
    {
        if (! Schema::connection('Obras')->hasTable(self::TABLA)) {
            return;
        }

        if (Schema::connection('Obras')->hasColumn(self::TABLA, 'fecha_bod')) {
            DB::connection('Obras')->statement(
                'ALTER TABLE [NormativaPPAC] DROP COLUMN [fecha_bod]'
            );
        }

        if (Schema::connection('Obras')->hasColumn(self::TABLA, 'bop')) {
            DB::connection('Obras')->statement(
                'ALTER TABLE [NormativaPPAC] DROP COLUMN [bop]'
            );
        }
    }
};
