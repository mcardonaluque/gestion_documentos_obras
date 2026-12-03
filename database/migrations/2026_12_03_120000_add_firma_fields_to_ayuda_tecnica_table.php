<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos de seguimiento del envío a firma de la petición de ayuda técnica.
 *
 * Guardan el PDF definitivo aportado, su tipo documental NIMBUS y la traza de
 * la petición de firma en el Tramitador (id y fecha de solicitud). La cadena
 * de firmantes no se persiste localmente: se remite a NIMEXP en el envío.
 */
return new class extends Migration
{
    protected $connection = 'Obras';

    public function up(): void
    {
        Schema::table('Ayuda_Tecnica', function (Blueprint $table): void {
            $table->string('archivo_peticion', 1000)->nullable();
            $table->string('tipo_documental_peticion', 50)->nullable();
            $table->string('id_peticion_firma', 100)->nullable()->index();
            $table->dateTime('fecha_solicitud_firma')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('Ayuda_Tecnica', function (Blueprint $table): void {
            $table->dropIndex(['id_peticion_firma']);
            $table->dropColumn([
                'archivo_peticion',
                'tipo_documental_peticion',
                'id_peticion_firma',
                'fecha_solicitud_firma',
            ]);
        });
    }
};
