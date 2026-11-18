<?php

namespace App\Http\Controllers\General;

use App\Http\Controllers\Controller;
use App\Models\ProductoServicio;
use App\Services\ProductosServiciosPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductosServiciosController extends Controller
{
    public function __construct(private readonly ProductosServiciosPdf $pdf)
    {
    }

    public function mostrarPdf(Request $request, string $archivo): BinaryFileResponse
    {
        $ruta = $this->pdf->ruta($archivo);
        abort_unless($ruta !== null && is_file($ruta) && !is_link($ruta) && is_readable($ruta), 404);

        $respuesta = response()->file($ruta, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);

        return $respuesta->setPrivate()
            ->setContentDisposition($request->boolean('descargar') ? 'attachment' : 'inline', $archivo);
    }

    /**
     * Display a listing of the resource.
     */
           public function index(Request $request)
    {
        $search = $request->get('search');

        $productos = ProductoServicio::when($search, function($query, $search) {
                return $query->where('clave', 'LIKE', "%{$search}%")
                             ->orWhere('descripcion', 'LIKE', "%{$search}%");
            })
            ->orderBy('clave')
            ->paginate(12);

        // Proveedores y contratos indexados por id (una sola consulta cada uno)
        $proveedores = DB::table('proveedores_servicios')
            ->select('id', 'clave', 'nombre')
            ->get()
            ->keyBy('id');

        $contratos = DB::table('contratos')
            ->select('id', 'consecutivo', 'refinterna')
            ->get()
            ->keyBy('id');

        return view('general.productosyservicios.index', compact('productos', 'search', 'proveedores', 'contratos'));
    }

    /**
     * Show the form for creating a new resource.
     */
       
    public function create()
    {
        // Proveedores de servicios (para el select)
        $proveedores = DB::table('proveedores_servicios')
            ->select('id', 'nombre','clave')
            ->orderBy('nombre')
            ->get();

        // Contratos / obras (para el select) - se muestra contrato_no
        $contratos = DB::table('contratos')
            ->select('id', 'refinterna','consecutivo')
            ->orderBy('contrato_no')
            ->get();

        return view('general.productosyservicios.create', compact('proveedores', 'contratos'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'clave' => 'required|string|max:32|unique:productosyservicios,clave',
            'descripcion' => 'required|string',
            'unidades' => 'required|string|max:10',
            'precio' => 'nullable|numeric|min:0',
            'archivo_pdf_1' => 'nullable|file|mimes:pdf|max:10240',
            'archivo_pdf_2' => 'nullable|file|mimes:pdf|max:10240',
        ]);

        $rutaPdf1 = $rutaPdf2 = null;
        try {
            DB::beginTransaction();

            // Guardar PDFs (si vienen)
            $rutaPdf1 = $this->pdf->guardar($request->file('archivo_pdf_1'));
            $rutaPdf2 = $this->pdf->guardar($request->file('archivo_pdf_2'));
            
            $producto = ProductoServicio::create([
                'id' => GetUuid(),
                'clave' => $request->clave,
                'descripcion' => $request->descripcion,
                'unidades' => $request->unidades,
                'ult_costo' => 0.0,
                'precio' => $request->precio ?? 0.0,
                'archivo_pdf_1' => $rutaPdf1,
                'archivo_pdf_2' => $rutaPdf2,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->pdf->borrar($rutaPdf1);
            $this->pdf->borrar($rutaPdf2);
            return redirect()->back()
                ->with('error', 'Error al crear el producto: ' . $e->getMessage())
                ->withInput();
        }

        return redirect()->route('productosyservicios.index')
            ->with('success', 'Producto/Servicio creado correctamente');
    }

        public function show($id)
    {
        $producto = ProductoServicio::find($id);

        if (!$producto) {
            return redirect()->route('productosyservicios.index')
                ->with('error', 'Producto/Servicio no encontrado');
        }

        $proveedores = DB::table('proveedores_servicios')
            ->select('id', 'clave', 'nombre')
            ->orderBy('nombre')
            ->get();

        $contratos = DB::table('contratos')
            ->select('id', 'consecutivo', 'refinterna')
            ->orderBy('consecutivo')
            ->get();

        return view('general.productosyservicios.show', compact('producto', 'proveedores', 'contratos'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        return $this->show($id);
    }

       /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $producto = ProductoServicio::find($id);

        if (!$producto) {
            return redirect('productosyservicios/'.$id)
                ->with('error', 'Producto no encontrado');
        }

        $request->validate([
            'clave' => 'required|string|max:32|unique:productosyservicios,clave,'.$id,
            'descripcion' => 'required|string',
            'unidades' => 'required|string|max:10',
            'precio' => 'nullable|numeric|min:0',
            'id_proveedor' => 'nullable|string|max:32',
            'id_contrato' => 'nullable|string|max:32',
            'estatus_ejecucion' => 'nullable|in:por_ejecutar,ejecutado',
            'archivo_pdf_1' => 'nullable|file|mimes:pdf|max:10240',
            'archivo_pdf_2' => 'nullable|file|mimes:pdf|max:10240',
        ]);

        $pdfNuevos = [];
        $pdfAnteriores = [];
        try {
            DB::beginTransaction();

            $producto = ProductoServicio::lockForUpdate()->findOrFail($id);

            // Datos base
            $datos = [
                'clave' => $request->clave,
                'descripcion' => $request->descripcion,
                'unidades' => $request->unidades,
                'precio' => $request->precio ?? $producto->precio,
                'id_proveedor' => $request->id_proveedor ?: null,
                'id_contrato' => $request->id_contrato ?: null,
                'estatus_ejecucion' => $request->estatus_ejecucion ?: 'por_ejecutar',
            ];

            foreach (['archivo_pdf_1', 'archivo_pdf_2'] as $campo) {
                if ($request->hasFile($campo)) {
                    $pdfAnteriores[] = $producto->$campo;
                    $pdfNuevos[$campo] = $this->pdf->guardar($request->file($campo));
                }
            }

            $producto->update($datos + $pdfNuevos);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            foreach ($pdfNuevos as $archivo) {
                $this->pdf->borrar($archivo);
            }
            return redirect()->back()
                ->with('error', 'Error al actualizar el producto: ' . $e->getMessage())
                ->withInput();
        }

        foreach ($pdfAnteriores as $archivo) {
            $this->pdf->borrar($archivo);
        }

        return redirect('productosyservicios/'.$id)
            ->with('success', 'Producto/Servicio actualizado correctamente');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        $producto = ProductoServicio::find($id);
        
        if (!$producto) {
            return redirect()->route('productosyservicios.index')
                ->with('error', 'Producto no encontrado');
        }

        try {
            DB::beginTransaction();
            $producto = ProductoServicio::lockForUpdate()->findOrFail($id);
            
            // Verificar si el producto está siendo usado en otras tablas
            $enUso = DB::table('destajodetalles')->where('id_productoservicio', $id)->exists();
            
            if ($enUso) {
                DB::rollBack();
                return redirect()->route('productosyservicios.index')
                    ->with('error', 'No se puede eliminar el producto porque está siendo utilizado en csdetalles');
            }

            $producto->delete();

            DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('productosyservicios.index')
                ->with('error', 'Error al eliminar el producto: ' . $e->getMessage());
        }

        $this->pdf->borrar($producto->archivo_pdf_1);
        $this->pdf->borrar($producto->archivo_pdf_2);

        return redirect()->route('productosyservicios.index')
            ->with('success', 'Producto/Servicio eliminado correctamente');
    }


    /**
     * Api para guardar Productos y servicios
     */
    function NuevoPS(Request $request)
    {
        $rutaPdf1 = $rutaPdf2 = null;
        $guardado = false;
        try {
            $request->validate([
                'clave' => 'required|string|max:32|unique:productosyservicios,clave',
                'descripcion' => 'required|string',
                'unidades' => 'required|string|max:10',
                'precio' => 'nullable|numeric|min:0',
                'archivo_pdf_1' => 'nullable|file|mimes:pdf|max:10240',
                'archivo_pdf_2' => 'nullable|file|mimes:pdf|max:10240',
            ]);
            
            $id = GetUuid();

            // Guardar PDFs (si vienen)
            $rutaPdf1 = $this->pdf->guardar($request->file('archivo_pdf_1'));
            $rutaPdf2 = $this->pdf->guardar($request->file('archivo_pdf_2'));
            
            DB::table('productosyservicios')->insert([
                'id' => $id,
                'clave' => $request->clave,
                'descripcion' => $request->descripcion,
                'unidades' => $request->unidades,
                'ult_costo' => 0,
                'precio' => $request->precio ?? 0,
                'archivo_pdf_1' => $rutaPdf1,
                'archivo_pdf_2' => $rutaPdf2,
                'created_at' => now(),
                'updated_at' => now()
            ]);
            $guardado = true;
            
            $producto = DB::table('productosyservicios')->where('id', $id)->first();
            
            return response()->json([
                'success' => true,
                'message' => 'Producto creado exitosamente',
                'producto' => $producto
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            if (!$guardado) {
                $this->pdf->borrar($rutaPdf1);
                $this->pdf->borrar($rutaPdf2);
            }
            return response()->json([
                'success' => false,
                'message' => 'Error al crear el producto: ' . $e->getMessage()
            ], 500);
        }
    }
}
