<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Documentos;

use App\Services\Documentos\SolicitudDocumentacionInicioService;
use PHPUnit\Framework\TestCase;

/**
 * Comprueba la lectura segura de documentos solicitados almacenados en la descripción.
 */
class SolicitudDocumentacionInicioServiceTest extends TestCase
{
    public function test_decodifica_ids_validos_sin_duplicados(): void
    {
        $descripcion = json_encode([
            'tipo' => 'solicitud_documentacion_inicio',
            'documentos' => [12, 7, 12, '8'],
        ], JSON_THROW_ON_ERROR);

        $this->assertSame([7, 8, 12], SolicitudDocumentacionInicioService::decodeIdsFromDescription($descripcion));
    }

    public function test_rechaza_descripcion_de_otro_tipo(): void
    {
        $descripcion = json_encode([
            'tipo' => 'otro_tipo',
            'documentos' => [12],
        ], JSON_THROW_ON_ERROR);

        $this->assertSame([], SolicitudDocumentacionInicioService::decodeIdsFromDescription($descripcion));
    }

    public function test_rechaza_json_invalido(): void
    {
        $this->assertSame([], SolicitudDocumentacionInicioService::decodeIdsFromDescription('{'));
    }
}
