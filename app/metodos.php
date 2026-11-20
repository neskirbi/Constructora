<?php

use App\Models\Administrador;
use App\Models\AIngreso;
use App\Models\ADestajo;
use App\Models\ACompra;
use App\Models\Contrato;
use App\Models\Ingreso;
use App\Models\AmpliacionMonto;
use App\Models\UsuarioIa;
use Illuminate\Support\Facades\Schema;

date_default_timezone_set('America/Mexico_City');


function Memoria(){
    set_time_limit(0);
    ini_set('memory_limit', '-1');
    ini_set('max_execution_time', 0); 
    ini_set('post_max_size', '30G');
}

function Version(){
    return 10;
}

function GenerarPass(){  
    return \Illuminate\Support\Str::random(8);
}


/**
 * Path Fotos
 */
function ProyectName(){
    return '';
}

function Empresa(){
    return 'Constructora';
}


function GetUuid(){
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40); 
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80); 
    return str_replace("-","",vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4)));
}


    function ValidarMail($mail)
    {
        // Administradores Generales
        if ($administrador = Administrador::where('mail', $mail)->first()) {
            return ['existe' => true, 'tabla' => 'administradores', 'modelo' => $administrador];
        }

        // Administradores de Ingresos
        if ($aingreso = Aingreso::where('mail', $mail)->first()) {
            return ['existe' => true, 'tabla' => 'aingresos', 'modelo' => $aingreso];
        }

        // Administradores de Destajos
        if ($adestajo = Adestajo::where('mail', $mail)->first()) {
            return ['existe' => true, 'tabla' => 'adestajos', 'modelo' => $adestajo];
        }

        // Administradores de Compras
        if ($acompra = Acompra::where('mail', $mail)->first()) {
            return ['existe' => true, 'tabla' => 'acompras', 'modelo' => $acompra];
        }

        if (Schema::hasTable('usuarios_ia') && ($usuarioIa = UsuarioIa::where('mail', $mail)->first())) {
            return ['existe' => true, 'tabla' => 'usuarios_ia', 'modelo' => $usuarioIa];
        }

        return ['existe' => false, 'tabla' => '', 'modelo' => null];
    }


    function GetNombre() {
        // Intenta con cada guard en orden de prioridad
        if (Auth::guard('administradores')->check()) {
            $user = Auth::guard('administradores')->user();
            return trim($user->nombres . ' ' . $user->apellidos);
        }
        
        if (Auth::guard('aingresos')->check()) {
            $user = Auth::guard('aingresos')->user();
            return trim($user->nombres . ' ' . $user->apellidos);
        }
        
        if (Auth::guard('adestajos')->check()) {
            $user = Auth::guard('adestajos')->user();
            return trim($user->nombres . ' ' . $user->apellidos);
        }
        
        if (Auth::guard('acompras')->check()) {
            $user = Auth::guard('acompras')->user();
            return trim($user->nombres . ' ' . $user->apellidos);
        }
        
        return 'Invitado';
    }

 
    function GetRol()
    {
        // Verificar cada guard en orden según tu config/auth.php
        
        // 1. Administradores (guard por defecto)
        if (Auth::guard('administradores')->check()) {
            $user = Auth::guard('administradores')->user();
            return ($user->principal == 1) ? 'Administrador Principal' : 'Administrador General';
        }
        
        // 2. Administrador de Ingresos
        if (Auth::guard('aingresos')->check()) {
            return 'Administrador de Ingresos';
        }
        
        // 3. Administrador de Destajos
        if (Auth::guard('adestajos')->check()) {
            return 'Administrador de Destajos';
        }
        
        // 4. Administrador de Compras
        if (Auth::guard('acompras')->check()) {
            return 'Administrador de Compras';
        }
        
        // 5. Usuario Web (si existe)
        if (Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();
            // Si el modelo User tiene campo 'rol' o similar
            if (isset($user->rol)) {
                return ucfirst($user->rol);
            }
            return 'Usuario';
        }
        
        // Si no hay usuario autenticado
        return 'No autenticado';
    }

     function GetId() {
        // Intenta con cada guard en orden de prioridad
        if (Auth::guard('administradores')->check()) {
            $user = Auth::guard('administradores')->user();
            return trim($user->id);
        }
        
        if (Auth::guard('aingresos')->check()) {
            $user = Auth::guard('aingresos')->user();
            return trim($user->id);
        }
        
        if (Auth::guard('adestajos')->check()) {
            $user = Auth::guard('adestajos')->user();
            return trim($user->id);
        }
        
        if (Auth::guard('acompras')->check()) {
            $user = Auth::guard('acompras')->user();
            return trim($user->id);
        }
        
        return 'Invitado';
    }

    function Guard() {
        // Intenta con cada guard en orden de prioridad
        if (Auth::guard('administradores')->check()) {
            return 'administradores';
        }
        
        if (Auth::guard('aingresos')->check()) {
            return 'aingresos';
        }
        
        if (Auth::guard('adestajos')->check()) {
            return 'adestajos';
        }
        
        if (Auth::guard('acompras')->check()) {
            return 'acompras';
        }
        
        return null; // o 'invitado' si prefieres
    }

    function SiguienteClaveProveedor(){
        // Obtener la clave más grande (como es varchar, convertir a número)
        $maxClave = DB::table('proveedores_servicios')
            ->select(DB::raw('MAX(CAST(clave AS UNSIGNED)) as max_clave'))
            ->value('max_clave');
        return $maxClave ? $maxClave + 1 : 1;
    }

    function TotalContrato($id){
        

        $monto = Contrato::select(DB::raw('SUM(contratos.total) as monto'))
            ->where('id', $id)
            ->first(); 

        $taotalcontrato = $monto->monto ?? 0;


        $extenciones = AmpliacionMonto::select(DB::raw('SUM(ampliacionesmonto.total) as monto'))
            ->where('id_contrato', $id)
            ->first(); 

        $extenciones = $extenciones->monto ?? 0;


        $total = ($taotalcontrato + $extenciones) ; 
        
        
        
        // Actualizar correctamente
        Contrato::where('id', $id)
            ->update(['total_contrato' => $total]);
        
    }

    function TotalIngresos($id){
        


        $facturado = Ingreso::select(DB::raw('SUM(ingresos.total_estimacion_con_iva) as ingresos'))
            ->where('id_contrato', $id)
            ->first(); 

        // Extraer el valor, manejar null
        $totalFacturado = $facturado->ingresos ?? 0;

      
        
        
        
        // Actualizar correctamente
        Contrato::where('id', $id)
            ->update(['total_facturado' => $totalFacturado]);
        
    }


    function TotalLiquido($id){
        


        $facturado = Ingreso::select(DB::raw('SUM(ingresos.estimado_menos_deducciones) as liquido_a_cobrar'),
        DB::raw('SUM(ingresos.liquido_cobrado) as liquido_cobrado'))
            ->where('id_contrato', $id)
            ->first(); 

        // Extraer el valor, manejar null
        $total_liquidoacobrar = $facturado->liquido_a_cobrar ?? 0;
        $total_liquidocobrado = $facturado->liquido_cobrado ?? 0;

      
        
        
        
        // Actualizar correctamente
        Contrato::where('id', $id)
            ->update(['liquido_a_cobrar' => $total_liquidoacobrar,
            'liquido_cobrado' => $total_liquidocobrado]);
        
    }

    function Comentarios(){
        //Escribir simpre arriba de esta funcion las nuevas funciones.
        //No dejar tanto puto espacio aqui abajo por que si no vale puritita verga la libreria de exportar a excel, PINCHE MAMADA!!!!
    }
?>
