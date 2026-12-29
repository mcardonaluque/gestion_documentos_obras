<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relaciona una subsanación con documentos objeto o aportados.
 *
 * Los documentos aportados pueden estar pendientes, validados o rechazados.
 * Solo los aportes validados forman parte del expediente electrónico.
 */
class SubsanacionDocumento extends Model
{
    use HasFactory;

    public const ROL_OBJETO = 'objeto';

    public const ROL_APORTADO = 'aportado';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_VALIDADO = 'validado';

    public const ESTADO_RECHAZADO = 'rechazado';

    protected $connection = 'Obras';

    protected $table = 'subsanacion_documentos';

    protected $fillable = [
        'subsanacion_id',
        'documento_id',
        'rol',
        'sustituye_documento_id',
        'estado',
        'fecha_validacion',
        'validado_por',
    ];

    protected function casts(): array
    {
        return [
            'subsanacion_id' => 'integer',
            'validado_por' => 'integer',
            'fecha_validacion' => 'datetime',
        ];
    }

    /**
     * Usa el formato compatible con datetime/datetime2 de SQL Server.
     */
    public function getDateFormat(): string
    {
        return 'Ymd H:i:s.v';
    }

    /** Solicitud a la que pertenece esta relación documental. */
    public function subsanacion(): BelongsTo
    {
        return $this->belongsTo(Subsanacion::class);
    }

    /** Documento incorporado al expediente asociado a esta relación. */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoExpediente::class, 'documento_id', 'idDocumento');
    }

    /** Documento original sustituido por el aporte validado. */
    public function sustituido(): BelongsTo
    {
        return $this->belongsTo(DocumentoExpediente::class, 'sustituye_documento_id', 'idDocumento');
    }

    /** Usuario que realizó la validación del aporte. */
    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validado_por');
    }

    /** Indica si el aporte forma parte del expediente electrónico. */
    public function esValidoParaExpedienteElectronico(): bool
    {
        return $this->rol === self::ROL_APORTADO
            && $this->estado === self::ESTADO_VALIDADO;
    }
}
