<?php

declare(strict_types=1);

namespace App\Filament\Shared\Resources\Documentoexpedientes;

use App\Filament\Widgets\DocumentoPdfViewerWidget;
use App\Models\DocumentoExpediente;
use App\Models\DocumentoGenerico;
use App\Models\Expediente;
use App\Models\Planes;
use App\Models\Subsanacion;
use App\Models\TablaDeMunicipio;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Base compartida de los recursos Filament de documentos de expediente.
 *
 * Clase abstracta sobre el modelo App\Models\DocumentoExpediente, heredada
 * por los paneles (administración/ayuntamientos). Limita la consulta al
 * tenant «team», autocompleta los datos del expediente al seleccionarlo y
 * permite filtrar el listado por fase documental con el parámetro «?fase».
 */
abstract class DocumentoexpedienteResourceBase extends Resource
{
    protected static ?string $model = DocumentoExpediente::class;

    protected static ?string $tenantOwnershipRelationshipName = 'team';

    /** Obtiene la fase documental normalizada desde el parámetro «?fase» de la URL. */
    protected static function getCurrentPhase(): ?string
    {
        return DocumentoGenerico::normalizePhase((string) request()->query('fase'));
    }

    /**
     * Solicitudes pendientes del expediente que pueden resolverse con el documento aportado.
     *
     * @return array<int, string>
     */
    protected static function pendingSubsanacionOptions(?string $expedienteId): array
    {
        if (blank($expedienteId)) {
            return [];
        }

        return Subsanacion::query()
            ->pendientes()
            ->where('expediente_id', $expedienteId)
            ->with('documento')
            ->orderBy('fecha_solicitud_subsanacion')
            ->get()
            ->mapWithKeys(function (Subsanacion $subsanacion): array {
                $documento = $subsanacion->documento;
                $nombre = trim((string) ($documento?->nombre_documento ?: $documento?->descripcion));
                $nombre = $nombre !== '' ? $nombre : 'Documento '.$subsanacion->documento_id;

                return [
                    $subsanacion->id => $nombre.' - '.trim((string) $subsanacion->motivo_subsanacion),
                ];
            })
            ->all();
    }

