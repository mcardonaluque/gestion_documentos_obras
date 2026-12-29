<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call([
            ExpedientesTableSeeder::class,
            DocumentosExpedientesSeeder::class,
            DateValidationRuleSeeder::class,
            FechaHitoCatalogoSeeder::class,
            CatalogoFuncionesComunesSeeder::class,
            CatalogoFuncionesEspecificasSeeder::class,
            CatalogoDuracionProcedimientoSeeder::class,
            CatalogoEfectosSilencioSeeder::class,
            CatalogoTiposDocumentalesSeeder::class,
            CatalogoEstadosElaboracionDocumentoSeeder::class,
            CatalogoTipoFirmasSeeder::class,
            SubsanacionesPruebaSeeder::class,
        ]);

    }
}
