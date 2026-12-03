<?php

namespace App\Http\Controllers\Reportes;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ProductoServicio;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ProductosServiciosExport;

class ReportePSController extends Controller
{
    public function index()
    {
        return view('reportes.ps.ps');
    }

    public function exportar(Request $request)
    {
        $request->validate([
            'filtro' => 'required|in:todos,clave_unica,rango_clave,busqueda',
            'clave_unica' => 'required_if:filtro,clave_unica|nullable|string|max:32',
            'clave_desde' => 'required_if:filtro,rango_clave|nullable|string|max:32',
            'clave_hasta' => 'required_if:filtro,rango_clave|nullable|string|max:32',
            'buscar_texto' => 'required_if:filtro,busqueda|nullable|string|max:255',
            'tipo_fecha' => 'nullable|in:creacion,modificacion',
            'fecha_desde' => 'nullable|date_format:Y-m-d',
            'fecha_hasta' => 'nullable|date_format:Y-m-d' . ($request->filled('fecha_desde') ? '|after_or_equal:fecha_desde' : ''),
        ]);

        ini_set('memory_limit', '1024M');
        if (function_exists('set_time_limit')) {
            set_time_limit(600);
        }

        $query = ProductoServicio::query();

        switch ($request->filtro) {
            case 'clave_unica':
                $query->where('productosyservicios.clave', $request->clave_unica);
                break;
            case 'rango_clave':
                $query->whereBetween('productosyservicios.clave', [$request->clave_desde, $request->clave_hasta]);
                break;
            case 'busqueda':
                $query->where(function($q) use ($request) {
                    $q->where('productosyservicios.clave', 'LIKE', '%' . $request->buscar_texto . '%')
                      ->orWhere('productosyservicios.descripcion', 'LIKE', '%' . $request->buscar_texto . '%');
                });
                break;
            case 'todos':
            default:
                break;
        }

        // El rango de fechas es opcional y se combina con el filtro seleccionado.
        $columnaFecha = $request->input('tipo_fecha') === 'modificacion'
            ? 'productosyservicios.updated_at'
            : 'productosyservicios.created_at';

        if ($request->filled('fecha_desde')) {
            $query->where($columnaFecha, '>=', $request->input('fecha_desde') . ' 00:00:00');
        }

        if ($request->filled('fecha_hasta')) {
            // Límite exclusivo del día siguiente: incluye todo el día final.
            $limite = \Illuminate\Support\Carbon::parse($request->input('fecha_hasta'))
                ->addDay()->toDateString();
            $query->where($columnaFecha, '<', $limite . ' 00:00:00');
        }

        if (!$query->exists()) {
            return back()->with('error', 'No se encontraron productos/servicios con los filtros seleccionados.');
        }

        return Excel::download(new ProductosServiciosExport($query), 'productos_servicios_' . date('Y-m-d_His') . '.xlsx');
    }
}