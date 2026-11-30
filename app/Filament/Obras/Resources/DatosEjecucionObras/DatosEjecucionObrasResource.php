<?php

namespace App\Filament\Obras\Resources\DatosEjecucionObras;

use App\Services\Ejecucion\PlazoEjecucionService;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Obras\Resources\DatosEjecucionObras\Pages\ListDatosEjecucionObras;
use App\Filament\Obras\Resources\DatosEjecucionObras\Pages\CreateDatosEjecucionObras;
use App\Filament\Obras\Resources\DatosEjecucionObras\Pages\EditDatosEjecucionObras;
use App\Filament\Obras\Resources\DatosDeInicioDeObras\RelationManagers\ImportesPorOrganismoRelationManager;

use App\Filament\Obras\Resources\DatosEjecucionObras\RelationManagers\ActaRecepcionRelationManager;
use App\Filament\Obras\Resources\DatosEjecucionObras\RelationManagers\ActaReplanteoRelationManager;
use App\Filament\Obras\Resources\DatosEjecucionObras\RelationManagers\CertificacionesRelationManager;
use App\Filament\Obras\Resources\DatosEjecucionObras\RelationManagers\ProrrogasRelationManager;
use App\Filament\Obras\Resources\Concerns\HasAssignedExpedienteVisibility;
use App\Models\DatosEjecucionObras;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Forms\Components\ObraGeneralInfo;
use App\Filament\Traits\CommonFilters;
use App\Filament\Traits\MunicipiosFilter;
use App\Filament\Widgets\DocumentosTable;
use Filament\Schemas\Components\Livewire;

/**
 * Recurso Filament para gestionar los datos de ejecución de las obras.
 *
 * Gestiona el modelo {@see \App\Models\DatosEjecucionObras} (fase de
 * ejecución del expediente). Usa los traits {@see MunicipiosFilter},
 * {@see CommonFilters} y {@see HasAssignedExpedienteVisibility} (visibilidad
 * limitada a expedientes asignados al usuario). Incluye los relation
 * managers de certificaciones, importes por organismo, actas de replanteo y
 * recepción y prórrogas, además del widget {@see DocumentosTable} embebido
 * para los documentos del expediente.
 */
class DatosEjecucionObrasResource extends Resource
{
    use MunicipiosFilter;
    use HasAssignedExpedienteVisibility;
    protected static ?string $model = DatosEjecucionObras::class;

    protected static ?string $tenantOwnershipRelationshipName = 'team';
    /**protected static ?int $navigationSort = 3;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-rectangle-stack';
    protected static ?string $navigationColor = 'custom-blue';
    protected static \UnitEnum|string|null $navigationGroup="Ejecución";
    protected static ?string $navigationLabel ='Ejecución de Obras';
   **/
    /**
     * Consulta base: solo registros con expediente_id no vacío, ya que
     * Filament necesita una clave no nula por fila.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select('Datos_Ejecucion_Obras.*')
            ->whereNotNull('Datos_Ejecucion_Obras.expediente_id')
            ->where('Datos_Ejecucion_Obras.expediente_id', '<>', ''); // Filament necesita una key no nula por fila.
            //->leftJoin('DatosInicioDeObras', 'DatosInicioDeObras.Expediente', '=', 'Datos_Ejecucion_Obras.Expediente') // Join con la tabla "municipios"
            //->addSelect(trim('TablaDeMunicipios.nombre_municipio'))
           // ->WhereNotNull('carretera');  //->with('municipios');
            //->where('codigo_municipio','=', )

    }
    /**
     * Define el formulario de ejecución con la cabecera informativa de la
     * obra y la tabla embebida de documentos del expediente.
     */
    public static function form(Schema $schema): Schema
    {
        $record=$schema->getRecord();
        return $schema
        ->columns(7)
            ->components([
                ObraGeneralInfo::make('informacion_general')
                ->label('Información General de la Obra')
                ->columnSpan(7)
                ->SetObraData($record ?? null),
                TextInput::make('Codigo_Plan')
                    ->required()
                    ->maxLength(7),
                TextInput::make('numero_obra')
                    ->required()
                    ->numeric(),
                TextInput::make('subreferencia')
                    ->required()
                    ->numeric(),
                TextInput::make('ao_ejecucion')
                    ->required()
                    ->numeric(),
              TextInput::make('expediente_id')
                   // ->searchable()
                    ->disabled(),
                Select::make('team_id')
                    ->relationship('team', 'name'),
                // Contrato y plazo de ejecución (requiere la migración 2026_11_26_100000).
                DatePicker::make('FechaContrato')
                    ->label('Fecha firma del contrato')
                    ->helperText('Se copia desde la contratación o la cesión al Ayuntamiento.')
                    ->disabled()
                    ->dehydrated(false)
                    ->columnSpan(2)
                    ->visible(fn (): bool => app(PlazoEjecucionService::class)->tieneColumnasContrato()),
                TextInput::make('PlazoEjecucion')
                    ->label('Plazo de ejecución')
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Fijado en la contratación. Cuenta desde el acta de replanteo.')
                    ->columnSpan(2)
                    ->visible(fn (): bool => app(PlazoEjecucionService::class)->tieneColumnasContrato()),
                Select::make('UnidadPlazoEjecucion')
                    ->label('Unidad')
                    ->options(['d' => 'Días', 'm' => 'Meses', 'a' => 'Años'])
                    ->default('m')
                    ->visible(fn (): bool => app(PlazoEjecucionService::class)->tieneColumnasContrato()),
                TextEntry::make('fin_contractual')
                    ->label('Fin contractual (acta + plazo)')
                    ->state(fn (?DatosEjecucionObras $record): string => self::finContractualTexto($record))
                    ->columnSpan(2)
                    ->visible(fn (): bool => app(PlazoEjecucionService::class)->tieneColumnasContrato()),
                Livewire::make(DocumentosTable::class, [
                    'expedienteSeleccionado' => (string) ($record?->expediente_id ?? ''),
                    'fases' => ['contratacion', 'cesion', 'ejecucion'],
                ])
                    ->key('documentos-ejecucion-' . ($record?->expediente_id ?? 'nuevo'))
                    ->visible(filled($record?->expediente_id))
                    ->columnSpanFull(),
            ]);
    }
    use CommonFilters;

