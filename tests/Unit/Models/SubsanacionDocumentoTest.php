<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\SubsanacionDocumento;
use PHPUnit\Framework\TestCase;

/**
 * Comprueba las reglas básicas de validez de documentos aportados.
 */
class SubsanacionDocumentoTest extends TestCase
{
    public function test_un_aporte_validado_identifica_expediente_electronico(): void
    {
        $relacion = new SubsanacionDocumento;
        $relacion->rol = SubsanacionDocumento::ROL_APORTADO;
        $relacion->estado = SubsanacionDocumento::ESTADO_VALIDADO;

        $this->assertTrue($relacion->esValidoParaExpedienteElectronico());
    }

    public function test_un_aporte_pendiente_no_forma_parte_del_expediente_electronico(): void
    {
        $relacion = new SubsanacionDocumento;
        $relacion->rol = SubsanacionDocumento::ROL_APORTADO;
        $relacion->estado = SubsanacionDocumento::ESTADO_PENDIENTE;

        $this->assertFalse($relacion->esValidoParaExpedienteElectronico());
    }

    public function test_un_documento_objeto_no_forma_parte_como_aporte_electronico(): void
    {
        $relacion = new SubsanacionDocumento;
        $relacion->rol = SubsanacionDocumento::ROL_OBJETO;
        $relacion->estado = SubsanacionDocumento::ESTADO_VALIDADO;

        $this->assertFalse($relacion->esValidoParaExpedienteElectronico());
    }
}
