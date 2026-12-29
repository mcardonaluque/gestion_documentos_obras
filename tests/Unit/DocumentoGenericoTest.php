<?php

namespace Tests\Unit;

use App\Models\DocumentoGenerico;
use PHPUnit\Framework\TestCase;

class DocumentoGenericoTest extends TestCase
{
    public function test_uses_autoincrementing_primary_key_for_filament_routes(): void
    {
        $model = new DocumentoGenerico;

        $this->assertTrue($model->getIncrementing());
        $this->assertSame('int', $model->getKeyType());
    }

    public function test_normaliza_inicio_y_proyecto_en_fases_separadas(): void
    {
        $this->assertSame('inicio', DocumentoGenerico::normalizePhase('inicio'));
        $this->assertSame('proyecto', DocumentoGenerico::normalizePhase('proyecto'));
        $this->assertSame('inicio', DocumentoGenerico::normalizePhase('Inicio de la obra'));
    }
}
