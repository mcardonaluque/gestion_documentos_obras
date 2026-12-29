<?php

namespace App\Filament\Obras\Resources\DatosDeInicioDeObras\RelationManagers;

use App\Filament\Support\SolicitarSubsanacionDocumentoAction;
use App\Models\DatosDeInicioDeObras;
use App\Models\DestinoDeDocumentos;
use App\Models\DocumentoExpediente;
use App\Models\DocumentoGenerico;
use App\Services\Documentos\SolicitudDocumentacionInicioService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Relation manager de los documentos ('documentos') asociados a los datos
 * de inicio de obra: fases documentales con tipo de documento, CSV,
 * registro, estado y destino. Usado por DatosDeInicioDeObrasResource.
 */
class DocumentosRelationManager extends RelationManager
{
    protected static string $relationship = 'documentos';

    public function form(Schema $schema): Schema
    {
        $service = app(SolicitudDocumentacionInicioService::class);
        $expedienteId = (string) ($this->getOwnerRecord()?->expediente_id ?? '');

        return $schema
            ->components([
                TextInput::make('cod_plan')
                    ->required()
                    ->maxLength(45)
                    ->default(fn (): ?string => $this->getOwnerRecord()?->Codigo_Plan),
                TextInput::make('referencia')
                    ->required()
                    ->numeric()
                    ->default(fn () => $this->getOwnerRecord()?->numero_obra ?? $this->getOwnerRecord()?->referencia),
                TextInput::make('subreferencia')
                    ->numeric()
                    ->default(fn () => $this->getOwnerRecord()?->subreferecnia ?? $this->getOwnerRecord()?->subreferencia),
                TextInput::make('ao_ejecucion')
                    ->required()
                    ->numeric()
                    ->default(fn () => $this->getOwnerRecord()?->ao_ejecucion),
                DatePicker::make('fechaincorporacion')
                    ->required(),
                DatePicker::make('fechaHelp'),
                Select::make('documento_solicitado_id')
                    ->label('Documento solicitado')
                    ->helperText('Indica qué documento solicitado incorpora este registro. Los ya incorporados se reutilizan.')
                    ->options($service->getOpcionesSolicitadas($expedienteId))
                    ->searchable()
                    ->preload()
                    ->live()
                    ->visible(fn (): bool => $service->getOpcionesSolicitadas($expedienteId) !== [])
                    ->afterStateUpdated(function ($state, callable $set): void {
                        $set('cod_documento', blank($state) ? null : (int) $state);
                    }),
                Select::make('cod_documento')
                    ->label('Tipo de documento')
                    ->options(fn (): array => DocumentoGenerico::query()
                        ->orderBy('nombre')
                        ->pluck('nombre', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set): void {
                        $documentType = DocumentoGenerico::query()->find($state);

                        $set('destino', $documentType?->cod_destino ?: null);
                        $set('procedencia', $documentType?->cod_origen ?: null);
                    })
                    ->required(),
                TextInput::make('csv')
                    ->maxLength(50)
                    ->default(null),
                TextInput::make('nregistro')
                    ->maxLength(45)
                    ->default(null),
                TextInput::make('nsecuencia')
                    ->numeric()
                    ->default(null),
                Select::make('estado')
                    ->relationship('estados', 'nombre')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('descripcion')
                    ->maxLength(255)
                    ->default(null),
                TextInput::make('nombre_documento')
                    ->label('Nombre del documento')
                    ->maxLength(250),
                Select::make('destino')
                    ->options(fn (): array => DestinoDeDocumentos::query()->orderBy('destino')->pluck('destino', 'id')->all())
                    ->searchable()
                    ->preload(),
                Select::make('procedencia')
                    ->options(fn (): array => DestinoDeDocumentos::query()->orderBy('destino')->pluck('destino', 'id')->all())
                    ->searchable()
                    ->preload(),
            ]);
    }

