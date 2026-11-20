<div class="form-section">
    <h5 class="section-title"><i class="fas fa-paperclip me-2" aria-hidden="true"></i>Documentos del contrato</h5>
    @if ($editable)
        <p class="text-muted small">Hasta cuatro archivos PDF, XLS o XLSX por etiqueta. Selecciona los archivos y pulsa {{ $botonGuardar ?? 'Actualizar Contrato' }}.</p>
        @error('documentos')
            <p class="text-danger">{{ $message }}</p>
        @enderror
    @endif

    <div class="row">
        @foreach (\App\Models\Contrato::DOCUMENTOS as $tipo => $etiqueta)
            <div class="col-lg-6 mb-3">
                <div class="card h-100 p-3">
                    <h6 class="form-label-custom">{{ $etiqueta }}</h6>
                    @php
                        $hayDocumentos = false;
                    @endphp

                    @foreach (\App\Models\Contrato::SUFIJOS_DOCUMENTOS as $sufijo)
                        @php
                            $clave = $tipo . $sufijo;
                            $documento = $contrato->documentos[$clave] ?? null;
                        @endphp
                        @continue(!$editable && !$documento)

                        <div class="row align-items-start mb-2">
                            @if ($editable)
                                <div class="{{ $documento ? 'col-sm-6' : 'col-12' }} mb-2">
                                    <label class="small" for="documento_{{ $clave }}">Archivo {{ $loop->iteration }}</label>
                                    <input type="file" name="documentos[{{ $clave }}]" id="documento_{{ $clave }}"
                                           class="form-control @error('documentos.' . $clave) is-invalid @enderror"
                                           accept=".pdf,.xls,.xlsx">
                                    @error('documentos.' . $clave)
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            @endif
                            @if ($documento)
                                @php
                                    $hayDocumentos = true;
                                    $url = route('contratos.documentos.show', ['id' => $contrato->id, 'tipo' => $clave]);
                                @endphp
                                <div class="{{ $editable ? 'col-sm-6' : 'col-12' }}">
                                    @if ($documento['extension'] === 'pdf')
                                        <iframe src="{{ $url }}#toolbar=0&navpanes=0&scrollbar=0"
                                                class="w-100 rounded border mb-2" style="height: 160px;"
                                                loading="lazy" title="Miniatura de {{ $etiqueta }}, archivo {{ $loop->iteration }}"></iframe>
                                        <p class="small text-muted text-break mb-2">{{ $documento['nombre'] }}</p>
                                        <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"
                                           aria-label="Ver PDF de {{ $etiqueta }}, archivo {{ $loop->iteration }}, en una pestaña nueva">
                                            <i class="fas fa-eye me-1" aria-hidden="true"></i> Ver PDF
                                        </a>
                                    @else
                                        <p class="small text-muted text-break mb-2">{{ $documento['nombre'] }}</p>
                                        <a href="{{ $url }}" class="btn btn-sm btn-outline-success" download
                                           aria-label="Descargar Excel de {{ $etiqueta }}, archivo {{ $loop->iteration }}">
                                            <i class="fas fa-file-excel me-1" aria-hidden="true"></i> Descargar Excel
                                        </a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach

                    @if (!$editable && !$hayDocumentos)
                        <small class="text-muted">Sin archivo</small>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
