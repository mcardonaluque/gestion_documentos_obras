<?php

namespace App\Filament\Resources\Documentoexpedientes;

use App\Filament\Resources\Documentoexpedientes\Pages\CreateDocumentoexpediente;
use App\Filament\Resources\Documentoexpedientes\Pages\EditDocumentoexpediente;
use App\Filament\Resources\Documentoexpedientes\Pages\ListDocumentoexpedientes;
use App\Models\DatosDeInicioDeObras;
use App\Models\Documentoexpediente;
use App\Models\DocumentoGenerico;
use App\Models\Expediente;
use App\Models\FaseDocumento;
use App\Models\TablaDeEstados;
use App\Models\TBestadosdeDocumentos;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recurso Filament para la gestión directa de documentos de expediente.
 *
 * Gestiona el modelo App\Models\Documentoexpediente en el panel de
 * administración, grupo «Documentación». Ofrece el CRUD completo del
 * documento (plan, referencia, fechas, CSV, estado...) y precarga la
 * relación de estados en el listado.
 */
class DocumentoexpedienteResource extends Resource
{
    protected static ?string $model = Documentoexpediente::class;

    protected static string|\UnitEnum|null $navigationGroup = 'Documentación';

    protected static ?string $navigationLabel = 'Documentos de Expedientes';

    protected static ?string $modelLabel = 'Documento de Expediente';

