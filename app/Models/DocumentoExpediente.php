<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Modelo que representa un documento concreto incorporado a un expediente.
 *
 * Contiene tanto metadatos de registro como referencias al catálogo de
 * documentos genéricos y a la obra o expediente al que pertenece.
 */
class DocumentoExpediente extends Model
{
    use HasFactory;

    protected $connection = 'Obras';

    // protected $table='documentacionexpediente';
    protected $table = 'dbo.documentacionexpedientes';

    protected $primaryKey = 'idDocumento';

    protected $foreignKey = 'expediente_id';

    protected $keyType = 'string';

    protected $fillable = [
        'Codigo_Plan',
        'cod_plan',
        'referencia',
        'subreferencia',
        'ao_ejecucion',
        'fechaincorporacion',
        'fechaHelp',
        'fecha_solicitud_subsanacion',
        'fecha_subsanacion',
        'cod_documento',
        'expediente_id',
        'csv',
        'nregistro',
        'nsecuencia',
        'estado',
        'descripcion',
        'nombre_documento',
        'archivo',
        'team_id',
        'destino',
        'procedencia',
        'fase',
        'codigo_estado_obra',
        'remitidopor',
        'notificado',
    ];

    protected $casts = [
        'fechaincorporacion' => 'date',
        'fechaHelp' => 'date',
        'fecha_solicitud_subsanacion' => 'date',
        'fecha_subsanacion' => 'date',
        'notificado' => 'boolean',
    ];

    /** Expediente administrativo al que pertenece el documento. */
    public function expedientes(): BelongsTo
    {
        return $this->belongsTo(Expediente::class, 'expediente_id', 'expediente_id');
    }

    /** Ficha de inicio de obra asociada al documento. */
    public function obra(): BelongsTo
    {
        return $this->belongsTo(DatosDeInicioDeObras::class, 'expediente_id', 'expediente_id');
    }

    /** Tipo de documento del catálogo de documentos genéricos. */
    public function tipodocumentos(): BelongsTo
    {
        return $this->belongsTo(DocumentoGenerico::class, 'cod_documento', 'id');
    }

    /** Team (ayuntamiento/ámbito) propietario del documento. */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** Destino del documento (unidad u organismo receptor). */
    public function destinos(): BelongsTo
    {
        return $this->belongsTo(DestinoDeDocumentos::class, 'destino', 'id');
    }

    /** Procedencia del documento (unidad u organismo emisor). */
    public function procedencias(): BelongsTo
    {
        return $this->belongsTo(DestinoDeDocumentos::class, 'procedencia', 'id');
    }

    /** Estado de tramitación del documento. */
    public function estados(): BelongsTo
    {
        return $this->belongsTo(TBestadosdeDocumentos::class, 'estado', 'id');
    }

    /** Fase documental a la que pertenece el documento. */
    public function faseDocumento(): BelongsTo
    {
        return $this->belongsTo(FaseDocumento::class, 'fase', 'cod_fase');
    }

    /** Estado de tramitación de la obra asociado al documento. */
    public function estadoObra(): BelongsTo
    {
        return $this->belongsTo(TablaDeEstados::class, 'codigo_estado_obra', 'cod_estado');
    }

    /** Plan provincial al que pertenece el documento. */
    public function planes(): BelongsTo
    {
        return $this->belongsTo(Planes::class, 'Codigo_Plan', 'codigo_plan');
    }

    /**
     * Solicitudes de subsanación que requieren este documento.
     *
     * @return HasMany<Subsanacion, $this>
     */
    public function subsanaciones(): HasMany
    {
        return $this->hasMany(Subsanacion::class, 'documento_id', 'idDocumento');
    }

    /**
     * Indica si el documento tiene una solicitud de subsanación sin resolver,
     * según las columnas espejo sincronizadas por {@see Subsanacion}.
     */
    public function tieneSubsanacionPendiente(): bool
    {
        return $this->fecha_solicitud_subsanacion !== null
            && $this->fecha_subsanacion === null;
    }

    /**
     * Leyenda del estado de subsanación del documento: «Subsanación
     * solicitada», «Subsanada» o null si nunca se solicitó.
     */
    public function getEstadoSubsanacionAttribute(): ?string
    {
        if ($this->tieneSubsanacionPendiente()) {
            return 'Subsanación solicitada';
        }

        if ($this->fecha_subsanacion !== null) {
            return 'Subsanada';
        }

        return null;
    }

