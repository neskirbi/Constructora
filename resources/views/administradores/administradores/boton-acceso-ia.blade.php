@php($activo = isset($accesosIa[$usuario->getTable()][$usuario->getKey()]))

<button type="button" class="btn btn-sm {{ $activo ? 'btn-success' : 'btn-outline-primary' }}"
        data-abrir-acceso-ia
        data-url="{{ route('administradores.acceso-ia.update', ['tipo' => $usuario->getTable(), 'id' => $usuario->getKey()]) }}"
        data-activo="{{ $activo ? '1' : '0' }}"
        data-usuario="{{ $usuario->nombres }} {{ $usuario->apellidos }} ({{ $usuario->mail }})">
    <i class="{{ $activo ? 'fas fa-check' : 'fas fa-robot' }}" aria-hidden="true"></i>
    <span>{{ $activo ? 'Acceso a IA activo' : 'Activar acceso a IA' }}</span>
</button>
