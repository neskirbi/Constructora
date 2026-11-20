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
                            <th scope="col">Acciones</th>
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
                                    <div class="input-group">
                                        <input type="text" class="form-control pass-temp-field" aria-label="Contraseña temporal"
                                               value="{{ $usuarioIa->temporalVisible() }}"
                                               placeholder="Genera una contraseña temporal" readonly>
                                        <button type="button" class="btn btn-outline-secondary" onclick="GenerarPass(this)"
                                                data-user-id="{{ $usuarioIa->getKey() }}" data-user-type="usuarios_ia"
                                                aria-label="Generar contraseña temporal para {{ $usuarioIa->nombres }} {{ $usuarioIa->apellidos }}"
                                                title="Generar contraseña temporal">
                                            <i class="fas fa-sync-alt" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                                <td>{{ $usuarioIa->created_at->format('d/m/Y') }}</td>
                                <td>
                                    @include('administradores.administradores.boton-acceso-ia', ['usuario' => $usuarioIa])
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('usuarios-ia.edit', $usuarioIa) }}"
                                       title="Editar" aria-label="Editar usuario de IA">
                                        <i class="fas fa-edit" aria-hidden="true"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-user-btn"
                                            title="Eliminar" aria-label="Eliminar usuario de IA"
                                            data-user-name="{{ $usuarioIa->nombres }} {{ $usuarioIa->apellidos }}"
                                            data-user-type="Usuario exclusivo de IA"
                                            data-delete-url="{{ route('usuarios-ia.destroy', $usuarioIa) }}">
                                        <i class="fas fa-trash" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
