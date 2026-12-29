<?php

namespace App\Filament\Resources\Documentoexpedientes\Pages;

use App\Filament\Resources\Documentoexpedientes\DocumentoexpedienteResource;
use App\Filament\Support\Concerns\NotifiesAndValidatesDates;
use App\Models\DocumentoExpediente;
use App\Models\Expediente;
use App\Services\Tramitador\TramitadorApiOperationService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use RuntimeException;
use Throwable;

/**
 * Página de creación de documentos de expediente (panel de administración).
 *
 * Usa el trait NotifiesAndValidatesDates para validar fechas y notificar,
 * y completa los datos por defecto del expediente antes de crear.
 */
class CreateDocumentoexpediente extends CreateRecord
{
    use NotifiesAndValidatesDates;

    protected static string $resource = DocumentoexpedienteResource::class;

    /** Completa los datos con los valores por defecto del expediente antes de crear. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return DocumentoExpediente::applyExpedienteDefaults($data);
    }

    /**
     * Incorpora el documento al expediente electrónico después de grabarlo.
     *
     * Una respuesta fallida no deshace el registro local; se comunica mediante
     * una notificación para permitir corregir o reintentar la integración.
     */
    protected function afterCreate(): void
    {
        /** @var DocumentoExpediente $documento */
        $documento = $this->getRecord();

        try {
            $csv = trim((string) ($documento->csv ?? ''));
            $expedienteId = trim((string) ($documento->expediente_id ?? ''));
            $idUsuarioTramitador = trim((string) (auth()->user()?->id_usuario ?? ''));

            if ($csv === '') {
                throw new RuntimeException('El documento no tiene informado el CSV de incorporación.');
            }

            if ($expedienteId === '') {
                throw new RuntimeException('El documento no tiene expediente asociado.');
            }

            if ($idUsuarioTramitador === '') {
                throw new RuntimeException('El usuario autenticado no tiene informado su ID de usuario Tramitador.');
            }

            $expediente = Expediente::query()
                ->where('expediente_id', $expedienteId)
                ->first();

            $referenceParts = array_filter([
                trim((string) ($documento->Codigo_Plan ?? $expediente?->codigo_plan ?? '')),
                trim((string) ($documento->referencia ?? $expediente?->referencia ?? '')),
                trim((string) ($documento->subreferencia ?? $expediente?->subreferencia ?? '')),
                trim((string) ($documento->ao_ejecucion ?? $expediente?->ao_ejecucion ?? '')),
                trim((string) ($documento->getKey() ?? '')),
            ]);

            $response = app(TramitadorApiOperationService::class)->ejecutar('ICDEXP', [
                'dir3_emisor' => (string) config('tramitador.dir3_emisor'),
                'id_exp' => $expedienteId,
                'ref_emisor' => 'DOC-'.implode('-', $referenceParts),
                'id_usu_tramitador' => $idUsuarioTramitador,
                'csv' => $csv,
            ]);

            if (! $response->successful()) {
                Notification::make()
                    ->title('El documento no pudo incorporarse al Tramitador')
                    ->body(trim((string) ($response->json('message') ?: 'La API rechazó la incorporación.')))
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title('Documento incorporado al Tramitador')
                ->body('La incorporación ICDEXP se realizó correctamente.')
                ->success()
                ->send();
        } catch (Throwable $exception) {
            Notification::make()
                ->title('No se pudo ejecutar ICDEXP')
                ->body($exception->getMessage())
                ->danger()
                ->send();
        }
    }
}
