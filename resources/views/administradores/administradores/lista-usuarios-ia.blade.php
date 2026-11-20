@php($credencialIa = session('credencial_temporal_ia'))

<section class="card mb-4 usuario-section" data-tipo="ia">
    <div class="card-header bg-secondary text-white">
        <h2 class="h5 mb-0">Usuarios exclusivos de IA ({{ $usuariosIa?->count() ?? 0 }})</h2>
    </div>
    <div class="card-body">
        @if ($usuariosIa === null)
            <p class="text-muted mb-0">La lista estará disponible cuando exista la tabla de usuarios de IA.</p>
        @elseif ($usuariosIa->isEmpty())
            <p class="text-muted mb-0">Aún no hay usuarios exclusivos de IA.</p>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Nombre completo</th>
                            <th scope="col">Puesto</th>
                            <th scope="col">Correo</th>
                            <th scope="col">Contraseña temporal</th>
                            <th scope="col">Fecha de registro</th>
                            <th scope="col">Permiso</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($usuariosIa as $usuarioIa)
                            <tr class="table-row" data-nombre="{{ strtolower($usuarioIa->nombres . ' ' . $usuarioIa->apellidos) }}"
                                data-email="{{ strtolower($usuarioIa->mail) }}">
                                <td>{{ $usuarioIa->nombres }} {{ $usuarioIa->apellidos }}</td>
                                <td>{{ $usuarioIa->puesto }}</td>
                                <td>{{ $usuarioIa->mail }}</td>
                                <td>
                                    <form method="POST" action="{{ route('usuarios-ia.contrasena-temporal', ['id' => $usuarioIa->getKey()]) }}"
                                          onsubmit="event.preventDefault(); GenerarPass(event.submitter)">
                                        @csrf
                                        <div class="input-group">
                                            <input type="text" class="form-control pass-temp-field" aria-label="Contraseña temporal"
                                                   value="{{ ($credencialIa['mail'] ?? null) === $usuarioIa->mail ? $credencialIa['password'] : 'Genera una contraseña temporal' }}" readonly>
                                            <button type="submit" class="btn btn-outline-secondary"
                                                    data-user-id="{{ $usuarioIa->getKey() }}" data-user-type="usuarios_ia"
                                                    aria-label="Generar contraseña temporal para {{ $usuarioIa->nombres }} {{ $usuarioIa->apellidos }}"
                                                    title="Generar contraseña temporal">
                                                <i class="fas fa-sync-alt" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </form>
                                </td>
                                <td>{{ $usuarioIa->created_at->format('d/m/Y') }}</td>
                                <td>@include('administradores.administradores.boton-acceso-ia', ['usuario' => $usuarioIa])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
