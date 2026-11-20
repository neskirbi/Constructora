<!DOCTYPE html>
<html lang="es">
<head>
    @include('header')
    <title>{{ Empresa() }} | Agregar usuario de IA</title>
</head>
<body>
    <div class="main-container">
        @include('administradores.sidebar')
        <main class="main-content" id="mainContent">
            @include('administradores.navbar')

            <div class="content-area">
                <div class="container-fluid py-4">
                    <h1 class="h3 mb-4">Agregar usuario exclusivo de IA</h1>
                    @unless ($altaDisponible)
                        <p class="alert alert-warning" role="status">El alta estará disponible cuando existan las tablas de usuarios y permisos de IA.</p>
                    @endunless
                    <div class="card">
                        <div class="card-body">
                            <form method="POST" action="{{ route('usuarios-ia.store') }}">
                                @csrf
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
                                                   value="{{ old($campo) }}" autocomplete="{{ $autocomplete }}"
                                                   maxlength="{{ $longitud }}" required>
                                            @error($campo)
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    @endforeach
                                </div>
                                <p class="form-text mt-3">Al guardar se activará el permiso de IA y se mostrará la contraseña temporal en el Gestor de Usuarios.</p>
                                <div class="d-flex justify-content-end gap-2">
                                    <a href="{{ route('administradores.index') }}" class="btn btn-secondary">Cancelar</a>
                                    <button type="submit" class="btn btn-primary" @disabled(!$altaDisponible)>Guardar usuario de IA</button>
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
