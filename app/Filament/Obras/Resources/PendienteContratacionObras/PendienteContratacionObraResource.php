<?php

declare(strict_types=1);

namespace App\Filament\Obras\Resources\PendienteContratacionObras;

use App\Enums\EstadoContratacionObra;
use App\Filament\Obras\Resources\PendienteContratacionObras\Pages\CreatePendienteContratacionObra;
use App\Filament\Obras\Resources\PendienteContratacionObras\Pages\EditPendienteContratacionObra;
use App\Filament\Obras\Resources\PendienteContratacionObras\Pages\ListPendienteContratacionObras;
use App\Models\Contratista;
use App\Models\PendienteContratacionObra;
use App\Services\PendienteContratacionObraQueryService;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recurso Filament para la contratación de obras (contratadas y pendientes).
 *
 * Gestiona el modelo {@see \App\Models\PendienteContratacionObra}: datos de
 * contratación del expediente (clase, procedimiento, forma de contratación,
 * adjudicación, contrato e importes) y el contratista adjudicatario. Usa el
 * servicio {@see PendienteContratacionObraQueryService} para los filtros de
 * búsqueda y el filtro por estado ({@see EstadoContratacionObra}).
 */
final class PendienteContratacionObraResource extends Resource
{
    protected static ?string $model = PendienteContratacionObra::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static ?string $navigationLabel = 'Contratación de Obras';

    protected static ?string $modelLabel = 'obra pendiente de contratación';

    protected static ?string $pluralModelLabel = 'Contratación de Obras';

    protected static ?string $recordTitleAttribute = 'expediente_id';

    /**
     * Consulta base con la relación 'contratista' precargada.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('contratista');
    }

    /**
     * Rellena en el formulario los datos informativos (nombre, domicilio,
     * municipio...) del contratista seleccionado.
     */
    public static function syncContratistaDetails(mixed $code, callable $set): void
    {
        $contratista = filled($code)
            ? Contratista::query()->with(['municipio', 'provincia'])->find($code)
            : null;

        $set('contratista_nombre', $contratista?->Nombre);
        $set('contratista_domicilio', $contratista?->Domicilio);
        $set('contratista_cpostal', $contratista?->CPostal);
        $set('contratista_localidad', $contratista?->Localidad);
        $set('contratista_municipio', $contratista?->municipio_nombre);
        $set('contratista_provincia', $contratista?->provincia?->NOMBRE_PR);
        $set('contratista_telefono', $contratista?->Telefono);
    }

