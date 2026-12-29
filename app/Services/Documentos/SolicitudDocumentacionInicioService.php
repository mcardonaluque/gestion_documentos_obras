<?php

declare(strict_types=1);

namespace App\Services\Documentos;

use App\Models\DatosDeInicioDeObras;
use App\Models\DocumentoExpediente;
use App\Models\DocumentoGenerico;
use App\Models\TBestadosdeDocumentos;
use App\Services\NotificationService;

/**
 * Gestiona solicitudes de documentación de la fase inicial sin crear tablas nuevas.
 *
 * Cada solicitud se registra como un DocumentoExpediente cuyo tipo genérico es
 * «Solicitud inicial de documentación». Los IDs de documentos seleccionados se
 * conservan en la descripción como JSON para que puedan consultarse al incorporar
 * la documentación aportada por el ayuntamiento.
 */
final class SolicitudDocumentacionInicioService
{
    public function getSolicitudGenerico(): ?DocumentoGenerico
    {
        return DocumentoGenerico::query()
            ->where(function ($query): void {
                $query->where('cod_documento', 'SOLICITUD_INICIAL')
                    ->orWhereRaw("UPPER(LTRIM(RTRIM(COALESCE(nombre, '')))) LIKE ?", ['%SOLICITUD%INICIAL%DOCUMENTACI%']);
            })
            ->first();
    }

    /**
     * Devuelve los documentos genéricos aplicables a inicio o a todas las fases.
     *
     * @return array<int|string, string>
     */
    public function getOpcionesDocumentosInicio(?int $solicitudGenericoId = null): array
    {
        $query = DocumentoGenerico::query()
            ->where(function ($query): void {
                $query->whereIn('fase_doc', ['INI', 'PPR', 'ALL', 'INICIO', 'PROYECTO'])
                    ->orWhereRaw("UPPER(LTRIM(RTRIM(COALESCE(fase_doc, '')))) LIKE ?", ['%INICI%'])
                    ->orWhereRaw("UPPER(LTRIM(RTRIM(COALESCE(fase_doc, '')))) LIKE ?", ['%PROYECT%']);
            })
            ->orderBy('nombre');

        if ($solicitudGenericoId !== null) {
            $query->whereKeyNot($solicitudGenericoId);
        }

        return $query->pluck('nombre', 'id')->all();
    }

    /**
     * Crea el documento de solicitud inicial y notifica al ayuntamiento.
     *
     * @param  array<int, int|string>  $documentoIds
     */
    public function crearSolicitud(DatosDeInicioDeObras $obra, array $documentoIds): DocumentoExpediente
    {
        $solicitudGenerico = $this->getSolicitudGenerico();

        if ($solicitudGenerico === null) {
            throw new \RuntimeException('No existe el documento genérico «Solicitud inicial de documentación».');
        }

        $ids = array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $documentoIds,
        )));

        if ($ids === []) {
            throw new \InvalidArgumentException('Debe seleccionar al menos un documento.');
        }

        $descripcion = json_encode([
            'tipo' => 'solicitud_documentacion_inicio',
            'documentos' => $ids,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $estadoId = (int) (TBestadosdeDocumentos::query()
            ->whereIn('nombre', ['Nuevo', 'Pendiente'])
            ->value('id') ?? 1);

        $expedienteId = (string) $obra->expediente_id;
        $nuevoDocumento = new DocumentoExpediente;
        $nuevoDocumento->incrementing = false;

        DocumentoExpediente::withoutEvents(function () use (
            $nuevoDocumento,
            $solicitudGenerico,
            $obra,
            $expedienteId,
            $descripcion,
            $estadoId,
        ): void {
            $nuevoDocumento->forceFill([
                'idDocumento' => ((int) (DocumentoExpediente::query()->max('idDocumento') ?? 0)) + 1,
                'Codigo_Plan' => $obra->Codigo_Plan,
                'cod_plan' => $obra->Codigo_Plan,
                'referencia' => $obra->numero_obra ?? $obra->referencia,
                'subreferencia' => $obra->subreferecnia ?? $obra->subreferencia,
                'ao_ejecucion' => $obra->ao_ejecucion,
                'expediente_id' => $expedienteId,
                'fechaincorporacion' => now()->toDateString(),
                'cod_documento' => $solicitudGenerico->getKey(),
                'estado' => $estadoId,
                'descripcion' => $descripcion,
                'nombre_documento' => $solicitudGenerico->nombre,
                'fase' => $solicitudGenerico->fase_doc ?: 'PPR',
                'codigo_estado_obra' => $obra->codigo_estado_obra,
                'nsecuencia' => DocumentoExpediente::nextSequenceForExpediente($expedienteId),
                'team_id' => $obra->team_id,
                'destino' => $solicitudGenerico->cod_destino,
                'procedencia' => $solicitudGenerico->cod_origen,
            ]);
            $nuevoDocumento->save();
        });

        NotificationService::sendByTargets(
            title: 'Solicitud inicial de documentación',
            message: 'Se han solicitado documentos de la fase inicial del proyecto.',
            type: 'warning',
            teamId: is_numeric($obra->team_id) ? (int) $obra->team_id : null,
            data: [
                'expediente_id' => $expedienteId,
                'documento_id' => $nuevoDocumento->getKey(),
            ],
        );

        return $nuevoDocumento;
    }

    /**
     * Recupera los IDs seleccionados en todas las solicitudes del expediente.
     *
     * @return list<int>
     */
    public function getIdsSolicitados(string $expedienteId): array
    {
        $solicitudGenerico = $this->getSolicitudGenerico();

        if ($solicitudGenerico === null) {
            return [];
        }

        $ids = [];

        foreach (DocumentoExpediente::query()
            ->where('expediente_id', $expedienteId)
            ->where('cod_documento', $solicitudGenerico->getKey())
            ->orderByDesc('idDocumento')
            ->pluck('descripcion') as $descripcion) {
            foreach (self::decodeIdsFromDescription((string) $descripcion) as $id) {
                $ids[$id] = $id;
            }
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Extrae de forma segura los IDs seleccionados de una descripción de solicitud.
     *
     * @return list<int>
     */
    public static function decodeIdsFromDescription(string $descripcion): array
    {
        $payload = json_decode($descripcion, true);

        if (! is_array($payload) || ($payload['tipo'] ?? null) !== 'solicitud_documentacion_inicio') {
            return [];
        }

        $ids = [];

        foreach (($payload['documentos'] ?? []) as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        ksort($ids);

        return array_values($ids);
    }

    /**
     * Construye opciones para incorporar un documento solicitado.
     *
     * @return array<int|string, string>
     */
    public function getOpcionesSolicitadas(string $expedienteId): array
    {
        $ids = $this->getIdsSolicitados($expedienteId);

        if ($ids === []) {
            return [];
        }

        $nombres = DocumentoGenerico::query()
            ->whereIn('id', $ids)
            ->pluck('nombre', 'id')
            ->all();

        $yaIncorporados = DocumentoExpediente::query()
            ->where('expediente_id', $expedienteId)
            ->whereIn('cod_documento', $ids)
            ->pluck('cod_documento')
            ->map(static fn (mixed $id): int => (int) $id)
            ->flip()
            ->all();

        $opciones = [];

        foreach ($ids as $id) {
            $nombre = trim((string) ($nombres[$id] ?? 'Documento '.$id));
            $opciones[$id] = isset($yaIncorporados[$id])
                ? $nombre.' (Ya incorporado)'
                : $nombre;
        }

        return $opciones;
    }
}