    /**
     * Busca expedientes disponibles para el selector del documento.
     *
     * Cuando el panel utiliza tenancy, limita siempre los resultados al
     * municipio activo.
     *
     * @return array<string, string>
     */
    public static function expedienteOptions(string $search = ''): array
    {
        $query = Expediente::query()
            ->when(
                filled(Filament::getTenant()?->getKey()),
                fn (Builder $query): Builder => $query->where('team_id', Filament::getTenant()?->getKey()),
            )
            ->when(filled($search), function (Builder $query) use ($search): Builder {
                $search = trim($search);

                return $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('expediente_id', 'like', '%'.$search.'%')
                        ->orWhere('nombre_obra', 'like', '%'.$search.'%')
                        ->orWhere('Codigo_Plan', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('ao_ejecucion')
            ->orderBy('expediente_id')
            ->limit(100);

        return $query
            ->pluck('nombre_obra', 'expediente_id')
            ->mapWithKeys(fn (mixed $nombreObra, string|int $expedienteId): array => [
                (string) $expedienteId => self::expedienteLabel(
                    (string) $expedienteId,
                    (string) $nombreObra,
                ),
            ])
            ->all();
    }

    /**
     * Devuelve la etiqueta del expediente seleccionado sin ampliar su tenant.
     */
    public static function selectedExpedienteLabel(string $expedienteId): ?string
    {
        return self::expedienteOptions($expedienteId)[$expedienteId] ?? null;
    }

    /** Construye la etiqueta legible mostrada en el selector de expedientes. */
    private static function expedienteLabel(string $expedienteId, string $nombreObra): string
    {
        $nombre = trim($nombreObra);

        return $nombre !== ''
            ? trim($expedienteId).' - '.$nombre
            : trim($expedienteId);
    }

    /**
     * Copia al formulario los metadatos del expediente elegido.
     *
     * Durante la hidratación inicial conserva los valores ya persistidos para
     * que al editar un documento no se recalcule su número de secuencia.
     */
    private static function fillExpedienteDefaults(
        ?string $expedienteId,
        callable $set,
        callable $get,
        bool $preserveExisting = false,
    ): void {
        if (blank($expedienteId)) {
            return;
        }

        $defaults = DocumentoExpediente::applyExpedienteDefaults([
            'expediente_id' => $expedienteId,
            'team_id' => $get('team_id'),
            'Codigo_Plan' => $get('Codigo_Plan'),
        ]);

        $value = static function (string $key, callable $get, array $defaults, bool $preserveExisting): mixed {
            $existing = $get($key);

            return $preserveExisting && filled($existing) ? $existing : ($defaults[$key] ?? null);
        };

        $codigoPlan = (string) $value('Codigo_Plan', $get, $defaults, $preserveExisting);
        $planNombre = filled($codigoPlan)
            ? Planes::query()->where('codigo_plan', $codigoPlan)->value('denominacion_plan')
            : null;

        $set('Codigo_Plan', $value('Codigo_Plan', $get, $defaults, $preserveExisting));
        $set('referencia', $value('referencia', $get, $defaults, $preserveExisting));
        $set('subreferencia', $value('subreferencia', $get, $defaults, $preserveExisting));
        $set('ao_ejecucion', $value('ao_ejecucion', $get, $defaults, $preserveExisting));
        $set('nsecuencia', $value('nsecuencia', $get, $defaults, $preserveExisting));
        $set('team_id', $value('team_id', $get, $defaults, $preserveExisting));
        $set('plan_nombre', $planNombre);
    }

    /** Formulario del documento: al elegir expediente autocompleta plan, referencia y secuencia. */
    public static function form(Schema $schema): Schema
    {
        $initialExpedienteId = request()->query('expediente_id');

        return $schema
            ->columns(4)
            ->components([
                Select::make('expediente_id')
                    ->label('Expediente')
                    ->options(fn (): array => self::expedienteOptions())
                    ->searchable()
                    ->preload()
                    ->getSearchResultsUsing(fn (string $search): array => self::expedienteOptions($search))
                    ->getOptionLabelUsing(fn (?string $value): ?string => filled($value)
                        ? self::selectedExpedienteLabel((string) $value)
                        : null)
                    ->live()
                    ->default($initialExpedienteId)
                    ->afterStateUpdated(function (?string $state, callable $set, callable $get): void {
                        self::fillExpedienteDefaults($state, $set, $get);
                    })
                    ->afterStateHydrated(function (?string $state, callable $set, callable $get): void {
                        self::fillExpedienteDefaults(
                            $state,
                            $set,
                            $get,
                            preserveExisting: true,
                        );
                    })
                    ->required(),
                TextInput::make('Codigo_Plan')
                    ->label('Código Plan')
                    ->readOnly()
                    ->required(),
                TextInput::make('plan_nombre')
                    ->label('Plan')
                    ->readOnly()
                    ->dehydrated(false)
                    ->default(fn ($record) => $record?->planes?->denominacion_plan),
                TextInput::make('referencia')
                    ->label('Número obra')
                    ->readOnly()
                    ->required()
                    ->numeric(),
                TextInput::make('subreferencia')
                    ->label('Subreferencia')
                    ->readOnly()
                    ->numeric()
                    ->default(null),
                TextInput::make('ao_ejecucion')
                    ->label('Año ejecución')
                    ->readOnly()
                    ->required()
                    ->numeric(),
                DatePicker::make('fechaincorporacion')
                    ->default(now())
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, $livewire): void {
                        if (! method_exists($livewire, 'validateDateFieldOnBlur')) {
                            return;
                        }

                        $livewire->validateDateFieldOnBlur('fechaincorporacion');
                    })
                    ->required(),
                DatePicker::make('fechaHelp'),
                Select::make('cod_documento')
                    ->label('Tipo de documento')
                    ->options(fn (): array => DocumentoGenerico::getOptionsForPhase(self::getCurrentPhase()))
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('csv')
                    ->label('CSV')
                    ->placeholder('X:\\docs\\expediente_ie\\nombrearchivo.pdf o https://...')
                    ->maxLength(1000)
                    ->default(null),
                FileUpload::make('archivo')
                    ->label('Archivo PDF')
                    ->disk('public')
                    ->visibility('public')
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(10240)
                    ->directory('documentos-expedientes')
                    ->preserveFilenames()
                    ->required(),
                TextInput::make('nregistro')
                    ->maxLength(45)
                    ->default(null),
                TextInput::make('nsecuencia')
                    ->readOnly()
                    ->numeric()
                    ->default(null),
                Select::make('estado')
                    ->relationship('estados', 'nombre')
                    ->required(),
                TextInput::make('descripcion')
                    ->maxLength(255)
                    ->default(null),
                TextInput::make('nombre_documento')
                    ->label('Nombre del documento')
                    ->maxLength(250),
                Select::make('subsanacion_id')
                    ->label('Solicitud de subsanación que se atiende')
                    ->helperText('Vincula el documento aportado a una solicitud pendiente del expediente.')
                    ->options(fn (callable $get): array => self::pendingSubsanacionOptions($get('expediente_id')))
                    ->searchable()
                    ->preload()
                    ->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'ayuntamientos')
                    ->dehydrated(false),
                Select::make('team_id')
                    ->label('Municipio')
                    ->relationship('team', 'name')
                    ->default(fn () => Filament::getTenant()?->id),
                Select::make('destino')
                    ->relationship('destinos', 'destino')
                    ->label('Destino'),
                Select::make('procedencia')
                    ->relationship('procedencias', 'destino')
                    ->label('Procedencia'),
                Livewire::make(DocumentoPdfViewerWidget::class, [
                    'compact' => true,
                ])
                    ->columnSpanFull(),
            ]);
    }

