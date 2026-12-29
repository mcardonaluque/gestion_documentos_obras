<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\DocumentoExpediente;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Comprueba que el origen PDF del documento solo puede resolver archivos dentro
 * del directorio privado configurado.
 */
class DocumentoExpedientePdfSecurityTest extends TestCase
{
    public function test_resuelve_solo_archivos_del_directorio_privado(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('documentos-expedientes/prueba.pdf', '%PDF-1.4');

        $documento = new DocumentoExpediente;
        $documento->archivo = 'documentos-expedientes/prueba.pdf';

        $resolvedPath = $documento->resolvePdfPath();

        $this->assertNotNull($resolvedPath);
        $this->assertFileExists($resolvedPath);
    }

    public function test_rechaza_rutas_fisicas_fuera_del_directorio_documental(): void
    {
        $documento = new DocumentoExpediente;
        $documento->archivo = 'C:\\Windows\\win.ini';

        $this->assertNull($documento->resolvePdfPath());
    }

    public function test_rechaza_urls_en_la_resolucion_fisica(): void
    {
        $documento = new DocumentoExpediente;
        $documento->archivo = 'https://example.test/documento.pdf';

        $this->assertNull($documento->resolvePdfPath());
    }
}
