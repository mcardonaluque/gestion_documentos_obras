<?php

namespace App\Filament\Obras\Resources\DatosDeInicioDeObras\RelationManagers;

use App\Models\DatosDeInicioDeObras;
use App\Models\User;
use App\Services\AyudasTecnicas\AyudaTecnicaSignatureService;
use App\Services\Templates\TechnicalAssistanceDocumentService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use App\Models\AyudaTecnica;
use Illuminate\Support\Facades\DB;

/**
 * Relation manager de la ayuda técnica ('ayudaTecnica') asociada a los
 * datos de inicio de obra. Permite registrar los departamentos redactor y
 * director y los indicadores de ayuda/subvención, generar la petición de
 * ayuda técnica (Word editable o PDF) y, con el PDF definitivo, enviarla a
 * firma al Tramitador eligiendo uno o varios firmantes entre Abogado, Jefe
 * del servicio y Diputado. Usado por DatosDeInicioDeObrasResource.
 */
class AyudaRelationManager extends RelationManager
{
    protected static string $relationship = 'ayudaTecnica';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('expediente_id')
                    ->default(fn () => $this->ownerRecord?->expediente_id)
                    ->afterStateHydrated(function (TextInput $component, $state): void {
                        if (blank($state)) {
                            $component->state($this->ownerRecord?->expediente_id);
                        }
                    })
                    ->readOnly()
                    ->dehydrated(true)
                    ->maxLength(255),
                Select::make('dpto_redactor')
                    ->label('Departamento Redactor')
                    ->relationship('ayudaR', 'DENOMINACION')
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set): void {
                        if (filled($state)) {
                            $set('AyuTecRed', 'SI');
                        }
                    }),

                Select::make('departamento_direccion')
                    ->label('Departamento Dirección')
                    ->relationship('ayudaD', 'DENOMINACION')
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set): void {
                        if (filled($state)) {
                            $set('AyuTecDir', 'SI');
                        }
                    }),

                TextInput::make('AyuTecRed')
                    ->required()
                    //->disabled()
                    ->maxLength(255),
                TextInput::make('AyuTecDir')
                    ->required()
                    //->disabled()
                    ->maxLength(255),
                TextInput::make('SubvencionEconomicaR')
                    //->required()
                    //->disabled()
                    ->maxLength(255),
                TextInput::make('SubvencionEconomicaD')
                    //->required()
                    //->disabled()
                    ->maxLength(255),

            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->poll('3s')
            ->recordTitleAttribute('expediente_id')
            ->columns([
                TextColumn::make('expediente_id'),
                TextColumn::make('dpto_redactor'),
                TextColumn::make('departamento_direcccion'),
                TextColumn::make('AyuTecRed'),
                TextColumn::make('AyuTecDir'),
                TextColumn::make('SubvencionEconomicaR'),
                TextColumn::make('SubvencionEconomicaD'),
                TextColumn::make('codigo_municipio'),
                TextColumn::make('fecha_solicitud_firma')
                    ->label('Enviada a firma')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('—'),
                TextColumn::make('estado_firma')
                    ->label('Firma')
                    ->state(fn (AyudaTecnica $record): ?string => filled($record->id_peticion_firma)
                        ? 'Enviada a firma'
                        : null)
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make()
                ->visible(fn() =>!AyudaTecnica::exists()),
            ])
            ->recordActions([
                // Documento editable para revisarlo antes de imprimirlo a PDF.
                Action::make('generarPeticionWord')
                    ->label('Petición (Word)')
                    ->icon('heroicon-m-document-arrow-down')
                    ->color('gray')
                    ->action(fn (AyudaTecnica $record) => $this->generarPeticion($record, 'docx')),
                Action::make('generarPeticionPdf')
                    ->label('Petición (PDF)')
                    ->icon('heroicon-m-document-arrow-down')
                    ->color('gray')
                    ->action(fn (AyudaTecnica $record) => $this->generarPeticion($record, 'pdf')),
                // Con el PDF definitivo, envía la petición a firma al Tramitador.
                Action::make('enviarFirma')
                    ->label('Enviar a firma')
                    ->icon('heroicon-o-pencil-square')
                    ->color('warning')
                    ->visible(fn (AyudaTecnica $record): bool => blank($record->id_peticion_firma))
                    ->modalHeading('Enviar petición de ayuda técnica a firma')
                    ->modalDescription('Adjunta el PDF definitivo de la petición y elige los firmantes en el orden de firma.')
                    ->modalSubmitActionLabel('Enviar a firma')
                    ->schema([
                        FileUpload::make('archivo')
                            ->label('PDF de la petición')
                            ->disk('local')
                            ->directory('ayudas-tecnicas/peticiones')
                            ->acceptedFileTypes(['application/pdf'])
                            ->maxSize(10240)
                            ->preserveFilenames()
                            ->required()
                            ->columnSpanFull(),
                        Select::make('tipo_documental')
                            ->label('Tipo documental')
                            ->options(fn (): array => self::tiposDocumentales())
                            ->default('TD01')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText('Se enviará su código NIMBUS al tramitador.'),
                        Repeater::make('firmantes')
                            ->label('Firmantes (en orden de firma)')
                            ->schema([
                                Select::make('id_usuario')
                                    ->label('Usuario')
                                    ->options(fn (): array => self::usuariosFirmantes())
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, callable $set): void {
                                        $roles = self::rolesFirmante($state);

                                        $set('id_rol', count($roles) === 1 ? array_key_first($roles) : null);
                                    })
                                    ->required(),
                                Select::make('id_rol')
                                    ->label('Rol para la firma')
                                    ->options(fn (callable $get): array => self::rolesFirmante($get('id_usuario')))
                                    ->disabled(fn (callable $get): bool => blank($get('id_usuario')))
                                    ->required(),
                                Select::make('tipo_firma')
                                    ->label('Acción')
                                    ->options([
                                        'V' => 'Valida',
                                        'F' => 'Firma',
                                    ])
                                    ->default('F')
                                    ->required(),
                            ])
                            ->columns(3)
                            ->defaultItems(1)
                            ->addActionLabel('Añadir firmante')
                            ->reorderableWithButtons()
                            ->required()
                            ->columnSpanFull(),
                    ])
                    ->action(function (array $data, AyudaTecnica $record): void {
                        try {
                            app(AyudaTecnicaSignatureService::class)->requestSignature($record, $data);
                        } catch (\Throwable $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se pudo enviar la petición a firma')
                                ->body($exception->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Petición enviada a firma')
                            ->body('El Tramitador ha registrado la petición de firma.')
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Genera la petición de ayuda técnica de la obra propietaria en Word o PDF.
     */
    private function generarPeticion(AyudaTecnica $record, string $formato): mixed
    {
        $obra = $this->getOwnerRecord();

        if (! $obra instanceof DatosDeInicioDeObras) {
            $obra = DatosDeInicioDeObras::query()->find($record->expediente_id);
        }

        if (! $obra instanceof DatosDeInicioDeObras) {
            Notification::make()
                ->warning()
                ->title('No se encuentra la obra de la ayuda técnica.')
                ->send();

            return null;
        }

        try {
            $service = app(TechnicalAssistanceDocumentService::class);

            return $formato === 'docx'
                ? $service->downloadDocx($obra)
                : $service->downloadPdf($obra);
        } catch (\Throwable $exception) {
            Notification::make()
                ->danger()
                ->title('No se pudo generar la petición de ayuda técnica')
                ->body($exception->getMessage())
                ->send();

            return null;
        }
    }

    /**
     * Usuarios con alguno de los roles firmantes admitidos y con id de Tramitador.
     *
     * @return array<string, string>
     */
    private static function usuariosFirmantes(): array
    {
        return User::query()
            ->role(AyudaTecnicaSignatureService::ROLES_FIRMANTES)
            ->whereNotNull('id_usuario')
            ->where('id_usuario', '<>', '')
            ->orderBy('name')
            ->get(['id_usuario', 'name'])
            ->mapWithKeys(fn (User $user): array => [trim((string) $user->id_usuario) => $user->name])
            ->all();
    }

    /**
     * Roles firmantes admitidos que tiene asignados el usuario elegido.
     *
     * @return array<string, string>
     */
    private static function rolesFirmante(?string $idUsuario): array
    {
        if (blank($idUsuario)) {
            return [];
        }

        $usuario = User::query()
            ->whereRaw('RTRIM(id_usuario) = ?', [trim((string) $idUsuario)])
            ->with('roles:id,name')
            ->first();

        if (! $usuario instanceof User) {
            return [];
        }

        return $usuario->roles
            ->filter(fn ($role): bool => in_array($role->name, AyudaTecnicaSignatureService::ROLES_FIRMANTES, true))
            ->mapWithKeys(fn ($role): array => [$role->name => $role->name])
            ->all();
    }

    /**
     * Catálogo de tipos documentales NIMBUS (identificador => descripción).
     *
     * @return array<string, string>
     */
    private static function tiposDocumentales(): array
    {
        return DB::connection('Obras')
            ->table('catalogo_tipos_documentales')
            ->orderBy('descripcion')
            ->get(['identificador', 'descripcion'])
            ->mapWithKeys(
                fn (object $tipo): array => [(string) $tipo->identificador => trim((string) $tipo->descripcion)]
            )
            ->all();
    }
}