    /** Fecha fin contractual (inicio del acta + plazo de ejecución) para mostrar en la ficha. */
    private static function finContractualTexto(?DatosEjecucionObras $record): string
    {
        if ($record?->Fecha_Inicio_Acta_Replanteo === null) {
            return 'Sin acta de replanteo';
        }

        $fin = app(PlazoEjecucionService::class)->fechaFinContractual(
            Carbon::parse($record->Fecha_Inicio_Acta_Replanteo),
            $record->PlazoEjecucion,
            $record->UnidadPlazoEjecucion,
        );

        return $fin?->format('d/m/Y') ?? 'Sin plazo de ejecución';
    }

    /**
     * Define la tabla del listado de ejecución, con columnas de las actas
     * relacionadas y filtros comunes (programa, año, municipio...).
     */
    public static function table(Table $table): Table
    {

        return $table
            ->columns([
                TextColumn::make('Codigo_Plan')
                    ->searchable(),
                TextColumn::make('numero_obra')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('subreferencia')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('ao_ejecucion')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('obra.nombre_obra1')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('actaReplanteo.Fecha_Inicio_Acta_Replanteo')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('actaReplanteo.Fecha_Final_Acta_Replanteo')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('actaReplanteo.Fecha_Prorroga_Acta_Replanteo')
                    ->dateTime()
                    ->sortable(),
                IconColumn::make('actaReplanteo.Indicador_Impresion_AR')
                    ->boolean(),
                IconColumn::make('actaReplanteo.Indicador_Recepcion_AR')
                    ->boolean(),
                TextColumn::make('actaRecepcion.TipoActaRecepcion')
                    ->searchable(),
                TextColumn::make('actaRecepcion.Fecha_Acta_RecProv')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('actaRecepcion.Lugar_Acta_Rec')
                    ->searchable(),
                TextColumn::make('actaRecepcion.Fecha_Acta_Rec')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('expediente_id')
                    ->searchable(),
                TextColumn::make('team.name')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ...self::getCommonFilters(),
                self::getMunicipioFromInicioObrasFilter(),
            ],layout: FiltersLayout::AboveContent)

            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (DatosEjecucionObras $record): bool => filled($record->getKey())),
            ])
            ->recordUrl(fn (DatosEjecucionObras $record): ?string => filled($record->getKey())
                ? static::getUrl('edit', ['record' => $record])
                : null)
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Relation managers mostrados en la página de edición: certificaciones,
     * importes por organismo, actas de replanteo/recepción y prórrogas.
     */
    public static function getRelations(): array
    {
        return [
            //
            CertificacionesRelationManager::class,
            ImportesPorOrganismoRelationManager::class,
            ActaReplanteoRelationManager::class,
            ActaRecepcionRelationManager::class,
            ProrrogasRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDatosEjecucionObras::route('/'),
            'create' => CreateDatosEjecucionObras::route('/create'),
            'edit' => EditDatosEjecucionObras::route('/{record}/edit'),
        ];
    }
}