    public function table(Table $table): Table
    {
        $service = app(SolicitudDocumentacionInicioService::class);
        $ownerRecord = $this->getOwnerRecord();

        return $table
            ->recordTitleAttribute('expediente_id')
            ->columns([
                TextColumn::make('Codigo_Plan')
                    ->label('Plan')
                    ->state(fn ($record) => $record->Codigo_Plan ?: $record->cod_plan)
                    ->searchable(['Codigo_Plan', 'cod_plan']),
                TextColumn::make('referencia')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('subreferencia')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('ao_ejecucion')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fechaincorporacion')
                    ->date()
                    ->sortable(),
                TextColumn::make('fechaHelp')
                    ->date()
                    ->sortable(),
                TextColumn::make('tipodocumentos.nombre')
                    ->label('Tipo de documento')
                    ->sortable(),
                TextColumn::make('expediente_id')
                    ->searchable(),
                TextColumn::make('csv')
                    ->searchable(),
                TextColumn::make('nregistro')
                    ->searchable(),
                TextColumn::make('estado_subsanacion')
                    ->label('Subsanación')
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'Subsanada' ? 'success' : 'warning')
                    ->placeholder('—'),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Action::make('solicitarDocumentosInicio')
                    ->label('Solicitar documentos')
                    ->icon('heroicon-o-document-plus')
                    ->color('warning')
                    ->modalHeading('Solicitar documentación de inicio')
                    ->modalDescription('Seleccione los documentos genéricos que se solicitarán al ayuntamiento.')
                    ->modalSubmitActionLabel('Solicitar')
                    ->schema([
                        CheckboxList::make('documentos')
                            ->label('Documentos requeridos')
                            ->options($service->getOpcionesDocumentosInicio(
                                $service->getSolicitudGenerico()?->getKey()
                            ))
                            ->searchable()
                            ->bulkToggleable()
                            ->columns(2)
                            ->required(),
                    ])
                    ->action(function (array $data) use ($service, $ownerRecord): void {
                        if (! $ownerRecord instanceof DatosDeInicioDeObras) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo crear la solicitud')
                                ->body('No se ha encontrado la obra asociada.')
                                ->send();

                            return;
                        }

                        try {
                            $service->crearSolicitud(
                                $ownerRecord,
                                array_map('intval', array_values($data['documentos'] ?? [])),
                            );

                            Notification::make()
                                ->success()
                                ->title('Solicitud creada')
                                ->body('Se ha incorporado la solicitud inicial y se ha informado al ayuntamiento.')
                                ->send();
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo crear la solicitud')
                                ->body($exception->getMessage())
                                ->send();
                        }
                    }),
                CreateAction::make()
                    ->mutateDataUsing(function (array $data): array {
                        if (filled($data['documento_solicitado_id'] ?? null)) {
                            $data['cod_documento'] = (int) $data['documento_solicitado_id'];
                        }

                        unset($data['documento_solicitado_id']);

                        return $data;
                    })
                    ->using(function (array $data, string $model) use ($ownerRecord): DocumentoExpediente {
                        $selectedDocumentId = (int) ($data['cod_documento'] ?? 0);
                        $expedienteId = (string) ($ownerRecord?->expediente_id ?? '');
                        $data['expediente_id'] = $expedienteId;
                        $data['Codigo_Plan'] = $data['Codigo_Plan']
                            ?? $ownerRecord?->Codigo_Plan
                            ?? null;
                        $data['cod_plan'] = $data['cod_plan']
                            ?? $ownerRecord?->Codigo_Plan
                            ?? null;
                        $data['referencia'] = $data['referencia']
                            ?? $ownerRecord?->numero_obra
                            ?? $ownerRecord?->referencia
                            ?? null;
                        $data['subreferencia'] = $data['subreferencia']
                            ?? $ownerRecord?->subreferecnia
                            ?? $ownerRecord?->subreferencia
                            ?? null;
                        $data['ao_ejecucion'] = $data['ao_ejecucion']
                            ?? $ownerRecord?->ao_ejecucion
                            ?? null;
                        $data['team_id'] = $data['team_id']
                            ?? $ownerRecord?->team_id
                            ?? null;

                        if ($selectedDocumentId > 0 && $expedienteId !== '') {
                            $existing = DocumentoExpediente::query()
                                ->where('expediente_id', $expedienteId)
                                ->where('cod_documento', $selectedDocumentId)
                                ->first();

                            if ($existing) {
                                DocumentoExpediente::withoutEvents(function () use ($existing, $data): void {
                                    $existing->fill($data);
                                    $existing->save();
                                });

                                Notification::make()
                                    ->success()
                                    ->title('Documento solicitado actualizado')
                                    ->body('Se ha reutilizado el documento ya incorporado.')
                                    ->send();

                                return $existing;
                            }
                        }

                        $record = new $model;
                        $record->incrementing = false;
                        DocumentoExpediente::withoutEvents(function () use ($record, $data, $expedienteId): void {
                            $record->forceFill([
                                ...$data,
                                'idDocumento' => ((int) (DocumentoExpediente::query()->max('idDocumento') ?? 0)) + 1,
                                'nsecuencia' => DocumentoExpediente::nextSequenceForExpediente($expedienteId),
                            ]);
                            $record->save();
                        });

                        return $record;
                    }),
            ])
            ->recordActions([
                // Oculta mientras exista una solicitud sin subsanar (leyenda «Subsanación solicitada»).
                SolicitarSubsanacionDocumentoAction::make(),
            ])
            ->toolbarActions([
            ]);
    }
}
