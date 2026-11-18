<div class="form-section">
    <h5 class="section-title"><i class="fas fa-paperclip me-2" aria-hidden="true"></i>Documentos del contrato</h5>
    @if ($editable)
        <p class="text-muted small">PDF, XLS o XLSX, hasta 10 MB por archivo. Selecciona los archivos y pulsa {{ $botonGuardar ?? 'Actualizar Contrato' }}.</p>
        @error('documentos')
            <p class="text-danger">{{ $message }}</p>
        @enderror
    @endif

    <div class="row">
        @foreach (\App\Models\Contrato::DOCUMENTOS as $tipo => $etiqueta)
            @php
                $documento = $contrato->documentos[$tipo] ?? null;
                $url = $documento ? route('contratos.documentos.show', ['id' => $contrato->id, 'tipo' => $tipo]) : null;
            @endphp
            <div class="col-lg-6 mb-3">
                <div class="card h-100 p-3">
                    @if ($editable)
                        <label class="form-label-custom" for="documento_{{ $tipo }}">{{ $etiqueta }}</label>
                    @else
                        <h6 class="form-label-custom">{{ $etiqueta }}</h6>
                    @endif
                    <div class="row align-items-start">
                        @if ($editable)
                            <div class="{{ $documento ? 'col-sm-6' : 'col-12' }} mb-2">
                                <input type="file" name="documentos[{{ $tipo }}]" id="documento_{{ $tipo }}"
                                       class="form-control @error('documentos.' . $tipo) is-invalid @enderror"
                                       accept=".pdf,.xls,.xlsx">
                                @error('documentos.' . $tipo)
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif
                        <div class="{{ $editable && $documento ? 'col-sm-6' : 'col-12' }}">
                            @if ($documento)
                                @if ($documento['extension'] === 'pdf')
                                    <iframe src="{{ $url }}#toolbar=0&navpanes=0&scrollbar=0"
                                            class="w-100 rounded border mb-2" style="height: 160px;"
                                            loading="lazy" title="Miniatura de {{ $etiqueta }}"></iframe>
                                    <p class="small text-muted text-break mb-2">
                                        {{ $documento['nombre'] }}
                                    </p>
                                    <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary"
                                       aria-label="Ver PDF de {{ $etiqueta }} en una pestaña nueva">
                                        <i class="fas fa-eye me-1" aria-hidden="true"></i> Ver PDF
                                    </a>
                                @else
                                    <p class="small text-muted text-break mb-2">
                                        {{ $documento['nombre'] }}
                                    </p>
                                    <a href="{{ $url }}" class="btn btn-sm btn-outline-success" download
                                       aria-label="Descargar Excel de {{ $etiqueta }}">
                                        <i class="fas fa-file-excel me-1" aria-hidden="true"></i> Descargar Excel
                                    </a>
                                @endif
                            @else
                                <small class="text-muted">Sin archivo</small>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
