<?php

namespace App\Http\Controllers\Administradores;

use App\Http\Controllers\Controller;
use App\Models\ProductoServicio;
use App\Services\ProductosServiciosPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductosServiciosController extends Controller
{
    /**
     * Display a listing of the resource.
     */
       public function index(Request $request)
    {
        dd([
    'asset()' => asset(''),

    'asset_pdf' => asset('pdf/productosyservicios'),

    'public_path()' => public_path(),

    'public_path_pdf' => public_path('pdf/productosyservicios'),

    'base_path()' => base_path(),

    'base_path_pdf' => base_path('public/pdf/productosyservicios'),

    'storage_path()' => storage_path(),

    'storage_path_pdf' => storage_path('app/public/pdf/productosyservicios'),

    'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'No disponible',

    'carpeta_existe' => is_dir(public_path('pdf/productosyservicios')),
]);

        $productos = ProductoServicio::when($search, function($query, $search) {
                return $query->where('clave', 'LIKE', "%{$search}%")
                             ->orWhere('descripcion', 'LIKE', "%{$search}%");
            })
            ->orderBy('clave')
            ->paginate(12);

        $proveedores = DB::table('proveedores_servicios')
            ->select('id', 'clave', 'nombre')
            ->get()
            ->keyBy('id');

        $contratos = DB::table('contratos')
            ->select('id', 'consecutivo', 'refinterna')
            ->get()
            ->keyBy('id');

        return view('administradores.productosyservicios.index', compact('productos', 'search', 'proveedores', 'contratos'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('administradores.productosyservicios.create');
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
            'ult_costo' => 'required|numeric|min:0'
        ]);

        try {
            DB::beginTransaction();
            
            $producto = ProductoServicio::create([
                'id' => GetUuid(),
                'clave' => $request->clave,
                'descripcion' => $request->descripcion,
                'unidades' => $request->unidades,
                'ult_costo' => $request->ult_costo
            ]);

            DB::commit();

            return redirect()->route('productosyservicios.index')
                ->with('success', 'Producto/Servicio creado correctamente');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Error al crear el producto: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Display the specified resource.
     */
       public function show($id)
    {
        $producto = ProductoServicio::find($id);

        if (!$producto) {
            return redirect()->route('productosyservicios.index')
                ->with('error', 'Producto/Servicio no encontrado');
        }

        $proveedor = null;
        if ($producto->id_proveedor) {
            $proveedor = DB::table('proveedores_servicios')
                ->select('id', 'clave', 'nombre')
                ->where('id', $producto->id_proveedor)
                ->first();
        }

        $contrato = null;
        if ($producto->id_contrato) {
            $contrato = DB::table('contratos')
                ->select('id', 'consecutivo', 'refinterna')
                ->where('id', $producto->id_contrato)
                ->first();
        }

        return view('administradores.productosyservicios.show', compact('producto', 'proveedor', 'contrato'));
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
            'clave' => 'required|string|max:32|unique:productosyservicios,clave,' . $id . ',id',
            'descripcion' => 'required|string',
            'unidades' => 'required|string|max:10',
            'ult_costo' => 'required|numeric|min:0'
        ]);

        try {
            DB::beginTransaction();
            
            $producto->update([
                'clave' => $request->clave,
                'descripcion' => $request->descripcion,
                'unidades' => $request->unidades,
                'ult_costo' => $request->ult_costo
            ]);

            DB::commit();

            return redirect('productosyservicios/'.$id)
                ->with('success', 'Producto/Servicio actualizado correctamente');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Error al actualizar el producto: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProductosServiciosPdf $pdf, $id)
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
            $enUso = DB::table('csdetalles')->where('id_productoservicio', $id)->exists();
            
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

        $pdf->borrar($producto->archivo_pdf_1);
        $pdf->borrar($producto->archivo_pdf_2);

        return redirect()->route('productosyservicios.index')
            ->with('success', 'Producto/Servicio eliminado correctamente');
    }
}
