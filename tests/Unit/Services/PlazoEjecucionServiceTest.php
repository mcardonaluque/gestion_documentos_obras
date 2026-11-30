<?php

namespace Tests\Unit\Services;

use App\Services\Ejecucion\PlazoEjecucionService;
use Carbon\Carbon;
use Tests\TestCase;

class PlazoEjecucionServiceTest extends TestCase
{
    public function test_calcula_el_fin_contractual_segun_la_unidad_del_plazo(): void
    {
        $service = new PlazoEjecucionService();
        $inicio = Carbon::parse('2026-04-16');

        $this->assertSame('2026-08-16', $service->fechaFinContractual($inicio, '4.0', 'm')?->toDateString());
        $this->assertSame('2026-05-16', $service->fechaFinContractual($inicio, 30, 'd')?->toDateString());
        $this->assertSame('2027-04-16', $service->fechaFinContractual($inicio, 1, 'a')?->toDateString());
        $this->assertSame('2026-05-31', $service->fechaFinContractual($inicio, 1.5, 'm')?->toDateString());
        $this->assertNull($service->fechaFinContractual($inicio, null, 'm'));
    }

    public function test_el_acta_de_replanteo_se_firma_como_maximo_un_mes_despues_del_contrato(): void
    {
        $service = new PlazoEjecucionService();
        $contrato = Carbon::parse('2026-01-31');

        $this->assertNull($service->validarInicioActa(Carbon::parse('2026-01-31'), $contrato));
        $this->assertNull($service->validarInicioActa(Carbon::parse('2026-02-28'), $contrato));
        $this->assertStringContainsString('como máximo un mes', (string) $service->validarInicioActa(Carbon::parse('2026-03-01'), $contrato));
        $this->assertStringContainsString('anterior a la firma', (string) $service->validarInicioActa(Carbon::parse('2026-01-30'), $contrato));
        $this->assertNull($service->validarInicioActa(Carbon::parse('2026-06-01'), null));
    }

    public function test_la_regla_de_formulario_no_valida_una_fecha_de_acta_ya_grabada(): void
    {
        $regla = PlazoEjecucionService::reglaInicioActa(static fn (): string => 'EXP-INEXISTENTE', '2020-01-01 00:00:00');
        $fallos = [];

        $regla('Fecha_Inicio_Acta_Replanteo', '2020-01-01', static function (string $mensaje) use (&$fallos): void {
            $fallos[] = $mensaje;
        });

        $this->assertSame([], $fallos);
    }
}
