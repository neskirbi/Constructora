@php($titulo = $usuarioIa ? 'Editar usuario exclusivo de IA' : 'Agregar usuario exclusivo de IA')
<!DOCTYPE html>
<html lang="es">
<head>
    @include('header')
    <title>{{ Empresa() }} | {{ $titulo }}</title>
    @if ($usuarioIa)
        @include('administradores.administradores.estilos-edicion-usuario')
    @endif
</head>
<body>
    <div class="main-container">
        @include('toast.toasts')
        @include('administradores.sidebar')
        <main class="main-content" id="mainContent">
            @include('administradores.navbar')

            <div class="content-area">
                <div class="container-fluid py-4">
                    @if ($usuarioIa)
                        <div class="admin-header">
                            <div class="row align-items-center gy-3">
                                <div class="col-md-8 d-flex align-items-center">
                                    <div class="admin-avatar flex-shrink-0 me-4" aria-hidden="true">
                                        {{ mb_substr($usuarioIa->nombres, 0, 1) }}{{ mb_substr($usuarioIa->apellidos, 0, 1) }}
                                    </div>
                                    <div>
                                        <h1 class="h2 mb-1">{{ $usuarioIa->nombres }} {{ $usuarioIa->apellidos }}</h1>
                                        <div class="d-flex align-items-center flex-wrap gap-2">
                                            <span class="badge badge-admin bg-secondary">Usuario exclusivo de IA</span>
                                            <span class="text-white-50">
                                                <i class="far fa-calendar me-1" aria-hidden="true"></i>
                                                Registrado: {{ $usuarioIa->created_at->format('d/m/Y') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4 text-md-end">
                                    <a href="{{ route('administradores.index') }}" class="btn btn-light">
                                        <i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Volver a la lista
                                    </a>
                                </div>
                            </div>
                        </div>
                    @else
                        <h1 class="h3 mb-4">{{ $titulo }}</h1>
                    @endif
                    @unless ($altaDisponible)
                        <p class="alert alert-warning" role="status">El alta estará disponible cuando existan las tablas de usuarios y permisos de IA.</p>
                    @endunless
                    <div class="card">
                        @if ($usuarioIa)
                            <div class="card-header bg-primary text-white">
                                <h2 class="h5 mb-0"><i class="fas fa-edit me-2" aria-hidden="true"></i>Editar usuario de IA</h2>
                            </div>
                        @endif
                        <div class="card-body">
                            <form method="POST" action="{{ $usuarioIa ? route('usuarios-ia.update', $usuarioIa) : route('usuarios-ia.store') }}">
                                @csrf
                                @if ($usuarioIa)
                                    @method('PATCH')
                                @endif
                                <div class="row g-3">
                                    @foreach ([
                                        'nombres' => ['Nombres', 'text', 'given-name', 150],
                                        'apellidos' => ['Apellidos', 'text', 'family-name', 150],
                                        'puesto' => ['Puesto', 'text', 'organization-title', 150],
                                        'mail' => ['Correo institucional', 'email', 'email', 50],
                                    ] as $campo => [$etiqueta, $tipo, $autocomplete, $longitud])
                                        <div class="col-md-6">
                                            <label for="{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                                            <input id="{{ $campo }}" name="{{ $campo }}" type="{{ $tipo }}"
                                                   class="form-control @error($campo) is-invalid @enderror"
                                                   value="{{ old($campo, $usuarioIa?->{$campo}) }}" autocomplete="{{ $autocomplete }}"
                                                   maxlength="{{ $longitud }}" required>
                                            @error($campo)
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    @endforeach
                                </div>
                                @unless ($usuarioIa)
                                    <p class="form-text mt-3">Al guardar se activará el permiso de IA y se mostrará la contraseña temporal en el Gestor de Usuarios.</p>
                                @endunless
                                <div class="d-flex justify-content-end gap-2 mt-3">
                                    <a href="{{ route('administradores.index') }}" class="btn btn-secondary">
                                        <i class="fas fa-times me-2" aria-hidden="true"></i>Cancelar
                                    </a>
                                    <button type="submit" class="btn btn-primary" @disabled(!$altaDisponible)>
                                        <i class="fas fa-save me-2" aria-hidden="true"></i>{{ $usuarioIa ? 'Guardar cambios' : 'Guardar usuario de IA' }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    @include('footer')
</body>
</html>
