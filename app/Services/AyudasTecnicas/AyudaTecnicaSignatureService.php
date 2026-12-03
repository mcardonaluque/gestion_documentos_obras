<?php

declare(strict_types=1);

namespace App\Services\AyudasTecnicas;

use App\Models\AyudaTecnica;
use App\Models\User;
use App\Services\Tramitador\TramitadorApiClient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Envía a NIMEXP la petición de ayuda técnica (PDF definitivo) y su cadena de firma.
 *
 * El PDF se genera desde la plantilla heredada, se edita e imprime fuera de la
 * aplicación y se adjunta aquí para remitirlo al Tramitador con los firmantes
 * elegidos (Abogado, Jefe del servicio y/o Diputado, en el orden indicado).
 * La traza del envío (id de petición y fecha) se guarda en Ayuda_Tecnica.
 */
final class AyudaTecnicaSignatureService
{
    /**
     * Roles admitidos como firmantes de la petición de ayuda técnica.
     *
     * @var list<string>
     */
    public const ROLES_FIRMANTES = [
        'Abogado',
        'Jefe del servicio',
        'Diputado',
    ];

    /**
     * Remite el PDF de la petición al Tramitador con su cadena de firma.
     *
     * @param  array{archivo: string, tipo_documental?: string|null, firmantes: list<array{id_usuario: string, id_rol: string, tipo_firma: string}>}  $data
     */
    public function requestSignature(AyudaTecnica $ayuda, array $data): void
    {
        if ($ayuda->id_peticion_firma !== null) {
            throw new RuntimeException('La petición de ayuda técnica ya está enviada a firma.');
        }

        $documentPath = Storage::disk('local')->path((string) $data['archivo']);

        if (! is_file($documentPath)) {
            throw new RuntimeException('No se encuentra el PDF de la petición adjuntado.');
        }

        $firmantes = $this->buildFirmantes($data['firmantes'] ?? []);

        $idUsuarioTramitador = trim((string) Auth::user()?->id_usuario);

        if ($idUsuarioTramitador === '') {
            throw new RuntimeException('El usuario que solicita la firma no tiene id_usuario de tramitador.');
        }

        $fileContents = file_get_contents($documentPath);

        if ($fileContents === false) {
            throw new RuntimeException('No se ha podido leer el PDF de la petición adjuntado.');
        }

        $response = TramitadorApiClient::post(sprintf(
            '/%s/exp/%s/nimb',
            config('tramitador.dir3_emisor'),
            rawurlencode((string) $ayuda->expediente_id),
        ), [
            'ref_emisor' => 'AYUDATECNICA-'.$ayuda->expediente_id,
            'concepto' => 'Petición de ayuda técnica',
            'id_usu_tramitador' => $idUsuarioTramitador,
            'documentos' => [
                'contenido' => base64_encode($fileContents),
                'nombre' => basename($documentPath),
                'metadatos' => [
                    'tipo_documental' => $data['tipo_documental'] ?? null,
                ],
            ],
            'firmantes' => $firmantes,
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'NIMEXP rechazó la solicitud de firma: %s',
                (string) ($response->json('message') ?? $response->body()),
            ));
        }

        $idPeticion = $response->json('data.id_peticion');

        if (! is_scalar($idPeticion) || trim((string) $idPeticion) === '') {
            throw new RuntimeException('NIMEXP no devolvió el identificador de la petición de firma.');
        }

        $ayuda->forceFill([
            'archivo_peticion' => (string) $data['archivo'],
            'tipo_documental_peticion' => $data['tipo_documental'] ?? null,
            'id_peticion_firma' => (string) $idPeticion,
            'fecha_solicitud_firma' => now(),
        ])->save();
    }

    /**
     * Valida los firmantes elegidos y construye el payload para NIMEXP.
     *
     * @param  list<array{id_usuario?: string|null, id_rol?: string|null, tipo_firma?: string|null}>  $firmantes
     * @return list<array{id_usu: string, id_rol: string, tipo: string, orden: int}>
     */
    private function buildFirmantes(array $firmantes): array
    {
        if ($firmantes === []) {
            throw new RuntimeException('Debe indicar al menos un firmante.');
        }

        $idUsuarios = collect($firmantes)
            ->map(fn (array $firmante): string => trim((string) ($firmante['id_usuario'] ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $usuariosPorId = User::query()
            ->with('roles')
            ->whereIn(DB::raw('RTRIM(id_usuario)'), $idUsuarios)
            ->get()
            ->keyBy(fn (User $usuario): string => trim((string) $usuario->id_usuario));

        return collect($firmantes)
            ->values()
            ->map(function (array $firmante, int $index) use ($usuariosPorId): array {
                $idUsuario = trim((string) ($firmante['id_usuario'] ?? ''));
                $idRol = trim((string) ($firmante['id_rol'] ?? ''));

                if ($idUsuario === '' || $idRol === '') {
                    throw new RuntimeException('Cada firmante debe tener usuario y rol.');
                }

                if (! in_array($idRol, self::ROLES_FIRMANTES, true)) {
                    throw new RuntimeException(sprintf(
                        'El rol "%s" no está admitido para firmar la petición de ayuda técnica.',
                        $idRol,
                    ));
                }

                $usuario = $usuariosPorId->get($idUsuario);

                if (! $usuario instanceof User) {
                    throw new RuntimeException(sprintf(
                        'No se encuentra el usuario de Tramitador "%s" seleccionado como firmante.',
                        $idUsuario,
                    ));
                }

                if (! $usuario->hasRole($idRol)) {
                    throw new RuntimeException(sprintf(
                        'El usuario seleccionado no tiene asignado el rol NIMBUS "%s".',
                        $idRol,
                    ));
                }

                return [
                    'id_usu' => $idUsuario,
                    'id_rol' => $idRol,
                    'tipo' => (string) ($firmante['tipo_firma'] ?? 'F'),
                    'orden' => $index + 1,
                ];
            })
            ->all();
    }
}
