<?php

declare(strict_types=1);

namespace App\Filament\Ayuntamientos\Resources\Expedientes\Pages;

use App\Filament\Ayuntamientos\Resources\Documentoexpedientes\DocumentoexpedienteResource;
use App\Filament\Ayuntamientos\Resources\Expedientes\ExpedienteResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

/** Página de consulta (solo lectura) de un expediente del panel de ayuntamientos. */
class ViewExpediente extends ViewRecord
{
    protected static string $resource = ExpedienteResource::class;

    /**
     * Ofrece la incorporación de un documento al expediente que se está consultando.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('anadir_documento')
                ->label('Añadir documento')
                ->icon('heroicon-o-document-plus')
                ->color('success')
                ->visible(fn (): bool => DocumentoexpedienteResource::canCreate())
                ->url(fn (): string => DocumentoexpedienteResource::getUrl('create', [
                    'expediente_id' => $this->getRecord()->expediente_id,
                ])),
        ];
    }
}