    protected static ?string $pluralModelLabel = 'Documentos de Expedientes';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    /** Define el esquema del formulario del recurso. */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('Codigo_Plan')
                    ->required()
                    ->maxLength(45),
                TextInput::make('referencia')
                    ->required()
                    ->numeric(),
                TextInput::make('subreferencia')
                    ->numeric()
                    ->default(null),
                TextInput::make('ao_ejecucion')
                    ->required()
                    ->numeric(),
                DatePicker::make('fechaincorporacion')
                    ->required(),
                DatePicker::make('fechaHelp'),
                Select::make('cod_documento')
                    ->label('Tipo de documento')
                    ->relationship('tipodocumentos', 'nombre')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set, Get $get): void {
                        self::setDocumentoCatalogDefaults(
                            $state,
                            $get('expediente_id'),
                            $set,
                        );
                    })
                    ->required(),
                Placeholder::make('descripcion_tipo_documento')
                    ->label('Descripción del tipo de documento')
                    ->content(fn (Get $get): string => trim((string) (
                        DocumentoGenerico::query()->find($get('cod_documento'))?->descripcion ?? ''
                    ))),
                TextInput::make('expediente_id')
                    ->required()
                    ->maxLength(45)
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set, Get $get): void {
                        self::setDocumentoCatalogDefaults(
                            $get('cod_documento'),
                            $state,
                            $set,
                        );
                    }),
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
                    ->label('Estado del documento')
                    ->options(TBestadosdeDocumentos::query()->pluck('nombre', 'id'))
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('descripcion')
                    ->maxLength(255)
                    ->default(null),
                TextInput::make('nombre_documento')
                    ->label('Nombre del documento')
                    ->maxLength(250)
                    ->default(null),
                TextInput::make('archivo')
                    ->label('Archivo')
                    ->maxLength(1000)
                    ->default(null),
                Select::make('fase')
                    ->label('Fase')
                    ->options(FaseDocumento::query()->orderBy('nombre')->pluck('nombre', 'cod_fase'))
                    ->searchable()
                    ->preload(),
                Select::make('codigo_estado_obra')
                    ->label('Estado de obra')
                    ->options(TablaDeEstados::query()->orderBy('estado')->pluck('estado', 'cod_estado'))
                    ->searchable()
                    ->preload(),
                TextInput::make('remitidopor')
                    ->label('Remitido por')
                    ->maxLength(255)
                    ->default(null),
                Checkbox::make('notificado')
                    ->label('Notificado')
                    ->default(false),
                Select::make('destino')
                    ->label('Destino')
                    ->relationship('destinos', 'destino')
                    ->searchable()
                    ->preload(),
                Select::make('procedencia')
                    ->label('Procedencia')
                    ->relationship('procedencias', 'destino')
                    ->searchable()
                    ->preload(),
                DatePicker::make('fecha_solicitud_subsanacion')
                    ->label('Fecha solicitud de subsanación'),
                DatePicker::make('fecha_subsanacion')
                    ->label('Fecha de subsanación'),
            ]);
    }

    /**
     * Rellena destino, procedencia, fase y estado de obra desde el catálogo y el expediente.
     *
     * Los documentos genéricos asociados a una fase usan su fase y estado definidos.
     * Cuando el genérico es aplicable a todas las fases (`ALL`), toma la fase y el
     * estado vigentes de la ficha de inicio de la obra y del expediente.
     */
    private static function setDocumentoCatalogDefaults(
        mixed $documentoGenericoId,
        mixed $expedienteId,
        callable $set,
    ): void {
        $documentType = DocumentoGenerico::query()->find($documentoGenericoId);

        if (! $documentType) {
            return;
        }

        $set('destino', $documentType->cod_destino ?: null);
        $set('procedencia', $documentType->cod_origen ?: null);

        $expediente = blank($expedienteId)
            ? null
            : Expediente::query()->find($expedienteId);

        $obra = blank($expedienteId)
            ? null
            : DatosDeInicioDeObras::query()->find($expedienteId);

        $estadoObra = trim((string) (
            $obra?->codigo_estado_obra
            ?? $expediente?->cod_estado
            ?? ''
        ));

        $faseGenerica = strtoupper(trim((string) ($documentType->fase_doc ?? '')));

        if ($faseGenerica === '' || $faseGenerica === 'ALL') {
            $fase = self::resolvePhaseFromWorkState($estadoObra);
            $set('fase', $fase);
            $set('codigo_estado_obra', $estadoObra !== '' ? $estadoObra : null);

            return;
        }

        $set('fase', $documentType->fase_doc);
        $set(
            'codigo_estado_obra',
            $documentType->cod_estado
                ?: ($estadoObra !== '' ? $estadoObra : null),
        );
    }

    /**
     * Resuelve el código de fase documental correspondiente al estado actual de la obra.
     *
     * Primero admite estados que coincidan directamente con un código de fase. Si no
     * existe coincidencia, aplica la correspondencia habitual por prefijo documental.
     */
    private static function resolvePhaseFromWorkState(string $estadoObra): ?string
    {
        $estadoObra = strtoupper(trim($estadoObra));

        if ($estadoObra === '') {
            return null;
        }

        if (FaseDocumento::query()->whereKey($estadoObra)->exists()) {
            return $estadoObra;
        }

        $fase = match (true) {
            str_starts_with($estadoObra, 'PPR'), str_starts_with($estadoObra, 'INI') => 'PPR',
            str_starts_with($estadoObra, 'APR') => 'APR',
            str_starts_with($estadoObra, 'CES') => 'CES',
            str_starts_with($estadoObra, 'EJE') => 'EJE',
            str_starts_with($estadoObra, 'JST') => 'JST',
            default => null,
        };

        if ($fase !== null && FaseDocumento::query()->whereKey($fase)->exists()) {
            return $fase;
        }

        return null;
    }

    /** Configura la tabla de listado del recurso. */
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('Codigo_Plan')
            ->columns([
                TextColumn::make('Codigo_Plan')
                    ->searchable()
                    ->sortable(),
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
                    ->sortable()
                    ->searchable(),
                TextColumn::make('tipodocumentos.cod_documento')
                    ->label('Código de documento')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('tipodocumentos.descripcion')
                    ->label('Descripción del documento')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('expediente_id')
                    ->searchable(),
                TextColumn::make('csv')
                    ->searchable(),
                TextColumn::make('nregistro')
                    ->searchable(),
                TextColumn::make('nsecuencia')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('estados.nombre')
                    ->label('Estado')
                    ->formatStateUsing(fn (?string $state): string => trim((string) $state))
                    ->sortable(),
                TextColumn::make('descripcion')
                    ->searchable(),
                TextColumn::make('nombre_documento')
                    ->label('Nombre del documento')
                    ->searchable(),
                TextColumn::make('archivo')
                    ->label('Archivo')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('faseDocumento.nombre')
                    ->label('Fase')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('estadoObra.estado')
                    ->label('Estado obra')
                    ->toggleable(),
                TextColumn::make('remitidopor')
                    ->label('Remitido por')
                    ->searchable()
                    ->toggleable(),
                IconColumn::make('notificado')
                    ->label('Notificado')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('destinos.destino')
                    ->label('Destino')
                    ->sortable(),
                TextColumn::make('procedencias.destino')
                    ->label('Procedencia')
                    ->sortable(),
                TextColumn::make('fecha_solicitud_subsanacion')
                    ->label('Fecha solicitud subsanación')
                    ->date()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('fecha_subsanacion')
                    ->label('Fecha subsanación')
                    ->date()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Precarga la relación de estados para optimizar el listado. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'estados',
            'tipodocumentos',
            'destinos',
            'procedencias',
            'faseDocumento',
            'estadoObra',
        ]);
    }

    /** Declara los relation managers asociados al recurso. */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /** Declara las páginas y rutas del recurso. */
    public static function getPages(): array
    {
        return [
            'index' => ListDocumentoexpedientes::route('/'),
            'create' => CreateDocumentoexpediente::route('/create'),
            'edit' => EditDocumentoexpediente::route('/{record}/edit'),
        ];
    }
}