    /** Configura la tabla de listado del recurso. */
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('Codigo_Plan')
                    ->hidden()
                    ->searchable(),
                TextColumn::make('referencia')
                    ->numeric()
                    ->hidden()
                    ->sortable(),
                TextColumn::make('subreferencia')
                    ->hidden()
                    ->numeric()
                    ->sortable(),
                TextColumn::make('ao_ejecucion')
                    ->hidden()
                    ->numeric()
                    ->sortable(),
                TextColumn::make('fechaincorporacion')
                    ->date()
                    ->sortable(),
                TextColumn::make('fechaHelp')
                    ->date()
                    ->sortable(),
                TextColumn::make('tipodocumentos.nombre')
                    ->label('Documento')
                    ->sortable(),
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
                    ->sortable(),
                TextColumn::make('descripcion')
                    ->searchable(),
                TextColumn::make('team.name')
                    ->label('Municipio')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('destinos.destino')
                    ->label('Destino')
                    ->sortable(),
                TextColumn::make('procedencias.destino')
                    ->label('Procedencia')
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
                 SelectFilter::make('expediente_id')
                    ->label('Expediente')
                    ->searchable()
                    ->preload()
                    ->optionsLimit(500)
                    ->options(
                        fn (): array => DocumentoExpediente::query()
                            ->select('expediente_id')
                            ->whereNotNull('expediente_id')
                            ->where('expediente_id', '<>', '')
                            ->distinct()
                            ->orderByDesc('expediente_id')
                            ->limit(500)
                            ->pluck('expediente_id', 'expediente_id')
                            ->toArray()
                    ),
                SelectFilter::make('Codigo_Plan')
                    ->label('Plan')
                    ->searchable()
                    ->preload()
                    ->optionsLimit(500)
                    ->options(
                        fn (): array => Planes::query()
                            ->orderBy('codigo_plan')
                            ->get()
                            ->mapWithKeys(fn ($plan): array => [
                                $plan->codigo_plan => "{$plan->codigo_plan} - {$plan->denominacion_plan}",
                            ])
                            ->toArray()
                    ),

                Filter::make('busqueda')
                    ->label('Búsqueda rápida')
                    ->schema([
                        TextInput::make('referencia')
                            ->label('Nº obra'),
                        TextInput::make('subreferencia')
                            ->label('Subreferencia'),
                        TextInput::make('expediente_id')
                            ->label('Expediente'),
                    ])
                    ->columns(3)
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(filled($data['referencia'] ?? null), fn (Builder $query): Builder => $query->where('referencia', '=', $data['referencia']))
                            ->when(filled($data['subreferencia'] ?? null), fn (Builder $query): Builder => $query->where('subreferencia', '=', $data['subreferencia']))
                            ->when(filled($data['expediente_id'] ?? null), fn (Builder $query): Builder => $query->where('expediente_id', 'like', '%'.$data['expediente_id'].'%'));
                    }),
                SelectFilter::make('ao_ejecucion')
                    ->label('Año de ejecución')
                    ->options(
                        fn (): array => DocumentoExpediente::query()
                            ->select('ao_ejecucion')
                            ->distinct()
                            ->whereNotNull('ao_ejecucion')
                            ->orderByDesc('ao_ejecucion')
                            ->pluck('ao_ejecucion', 'ao_ejecucion')
                            ->toArray()
                    ),
                SelectFilter::make('municipio')
                    ->label('Municipio')
                    ->searchable()
                    ->preload()
                    ->options(
                        fn (): array => TablaDeMunicipio::query()
                            ->orderBy('nombre_municipio')
                            ->pluck('nombre_municipio', 'codigo_municipio')
                            ->toArray()
                    )
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query): Builder => $query->whereHas(
                            'expedientes',
                            fn (Builder $expedientes): Builder => $expedientes->where('municipio', $data['value']),
                        ),
                    )),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(4)
            ->recordActions([
                EditAction::make(),
                Action::make('ver_documentos_agrupados')
                    ->label('Ver documentos del expediente')
                    ->icon('heroicon-o-folder-open')
                    ->slideOver()
                    ->modalWidth('xl')
                    ->modalHeading(fn ($record) => 'Documentos del expediente '.($record->expedientes?->expediente_id ?? $record->expediente_id))
                    ->modalContent(fn ($record) => view('documentos-slideover', [
                        'expediente' => $record->expedientes,
                        'documentos' => $record->expedientes?->documentos ?? collect(),
                    ])),
                ViewAction::make('Ver Documento')
                    ->url(fn ($record): string => static::getUrl('view', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Declara los relation managers asociados al recurso. */
    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    /** Precarga expediente y documentos y filtra por la fase activa si se indica. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['expedientes' => function ($expedienteQuery): void {
            $expedienteQuery->with('documentos');
        }]);
        $phase = static::getCurrentPhase();

        if ($phase) {
            $query->whereHas('tipodocumentos', function ($documentTypeQuery) use ($phase): void {
                $documentTypeQuery->forPhase($phase);
            });
        }

        $expedienteId = request()->query('expediente_id');
        if (filled($expedienteId)) {
            $query->where('expediente_id', $expedienteId);
        }

        return $query;
    }
}