    /**
     * Devuelve la ruta o URL utilizable del PDF asociado al documento.
     */
    public function getPdfSourceAttribute(): ?string
    {
        $value = trim((string) ($this->archivo ?? $this->csv ?? ''));

        return $value !== '' ? $value : null;
    }

    /**
     * Indica si el documento dispone de un origen PDF informado.
     */
    public function hasPdfSource(): bool
    {
        $source = $this->pdf_source;

        return filled($source) && (Str::endsWith(Str::lower($source), '.pdf') || filter_var($source, FILTER_VALIDATE_URL));
    }

    /**
     * URL interna de previsualización del documento, si existe registro persistido.
     */
    public function getPdfPreviewUrlAttribute(): ?string
    {
        if (! $this->exists || ! $this->getKey() || ! $this->pdf_source) {
            return null;
        }

        return route('documentos.pdf.preview', ['documento' => $this->getKey()]);
    }

    /**
     * URL interna de descarga del PDF, si existe registro persistido.
     */
    public function getPdfDownloadUrlAttribute(): ?string
    {
        if (! $this->exists || ! $this->getKey() || ! $this->pdf_source) {
            return null;
        }

        return route('documentos.pdf.download', ['documento' => $this->getKey()]);
    }

    /**
     * Indica si el origen del documento es una URL externa válida.
     */
    public function isPdfUrl(): bool
    {
        return filled($this->pdf_source) && filter_var($this->pdf_source, FILTER_VALIDATE_URL);
    }

    /**
     * Resuelve el archivo PDF únicamente dentro de discos privados administrados.
     *
     * Se rechazan rutas absolutas de Windows, rutas externas y rutas que salgan
     * del directorio documental configurado en Laravel.
     */
    public function resolvePdfPath(): ?string
    {
        $path = $this->pdf_source;

        if (blank($path) || $this->isPdfUrl()) {
            return null;
        }

        $path = trim((string) $path, " \t\n\r\0\x0B\"'");

        $relativePath = ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $privateRoot = Storage::disk('local')->path('documentos-expedientes').DIRECTORY_SEPARATOR;
        $privateCandidate = Storage::disk('local')->path($relativePath);

        if (str_starts_with($privateCandidate, $privateRoot) && is_file($privateCandidate)) {
            return $privateCandidate;
        }

        return null;
    }

    /**
     * Calcula la siguiente secuencia documental disponible para un expediente.
     */
    public static function nextSequenceForExpediente(?string $expedienteId): int
    {
        if (blank($expedienteId)) {
            return 1;
        }

        $lastSequence = static::query()
            ->where('expediente_id', $expedienteId)
            ->max('nsecuencia');

        return ((int) ($lastSequence ?? 0)) + 1;
    }

    /**
     * Rellena automáticamente los metadatos documentales a partir del expediente indicado.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyExpedienteDefaults(array $data): array
    {
        $expedienteId = $data['expediente_id'] ?? null;

        if (blank($expedienteId)) {
            return $data;
        }

        $expediente = Expediente::query()
            ->where('expediente_id', $expedienteId)
            ->first();

        if (! $expediente) {
            return $data;
        }

        $codigoPlan = $expediente->codigo_plan
            ?? $expediente->Codigo_Plan
            ?? $expediente->Codigo_plan
            ?? $data['Codigo_Plan']
            ?? null;

        $numeroObra = $expediente->numero_obra
            ?? $expediente->referencia
            ?? $data['referencia']
            ?? null;

        $subreferencia = $expediente->subreferecnia
            ?? $expediente->subreferencia
            ?? $data['subreferencia']
            ?? null;

        $aoEjecucion = $expediente->ao_ejecucion
            ?? $data['ao_ejecucion']
            ?? null;

        $data['Codigo_Plan'] = $codigoPlan;
        $data['codigo_plan'] = $codigoPlan;
        $data['referencia'] = $numeroObra;
        $data['numero_obra'] = $numeroObra;
        $data['subreferencia'] = $subreferencia;
        $data['subreferecnia'] = $subreferencia;
        $data['ao_ejecucion'] = $aoEjecucion;
        $data['nsecuencia'] = static::nextSequenceForExpediente((string) $expedienteId);
        $data['team_id'] = $data['team_id'] ?? $expediente->team_id ?? null;

        return $data;
    }
}
