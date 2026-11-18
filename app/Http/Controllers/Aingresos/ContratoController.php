<?php

namespace App\Http\Controllers\Aingresos;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB; 
use App\Models\Contrato;
use App\Models\AmpliacionMonto;
use App\Models\AmpliacionFecha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContratoController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
{
    // Obtener parámetros de búsqueda
    $search = $request->input('search');
    
    // Construir consulta base
    $query = Contrato::query();
    
    // Aplicar búsqueda si existe
    if ($search) {
        $query->where(function ($q) use ($search) {
            $q->where('consecutivo', 'like', "%{$search}%")
            ->orWhere('obra', 'like', "%{$search}%")
            ->orWhere('contrato_no', 'like', "%{$search}%")
            ->orWhere('cliente', 'like', "%{$search}%")
            ->orWhere('lugar', 'like', "%{$search}%")
            ->orWhere('empresa', 'like', "%{$search}%");
        });
    }
    
    // Obtener los contratos con paginación
    $contratos = $query->orderBy('created_at', 'desc')->paginate(15);
    
    // Cargar ampliaciones para cada contrato
    foreach ($contratos as $contrato) {
        $contrato->ampliacionesTiempo = AmpliacionFecha::where('id_contrato', $contrato->id)
            ->orderBy('created_at', 'asc')
            ->get();
            
        $contrato->ampliacionesMonto = AmpliacionMonto::where('id_contrato', $contrato->id)
            ->orderBy('created_at', 'asc')
            ->get();
            
        // Calcular totales acumulados
        $contrato->totalSubtotalAmpliaciones = $contrato->ampliacionesMonto->sum('subtotal');
        $contrato->totalIvaAmpliaciones = $contrato->ampliacionesMonto->sum('iva');
        $contrato->totalTotalAmpliaciones = $contrato->ampliacionesMonto->sum('total');
        
        // Obtener última fecha de ampliación si existe
        $ultimaAmpliacionTiempo = $contrato->ampliacionesTiempo->last();
        $contrato->fecha_ampliada = $ultimaAmpliacionTiempo ? $ultimaAmpliacionTiempo->fecha_terminacion_obra : $contrato->fecha_terminacion_obra;
    }
    
    return view('aingresos.contratos.index', compact('contratos'));
}

    function create(){
        $maxConsecutivo = DB::table('contratos')->count();
        $siguienteConsecutivo = $maxConsecutivo ? $maxConsecutivo + 1 : 1;

        return view('aingresos.contratos.create', compact('siguienteConsecutivo'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request){
    try {
        $documentos = $this->validarDocumentos($request);

        // Validar todos los campos del formulario según la estructura de la tabla
        $validatedData = $request->validate([
            // Información general
            'consecutivo' => 'nullable|numeric',
            'obra' => 'nullable|string',
            'refinterna' => 'nullable|string',
            'empresa' => 'nullable|string|max:255',
            'contrato_no' => 'required|string|max:255',
            'frente' => 'nullable|string|max:255',
            'gerencia' => 'nullable|string|max:255',
            'cliente' => 'nullable|string|max:255',
            'lugar' => 'nullable|string|max:255',
            
            // Montos del contrato (nueva estructura)
            'subtotal' => 'nullable|numeric|min:0',
            'iva' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'porcentaje_anticipo' => 'nullable|numeric|min:0|max:100', // AGREGADO
            'monto_anticipo' => 'nullable|numeric|min:0',
            
            // Duración y fechas
            'duracion' => 'nullable|string|max:255',
            'fecha_contrato' => 'nullable|date',
            'fecha_inicio_obra' => 'nullable|date',
            'fecha_terminacion_obra' => 'nullable|date',
            
            // Observaciones
            'observaciones' => 'nullable|string',
            
            // Datos fiscales
            'razon_social' => 'nullable|string|max:255',
            'rfc' => 'nullable|string|max:255',
            
            // Dirección (nueva estructura)
            'calle_numero' => 'nullable|string|max:255',
            'colonia' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:255',
            'entidad' => 'nullable|string|max:255',
            'alcaldia_municipio' => 'nullable|string|max:255',
            
            // Contacto
            'telefono' => 'nullable|string|max:255',
            
            // Coordenadas
            'latitud' => 'nullable|numeric',
            'longitud' => 'nullable|numeric',
            
            // Datos bancarios (nueva estructura)
            'banco' => 'nullable|string|max:255',
            'no_cuenta' => 'nullable|string|max:255',
            'sucursal' => 'nullable|string|max:255',
            'clabe_interbancaria' => 'nullable|string|max:255',
            
            // Correo para facturas
            'mail_facturas' => 'nullable|email|max:255',
            
            // Representante legal
            'representante_legal' => 'nullable|string|max:255',
            'puesto_representante_legal' => 'nullable|string|max:255',
        ], [
            'contrato_no.required' => 'El número de contrato es obligatorio',
            'contrato_no.unique' => 'Este número de contrato ya existe',
            'mail_facturas.email' => 'El correo electrónico no es válido',
        ]);

        // Preparar todos los datos para insertar
        $datosContrato = [
            'id' => GetUuid(),
            'consecutivo' => $validatedData['consecutivo'] ?? null, 
            'id_usuario' => GetId(),
            'contrato_no' => $validatedData['contrato_no'],
            
            // Campos de la tabla - usando null si no están presentes
            'obra' => $validatedData['obra'] ?? null,
            'refinterna' => $validatedData['refinterna'] ?? null,
            'empresa' => $validatedData['empresa'] ?? null,
            'frente' => $validatedData['frente'] ?? null,
            'gerencia' => $validatedData['gerencia'] ?? null,
            'cliente' => $validatedData['cliente'] ?? null,
            'lugar' => $validatedData['lugar'] ?? null,
            
            // Montos del contrato (nueva estructura)
            'subtotal' => $validatedData['subtotal'] ?? null,
            'iva' => $validatedData['iva'] ?? null,
            'total' => $validatedData['total'] ?? null,
            'porcentaje_anticipo' => $validatedData['porcentaje_anticipo'] ?? null, // AGREGADO
            'monto_anticipo' => $validatedData['monto_anticipo'] ?? null,
            
            // Duración y fechas
            'duracion' => $validatedData['duracion'] ?? null,
            'fecha_contrato' => $validatedData['fecha_contrato'] ?? null,
            'fecha_inicio_obra' => $validatedData['fecha_inicio_obra'] ?? null,
            'fecha_terminacion_obra' => $validatedData['fecha_terminacion_obra'] ?? null,
            
            // Observaciones
            'observaciones' => $validatedData['observaciones'] ?? null,
            
            // Datos fiscales
            'razon_social' => $validatedData['razon_social'] ?? null,
            'rfc' => $validatedData['rfc'] ?? null,
            
            // Dirección (nueva estructura)
            'calle_numero' => $validatedData['calle_numero'] ?? null,
            'colonia' => $validatedData['colonia'] ?? null,
            'codigo_postal' => $validatedData['codigo_postal'] ?? null,
            'entidad' => $validatedData['entidad'] ?? null,
            'alcaldia_municipio' => $validatedData['alcaldia_municipio'] ?? null,
            
            // Contacto
            'telefono' => $validatedData['telefono'] ?? null,
            
            // Coordenadas
            'latitud' => $validatedData['latitud'] ?? null,
            'longitud' => $validatedData['longitud'] ?? null,
            
            // Bancarios (nueva estructura)
            'banco' => $validatedData['banco'] ?? null,
            'no_cuenta' => $validatedData['no_cuenta'] ?? null,
            'sucursal' => $validatedData['sucursal'] ?? null,
            'clabe_interbancaria' => $validatedData['clabe_interbancaria'] ?? null,
            
            // Correo
            'mail_facturas' => $validatedData['mail_facturas'] ?? null,
            
            // Representante
            'representante_legal' => $validatedData['representante_legal'] ?? null,
            'puesto_representante_legal' => $validatedData['puesto_representante_legal'] ?? null,
            
            // Timestamps
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $contrato = $this->guardarContrato(new Contrato(), $datosContrato, $documentos);
        // Redireccionar con mensaje de éxito
        return redirect()->route('contratos.index')
            ->with('success', 'Contrato ' . $contrato->contrato_no . ' creado exitosamente');

    } catch (\Illuminate\Validation\ValidationException $e) {
        // Si hay errores de validación
        return redirect()->back()
            ->withErrors($e->validator)
            ->withInput();
            
    } catch (\Exception $e) {
        // Para cualquier otro error
        \Log::error('Error al crear contrato: ' . $e->getMessage());
        
        return redirect()->back()
            ->withInput()
            ->with('error', 'Error al guardar el contrato: ' . $e->getMessage());
    }
}


    /**
     * Display the specified resource.
     *
     * @param  string  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        // Buscar el contrato
        $contrato = Contrato::findOrFail($id);
        
        // Obtener las ampliaciones usando los modelos
        $ampliacionesTiempo = AmpliacionFecha::where('id_contrato', $contrato->id)
            ->orderBy('created_at', 'asc')
            ->get();

        $ult_fecha = AmpliacionFecha::where('id_contrato', $contrato->id)
            ->orderBy('created_at', 'desc')
            ->first();
        
        $ampliacionesMonto = AmpliacionMonto::where('id_contrato', $contrato->id)
            ->orderBy('created_at', 'desc')
            ->get();
        
        // Cargar la vista con todos los datos
        return view('aingresos.contratos.show', compact(
            'contrato', 
            'ampliacionesTiempo', 
            'ampliacionesMonto',
            'ult_fecha'
        ));
    }


    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
{
    try {
        $contrato = Contrato::findOrFail($id);
        $documentos = $this->validarDocumentos($request);

        // Validar todos los campos del formulario según la estructura de la tabla
        $validatedData = $request->validate([
            // Información general
            'consecutivo' => 'nullable|numeric',
            'obra' => 'nullable|string',
            'refinterna' => 'nullable|string',
            'empresa' => 'nullable|string|max:255',
            'contrato_no' => 'required|string|max:255,contrato_no,' . $id . ',id',
            'frente' => 'nullable|string|max:255',
            'gerencia' => 'nullable|string|max:255',
            'cliente' => 'nullable|string|max:255',
            'lugar' => 'nullable|string|max:255',
            
            // Montos del contrato (nueva estructura)
            'subtotal' => 'nullable|numeric|min:0',
            'iva' => 'nullable|numeric|min:0',
            'total' => 'nullable|numeric|min:0',
            'porcentaje_anticipo' => 'nullable|numeric|min:0|max:100', // <--- AGREGADO
            'monto_anticipo' => 'nullable|numeric|min:0',
            
            // Duración y fechas
            'duracion' => 'nullable|string|max:255',
            'fecha_contrato' => 'nullable|date',
            'fecha_inicio_obra' => 'nullable|date',
            'fecha_terminacion_obra' => 'nullable|date',
            
            // Observaciones
            'observaciones' => 'nullable|string',
            
            // Datos fiscales
            'razon_social' => 'nullable|string|max:255',
            'rfc' => 'nullable|string|max:255',
            
            // Dirección (nueva estructura)
            'calle_numero' => 'nullable|string|max:255',
            'colonia' => 'nullable|string|max:255',
            'codigo_postal' => 'nullable|string|max:255',
            'entidad' => 'nullable|string|max:255',
            'alcaldia_municipio' => 'nullable|string|max:255',
            
            // Contacto
            'telefono' => 'nullable|string|max:255',
            
            // Coordenadas
            'latitud' => 'nullable|numeric',
            'longitud' => 'nullable|numeric',
            
            // Datos bancarios (nueva estructura)
            'banco' => 'nullable|string|max:255',
            'no_cuenta' => 'nullable|string|max:255',
            'sucursal' => 'nullable|string|max:255',
            'clabe_interbancaria' => 'nullable|string|max:255',
            
            // Correo para facturas
            'mail_facturas' => 'nullable|email|max:255',
            
            // Representante legal
            'representante_legal' => 'nullable|string|max:255',
            'puesto_representante_legal' => 'nullable|string|max:255',
        ], [
            'contrato_no.required' => 'El número de contrato es obligatorio',
            'mail_facturas.email' => 'El correo electrónico no es válido',
        ]);

        // Preparar todos los datos para actualizar
        $datosContrato = [
            'consecutivo' => $validatedData['consecutivo'] ?? null,
            'obra' => $validatedData['obra'] ?? null,
            'refinterna' => $validatedData['refinterna'] ?? null,
            'empresa' => $validatedData['empresa'] ?? null,
            'contrato_no' => $validatedData['contrato_no'],
            'frente' => $validatedData['frente'] ?? null,
            'gerencia' => $validatedData['gerencia'] ?? null,
            'cliente' => $validatedData['cliente'] ?? null,
            'lugar' => $validatedData['lugar'] ?? null,
            
            // Montos del contrato (nueva estructura)
            'subtotal' => $validatedData['subtotal'] ?? null,
            'iva' => $validatedData['iva'] ?? null,
            'total' => $validatedData['total'] ?? null,
            'porcentaje_anticipo' => $validatedData['porcentaje_anticipo'] ?? null, // <--- AGREGADO
            'monto_anticipo' => $validatedData['monto_anticipo'] ?? null,
            
            // Duración y fechas
            'duracion' => $validatedData['duracion'] ?? null,
            'fecha_contrato' => $validatedData['fecha_contrato'] ?? null,
            'fecha_inicio_obra' => $validatedData['fecha_inicio_obra'] ?? null,
            'fecha_terminacion_obra' => $validatedData['fecha_terminacion_obra'] ?? null,
            
            // Observaciones
            'observaciones' => $validatedData['observaciones'] ?? null,
            
            // Datos fiscales
            'razon_social' => $validatedData['razon_social'] ?? null,
            'rfc' => $validatedData['rfc'] ?? null,
            
            // Dirección (nueva estructura)
            'calle_numero' => $validatedData['calle_numero'] ?? null,
            'colonia' => $validatedData['colonia'] ?? null,
            'codigo_postal' => $validatedData['codigo_postal'] ?? null,
            'entidad' => $validatedData['entidad'] ?? null,
            'alcaldia_municipio' => $validatedData['alcaldia_municipio'] ?? null,
            
            // Contacto
            'telefono' => $validatedData['telefono'] ?? null,
            
            // Coordenadas
            'latitud' => $validatedData['latitud'] ?? null,
            'longitud' => $validatedData['longitud'] ?? null,
            
            // Bancarios (nueva estructura)
            'banco' => $validatedData['banco'] ?? null,
            'no_cuenta' => $validatedData['no_cuenta'] ?? null,
            'sucursal' => $validatedData['sucursal'] ?? null,
            'clabe_interbancaria' => $validatedData['clabe_interbancaria'] ?? null,
            
            // Correo
            'mail_facturas' => $validatedData['mail_facturas'] ?? null,
            
            // Representante
            'representante_legal' => $validatedData['representante_legal'] ?? null,
            'puesto_representante_legal' => $validatedData['puesto_representante_legal'] ?? null,
            
            // Actualizar timestamp
            'updated_at' => now(),
        ];

        $this->guardarContrato($contrato, $datosContrato, $documentos);
        // Redireccionar con mensaje de éxito
        return redirect()->back()
            ->with('success', 'Contrato ' . $contrato->contrato_no . ' actualizado exitosamente');

    } catch (\Illuminate\Validation\ValidationException $e) {
        // Si hay errores de validación
        return redirect()->back()
            ->withErrors($e->validator)
            ->withInput();
            
    } catch (\Exception $e) {
        // Para cualquier otro error
        \Log::error('Error al actualizar contrato: ' . $e->getMessage());
        
        return redirect()->back()
            ->withInput()
            ->with('error', 'Error al actualizar el contrato: ' . $e->getMessage());
    }
}


    private function validarDocumentos(Request $request): array
    {
        $documentos = $request->validate([
            'documentos' => 'sometimes|array:' . implode(',', array_keys(Contrato::DOCUMENTOS)),
            'documentos.*' => ['bail', 'nullable', 'file', 'extensions:pdf,xls,xlsx', 'max:10240'],
        ], [
            'documentos.*.uploaded' => 'No se pudo cargar el archivo. Verifica el tamaño permitido por el servidor.',
            'documentos.*.extensions' => 'Selecciona un archivo PDF, XLS o XLSX.',
            'documentos.*.max' => 'El archivo no puede superar 10 MB.',
        ])['documentos'] ?? [];
        $documentos = array_filter($documentos);

        foreach ($documentos as $tipo => $archivo) {
            $extension = strtolower($archivo->getClientOriginalExtension());
            $request->validate(["documentos.$tipo" => "mimes:$extension"], [
                "documentos.$tipo.mimes" => 'El contenido del archivo debe coincidir con su extensión.',
            ]);
        }

        return $documentos;
    }

    private function guardarContrato(Contrato $contrato, array $datosContrato, array $archivos): Contrato
    {
        $disco = Storage::disk('local');
        $nuevos = [];
        $reemplazados = [];

        try {
            foreach ($archivos as $tipo => $archivo) {
                $extension = strtolower($archivo->getClientOriginalExtension());
                $ruta = $disco->putFileAs('documentos-contratos', $archivo, Str::uuid() . '.' . $extension);
                if ($ruta === false) {
                    throw new \RuntimeException('No se pudo guardar el documento del contrato.');
                }

                $nuevos[$tipo] = [
                    'ruta' => $ruta,
                    'nombre' => str_replace(['%', '/', '\\'], '_', $archivo->getClientOriginalName()),
                    'extension' => $extension,
                ];
            }

            $contrato = DB::transaction(function () use ($contrato, $datosContrato, $nuevos, &$reemplazados) {
                if ($contrato->exists) {
                    $contrato = Contrato::whereKey($contrato->id)->lockForUpdate()->firstOrFail();
                }

                if ($nuevos) {
                    $documentos = $contrato->documentos ?? [];
                    $reemplazados = array_column(array_intersect_key($documentos, $nuevos), 'ruta');
                    $contrato->forceFill(['documentos' => array_replace($documentos, $nuevos)]);
                }

                $contrato->fill($datosContrato)->save();
                TotalContrato($contrato->id);

                return $contrato;
            });
        } catch (\Throwable $e) {
            $disco->delete(array_column($nuevos, 'ruta'));
            throw $e;
        }

        $disco->delete($reemplazados);

        return $contrato;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  string  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        try {
            // Buscar el contrato
            $contrato = Contrato::findOrFail($id);
            
            // Verificar si existen registros en la tabla ingresos relacionados con este contrato
            $tieneIngresos = DB::table('ingresos')
                ->where('id_contrato', $id)
                ->exists();
            
            if ($tieneIngresos) {
                // Si hay ingresos relacionados, no se puede eliminar
                return redirect()->route('contratos.index')
                    ->with('error', 'No se puede eliminar el contrato "' . $contrato->contrato_no . 
                        '" porque tiene registros de ingresos asociados. ' .
                        'Elimine primero los ingresos relacionados.');
            }
            
            // Guardar información para el mensaje
            $contratoNo = $contrato->contrato_no;
            $obraNombre = $contrato->obra;
            
            // Eliminar el contrato
            $contrato->delete();
            
            // Redireccionar con mensaje de éxito
            return redirect()->route('contratos.index')
                ->with('success', 'Contrato "' . $contratoNo . '" - "' . $obraNombre . '" eliminado exitosamente.');
                
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            // Si no se encuentra el contrato
            return redirect()->route('contratos.index')
                ->with('error', 'El contrato no existe o ya fue eliminado.');
                
        } catch (\Exception $e) {
            // Para cualquier otro error
            \Log::error('Error al eliminar contrato ID ' . $id . ': ' . $e->getMessage());
            
            return redirect()->route('contratos.index')
                ->with('error', 'Error al eliminar el contrato: ' . $e->getMessage());
        }
    }


    /**
 * Almacena una nueva ampliación de tiempo
 */
/**
 * Almacena una nueva ampliación de tiempo
 */
public function storeAmpliacionTiempo(Request $request, $id)
{
    try {
        DB::beginTransaction();
        
        $contrato = Contrato::findOrFail($id);
        
        $request->validate([
            'fecha_terminacion_obra' => 'required|date|after:' . $contrato->fecha_terminacion_obra
        ]);
        
        // Usando el modelo AmpliacionFecha
        $ampliacion = new AmpliacionFecha();
        $ampliacion->id = GetUuid();
        $ampliacion->id_contrato = $contrato->id;
        $ampliacion->fecha_terminacion_obra = $request->fecha_terminacion_obra;
        $ampliacion->save();
        
      
        
        DB::commit();
        
        return redirect()->route('contratos.show', $id)
            ->with('success', 'Ampliación de tiempo registrada exitosamente');
        
    } catch (\Exception $e) {
        DB::rollBack();
        return redirect()->back()
            ->with('error', 'Error al registrar ampliación: ' . $e->getMessage())
            ->withInput();
    }
}

/**
 * Almacena una nueva ampliación de monto
 */
public function storeAmpliacionMonto(Request $request, $id)
{
    try {
        DB::beginTransaction();
        
        $contrato = Contrato::findOrFail($id);
        
        // Usando el modelo AmpliacionMonto
        $ampliacion = new AmpliacionMonto();
        $ampliacion->id = GetUuid();
        $ampliacion->id_contrato = $contrato->id;
        $ampliacion->subtotal = $request->subtotal ?? 0.0;
        $ampliacion->iva = $request->iva ?? 0.0;
        $ampliacion->total = $request->total ?? 0.0;
        $ampliacion->save();
        
      
        
        DB::commit();
        
        TotalContrato($contrato->id);
        return redirect()->route('contratos.show', $id)
            ->with('success', 'Ampliación de monto registrada exitosamente');
        
    } catch (\Exception $e) {
        DB::rollBack();
        return redirect()->back()
            ->with('error', 'Error al registrar ampliación: ' . $e->getMessage())
            ->withInput();
    }
}

/**
 * Elimina una ampliación de tiempo
 */
public function destroyAmpliacionTiempo($id)
{
    try {
        DB::beginTransaction();
        
        // Usando el modelo AmpliacionFecha
        $ampliacion = AmpliacionFecha::find($id);
        
        if (!$ampliacion) {
            return redirect()->back()->with('error', 'Ampliación no encontrada');
        }
        
        $contrato = Contrato::find($ampliacion->id_contrato);
        
        // Buscar la ampliación anterior para restaurar la fecha
        $anterior = AmpliacionFecha::where('id_contrato', $ampliacion->id_contrato)
            ->where('created_at', '<', $ampliacion->created_at)
            ->orderBy('created_at', 'desc')
            ->first();
        
        if ($anterior) {
            $contrato->fecha_terminacion_obra = $anterior->fecha_terminacion_obra;
        } else {
            // Si no hay ampliaciones anteriores, podrías tener un campo fecha_original en contrato
            // Por ahora, podrías dejarla igual o establecerla como null
            $contrato->fecha_terminacion_obra = null;
        }
        
        $ampliacion->delete();
        //$contrato->save();
        
        DB::commit();
        
        return redirect()->back()->with('success', 'Ampliación de tiempo eliminada');
        
    } catch (\Exception $e) {
        DB::rollBack();
        return redirect()->back()->with('error', 'Error al eliminar: ' . $e->getMessage());
    }
}

/**
 * Elimina una ampliación de monto
 */
public function destroyAmpliacionMonto($id)
{
    try {
        DB::beginTransaction();
        
        // Usando el modelo AmpliacionMonto
        $ampliacion = AmpliacionMonto::find($id);
        
        if (!$ampliacion) {
            return redirect()->back()->with('error', 'Ampliación no encontrada');
        }
        
        $contrato = Contrato::find($ampliacion->id_contrato);
        
        // Restar los montos
        $contrato->subtotal = $contrato->subtotal - $ampliacion->subtotal;
        $contrato->iva = $contrato->iva - $ampliacion->iva;
        $contrato->total = $contrato->total - $ampliacion->total;
        
        $ampliacion->delete();
        //$contrato->save();
        
        DB::commit();
        TotalContrato($contrato->id);
        return redirect()->back()->with('success', 'Ampliación de monto eliminada');
        
    } catch (\Exception $e) {
        DB::rollBack();
        return redirect()->back()->with('error', 'Error al eliminar: ' . $e->getMessage());
    }
}
}
