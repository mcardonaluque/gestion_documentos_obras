<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relaciona una subsanación con sus documentos objeto y aportados.
 *
 * Permite varias solicitudes por documento, varios documentos objeto por
 * solicitud y varios aportes por solicitud. El estado de validez identifica
 * qué aportes forman parte del expediente electrónico; SQL Server usa índices
 * simples y no aplica cascadas físicas para evitar rutas de borrado múltiples.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('subsanacion_documentos')) {
            return;
        }

        Schema::create('subsanacion_documentos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('subsanacion_id');
            $table->string('documento_id', 255);
            $table->string('rol', 20);
            $table->string('sustituye_documento_id', 255)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->dateTime('fecha_validacion')->nullable();
            $table->unsignedBigInteger('validado_por')->nullable();
            $table->timestamps();

            $table->unique(['subsanacion_id', 'documento_id', 'rol'], 'uq_subsanacion_documento_rol');
            $table->index(['subsanacion_id', 'rol', 'estado'], 'subsanacion_documentos_estado_idx');
            $table->index('documento_id');
            $table->index('sustituye_documento_id');
        });

        DB::connection('Obras')->unprepared("
            INSERT INTO subsanacion_documentos
                (subsanacion_id, documento_id, rol, sustituye_documento_id, estado, fecha_validacion, validado_por, created_at, updated_at)
            SELECT id, documento_id, 'objeto', NULL, 'validado', fecha_subsanacion, NULL, created_at, updated_at
            FROM subsanaciones
            WHERE documento_id IS NOT NULL
        ");

        DB::connection('Obras')->unprepared("
            INSERT INTO subsanacion_documentos
                (subsanacion_id, documento_id, rol, sustituye_documento_id, estado, fecha_validacion, validado_por, created_at, updated_at)
            SELECT id, documento_subsanacion_id, 'aportado', documento_id, 'validado', fecha_subsanacion, NULL, created_at, updated_at
            FROM subsanaciones
            WHERE documento_subsanacion_id IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('subsanacion_documentos');
    }
};