    /**
     * Define el formulario de contratación con catálogos de la conexión
     * 'Obras' y sincronización de los datos del contratista.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
            Section::make('Datos del contratista')
                ->visibleOn('edit')
                ->columns(4)
                ->schema([
                    TextInput::make('expediente_id')->label('Expediente')->required()->maxLength(255),
                    TextInput::make('PlanObra')->label('Plan de obra')->required()->maxLength(20),
                    TextInput::make('NumObra')->label('Núm. obra')->required()->numeric(),
                    TextInput::make('SubRef')->label('Subref.')->required()->numeric(),
                    TextInput::make('AoObra')->label('Año ejecución')->required()->numeric(),
                    Select::make('CodClaseexpediente')
                        ->label('Clase de expediente')
                        ->options(fn (): array => app('db')->connection('Obras')
                            ->table('TbClasesExpedientes')
                            ->orderBy('claseexped')
                            ->pluck('claseexped', 'codclaseexped')
                            ->mapWithKeys(fn (string $name, mixed $code): array => [(string) $code => trim($name)])
                            ->all())
                        ->searchable()
                        ->native(false),
                    Select::make('Codprocedimiento')
                        ->label('Procedimiento')
                        ->options(fn (): array => app('db')->connection('Obras')
                            ->table('TbTiposProcedimientos')
                            ->orderBy('procedimiento')
                            ->pluck('procedimiento', 'codprocedimiento')
                            ->mapWithKeys(fn (string $name, mixed $code): array => [(string) $code => trim($name)])
                            ->all())
                        ->searchable()
                        ->native(false),
                    Select::make('CodFormaContrata')
                        ->label('Forma de contratación')
                        ->options(fn (): array => app('db')->connection('Obras')
                            ->table('TbFormasContratacion')
                            ->orderBy('FormaContratacion')
                            ->pluck('FormaContratacion', 'CodFormaContra')
                            ->mapWithKeys(fn (string $name, mixed $code): array => [(string) $code => trim($name)])
                            ->all())
                        ->searchable()
                        ->native(false),
                    DateTimePicker::make('FechaAdjudicacion')->label('Fecha adjudicación'),
                    DateTimePicker::make('FechaContrato')
                        ->label('Fecha firma del contrato')
                        ->helperText('Se copia a la ficha de ejecución. El acta de replanteo debe firmarse como máximo un mes después.'),
                    TextInput::make('ImporteAdjudicacion')->label('Importe adjudicación')->numeric(),
                    TextInput::make('ImporteAdjudicacion_Pts')->label('Importe adjudicación (pts.)')->numeric(),
                    Select::make('CodContratista')
                        ->label('Contratista')
                        ->options(fn (): array => Contratista::query()
                            ->orderBy('Nombre')
                            ->get(['Codigo_contratista', 'Nombre', 'Empresa'])
                            ->mapWithKeys(fn (Contratista $contratista): array => [
                                (string) $contratista->Codigo_contratista => trim((string) ($contratista->Nombre ?: $contratista->Empresa)),
                            ])
                            ->all())
                        ->searchable()
                        ->live()
                        ->afterStateHydrated(static function (callable $set, mixed $state): void {
                            static::syncContratistaDetails($state, $set);
                        })
                        ->afterStateUpdated(static function (mixed $state, callable $set): void {
                            static::syncContratistaDetails($state, $set);
                        })
                        ->native(false),
                ]),
                Section::make('Datos del contratista')
                    ->visibleOn('edit')
                    ->columns(4)
                    ->schema([
                        TextInput::make('contratista_nombre')->label('Nombre')->disabled()->dehydrated(false),
                        TextInput::make('contratista_domicilio')->label('Domicilio')->disabled()->dehydrated(false),
                        TextInput::make('contratista_cpostal')->label('C. postal')->disabled()->dehydrated(false),
                        TextInput::make('contratista_localidad')->label('Localidad')->disabled()->dehydrated(false),
                        TextInput::make('contratista_municipio')->label('Municipio')->disabled()->dehydrated(false),
                        TextInput::make('contratista_provincia')->label('Provincia')->disabled()->dehydrated(false),
                        TextInput::make('contratista_telefono')->label('Teléfono')->disabled()->dehydrated(false),
                    ]),


            ]);
    }

    /**
     * Define la tabla con cabecera dinámica según el estado de contratación
     * filtrado y filtros de texto reutilizables.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->heading(static function ($livewire): string {
                $value = $livewire->tableFilters['estado_contratacion']['value'] ?? null;
                $status = is_string($value) ? EstadoContratacionObra::tryFrom($value) : null;

                return $status?->label() ?? 'Obras contratadas y pendientes de contratación';
            })
            ->columns([
                Tables\Columns\TextColumn::make('expediente_id')->label('Expediente')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('PlanObra')->label('Plan de obra')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('NumObra')->label('Núm. obra')->sortable(),
                Tables\Columns\TextColumn::make('SubRef')->label('Subref.')->sortable(),
                Tables\Columns\TextColumn::make('AoObra')->label('Año ejecución')->sortable(),
                Tables\Columns\TextColumn::make('CodContratista')->label('Cód. contratista')->placeholder('-'),
                Tables\Columns\TextColumn::make('contratista.Nombre')->label('Contratista')->placeholder('-'),
                Tables\Columns\TextColumn::make('FechaAdjudicacion')->label('Fecha adjudicación')->date()->placeholder('-'),
                Tables\Columns\TextColumn::make('ImporteAdjudicacion')->label('Importe adjudicación')->numeric(decimalPlaces: 2)->placeholder('-'),
            ])
            ->filters([
                self::textFilter('expediente_id', 'Expediente'),
                self::textFilter('plan_obra', 'Plan de obra'),
                self::textFilter('num_obra', 'Núm. obra', true),
                self::textFilter('subref', 'Subref.', true),
                self::textFilter('ao_ejecucion', 'Año de la obra', true),
                Tables\Filters\SelectFilter::make('estado_contratacion')
                    ->label('Estado de contratación')
                    ->default(EstadoContratacionObra::Pendiente->value)
                    ->options([
                        EstadoContratacionObra::Contratada->value => EstadoContratacionObra::Contratada->label(),
                        EstadoContratacionObra::Pendiente->value => EstadoContratacionObra::Pendiente->label(),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        $status = is_string($value) ? EstadoContratacionObra::tryFrom($value) : null;

                        return $status instanceof EstadoContratacionObra
                            ? app(PendienteContratacionObraQueryService::class)->applyContractingStatus($query, $status)
                            : $query;
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Editar contratación'),
            ])
            ->headerActions([
                CreateAction::make()->label('Añadir contratación'),
            ])
            ->defaultSort('AoObra', 'desc');
    }

    /**
     * Crea un filtro de texto (opcionalmente numérico) delegando la
     * consulta en PendienteContratacionObraQueryService.
     */
    private static function textFilter(string $name, string $label, bool $numeric = false): Tables\Filters\Filter
    {
        $input = TextInput::make($name)->label($label);

        if ($numeric) {
            $input->numeric();
        }

        return Tables\Filters\Filter::make($name)
            ->label($label)
            ->form([$input])
            ->query(static fn (Builder $query, array $data): Builder => app(PendienteContratacionObraQueryService::class)
                ->applySearchFilters($query, [$name => $data[$name] ?? null]))
            ->indicateUsing(static fn (array $data): ?string => filled($data[$name] ?? null)
                ? $label . ': ' . $data[$name]
                : null);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPendienteContratacionObras::route('/'),
            'create' => CreatePendienteContratacionObra::route('/create'),
            'edit' => EditPendienteContratacionObra::route('/{record}/edit'),
        ];
    }
}
