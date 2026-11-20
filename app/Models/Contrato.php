<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Contrato extends Model
{
    use HasFactory;

    public const DOCUMENTOS = [
        'pdf_contrato' => 'PDF CONTRATO',
        'fianza_cumplimiento' => 'FIANZA DE CUMPLIMIENTO',
        'fianza_responsabilidad_civil' => 'FIANZA DE RESPONSABILIDAD CIVIL',
        'catalogo_obra' => 'Catálogo de obra',
    ];

    public const SUFIJOS_DOCUMENTOS = ['', '_2', '_3', '_4'];

    public static function clavesDocumentos(): array
    {
        $claves = [];
        foreach (array_keys(self::DOCUMENTOS) as $tipo) {
            foreach (self::SUFIJOS_DOCUMENTOS as $sufijo) {
                $claves[] = $tipo . $sufijo;
            }
        }

        return $claves;
    }

    protected $table = 'contratos';
    protected $primaryKey = 'id';
    public $incrementing = false;
    
    protected $fillable = [
        'id',
        'consecutivo',
        'id_usuario',
        'empresa',
        'refinterna',
        'contrato_no',
        'frente',
        'gerencia',
        'cliente',
        'obra',
        'lugar',
        'concepto',
        'subtotal',
        'iva',
        'total',
        'porcentaje_anticipo',
        'monto_anticipo',
        'duracion',
        'fecha_contrato',
        'fecha_inicio_obra',
        'fecha_terminacion_obra',
        'observaciones',
        'razon_social',
        'rfc',
        'calle_numero',
        'colonia',
        'codigo_postal',
        'entidad',
        'alcaldia_municipio',
        'telefono',
        'latitud',
        'longitud',
        'banco',
        'no_cuenta',
        'sucursal',
        'clabe_interbancaria',
        'mail_facturas',
        'representante_legal',
        'puesto_representante_legal',
        'created_at',
        'updated_at'
    ];

    // Agrega esto para convertir las fechas a Carbon
    protected $casts = [
        'documentos' => 'array',
        'fecha_contrato' => 'date',
        'fecha_inicio_obra' => 'date',
        'fecha_terminacion_obra' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'iva' => 'decimal:2',
        'total' => 'decimal:2',
        'porcentaje_anticipo' => 'decimal:2', 
        'monto_anticipo' => 'decimal:2',
        'latitud' => 'decimal:8',
        'longitud' => 'decimal:8',
    ];
}
