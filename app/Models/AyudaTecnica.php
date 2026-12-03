<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Departamentos;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ayuda técnica prestada a una obra (redacción y dirección).
 *
 * Registra los departamentos redactores y directores, así como las
 * subvenciones económicas asociadas y la traza del envío a firma de la
 * petición de ayuda técnica (archivo, tipo documental, id y fecha de la
 * petición en el Tramitador). Tabla 'Ayuda_Tecnica' en la conexión
 * 'Obras' (SQL Server) con clave primaria string 'expediente_id'.
 * Se relaciona con Departamentos, DatosDeInicioDeObras y TablaDeMunicipio.
 */
class AyudaTecnica extends Model
{
    //
    protected $connection='Obras';
    protected $table='Ayuda_Tecnica';
    protected $primaryKey='expediente_id';
    protected $foreignKey = 'departamento';
    public $incrementing=false;
    protected $keyType='string';
    protected $fillable = [
        'expediente_id',
        'dpto_redactor',
        'departamento_direccion',
        'AyuTecRed',
        'AyuTecDir',
        'SubvencionEconomicaR',
        'SubvencionEconomicaD',
        'codigo_municipio',
        'archivo_peticion',
        'tipo_documental_peticion',
        'id_peticion_firma',
        'fecha_solicitud_firma',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'fecha_solicitud_firma' => 'datetime',
    ];

    /**
     * SQL Server interpreta este formato con independencia de la configuración
     * regional del servidor (las fechas con guiones fallan con idioma español).
     */
    public function getDateFormat(): string
    {
        return 'Ymd H:i:s.v';
    }
    /** Al crear, copia plan, número de obra, subreferencia y año desde la obra asociada. */
    protected static function booted()
    {
        static::creating(function ($ayuda) {
            if ($ayuda->obra) {
                $ayuda->Codigo_Plan     = $ayuda->obra->Codigo_Plan;
                $ayuda->numero_obra     = $ayuda->obra->numero_obra;
                $ayuda->subreferencia   = $ayuda->obra->subreferencia;
                $ayuda->ao_ejecucion    = $ayuda->obra->ao_ejecucion;
            }
        });
    }
    /** Departamento redactor que presta la ayuda técnica. */
    public function ayudaR():BelongsTo
    {
        return $this->belongsTo(Departamentos::class, 'dpto_redactor', 'CODIGO_DPTO' );
    }
    /** Departamento de dirección que presta la ayuda técnica. */
    public function ayudaD():BelongsTo
    {
        return $this->belongsTo(Departamentos::class, 'departamento_direccion', 'CODIGO_DPTO' );
    }
    /** Ficha de inicio de obra a la que pertenece esta ayuda técnica. */
    public function Obra():BelongsTo
    {
        return $this->belongsTo(DatosDeInicioDeObras::class, 'expediente_id', 'expediente_id' );
    }
    /** Municipio asociado a la ayuda técnica. */
    public function municipio():BelongsTo
    {
        return $this->belongsTo(TablaDeMunicipio::class, 'codigo_municipio', 'codigo_municipio' );
    }
}
