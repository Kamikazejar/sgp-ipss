{{-- Detalle de una solicitud. Lo usan el estudiante ($modoRevision = false) y coordinación (true). --}}
@php
    $estudiante = $solicitud->estudiante;
    $centro = $solicitud->centroPractica;
    $supervisor = $solicitud->supervisor;
    $estado = $solicitud->estado_actual;
    $rutaDescarga = $modoRevision ? 'coordinator.practices.documents.download' : 'student.practices.documents.download';
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Solicitud N.º {{ $solicitud->folio }}</h2>
    </x-slot>

    @if (session('practice_success'))
        <div class="sgp-confirmation">
            <strong>{{ session('practice_success') }}</strong>
        </div>
    @endif

    <div class="sgp-detail-panel">
        <h3>Información de la solicitud</h3>

        <div class="sgp-detail-grid">
            <div class="sgp-detail-field">
                <strong>Modalidad</strong>
                {{ $solicitud->modalidad->nombre }}
            </div>

            <div class="sgp-detail-field">
                <strong>Estado actual</strong>
                <span class="sgp-status {{ $estado?->codigo }}">{{ $estado?->nombre ?? 'Sin estado' }}</span>
            </div>

            <div class="sgp-detail-field">
                <strong>Fecha de envío</strong>
                {{ $solicitud->created_at->format('d/m/Y H:i') }}
            </div>

            <div class="sgp-detail-field">
                <strong>Periodo</strong>
                {{ $solicitud->periodo->nombre }}
            </div>

            <div class="sgp-detail-field">
                <strong>Fechas de la práctica</strong>
                {{ $solicitud->fecha_inicio_practica->format('d/m/Y') }} al {{ $solicitud->fecha_termino_practica->format('d/m/Y') }}
            </div>

            @if ($solicitud->horas_comprometidas)
                <div class="sgp-detail-field">
                    <strong>Horas</strong>
                    {{ $solicitud->horas_comprometidas }}
                </div>
            @endif

            @if ($estudiante->carrera->otorga_titulo_intermedio)
                <div class="sgp-detail-field">
                    <strong>Título intermedio</strong>
                    {{ $solicitud->titulo_intermedio ? 'Sí' : 'No' }}
                </div>
            @endif
        </div>
    </div>

    <div class="sgp-detail-panel">
        <h3>Datos del estudiante</h3>

        <div class="sgp-detail-grid">
            @foreach ([
                'Nombre completo' => $estudiante->usuario->nombre_completo,
                'RUT' => $estudiante->rut,
                'Correo institucional' => $estudiante->usuario->email,
                'Carrera' => $estudiante->carrera->nombre,
                'Teléfono' => $estudiante->telefono,
                'Domicilio' => $estudiante->direccion.', '.$estudiante->comuna->nombre,
            ] as $etiqueta => $valor)
                <div class="sgp-detail-field">
                    <strong>{{ $etiqueta }}</strong>
                    {{ $valor }}
                </div>
            @endforeach
        </div>
    </div>

    @if ($centro || $solicitud->cargo)
        <div class="sgp-detail-panel">
            <h3>Antecedentes de la práctica</h3>

            <div class="sgp-detail-grid">
                @foreach (array_filter([
                    'Empresa' => $centro?->razon_social,
                    'RUT empresa' => $centro?->rut_empresa,
                    'Giro' => $centro?->giro,
                    'Dirección empresa' => $centro ? $centro->direccion.', '.$centro->comuna->nombre.' ('.$centro->comuna->region->nombre.')' : null,
                    'Teléfono empresa' => $centro?->telefono,
                    'Correo empresa' => $centro?->email,
                    'Supervisor' => $supervisor?->nombre,
                    'RUT supervisor' => $supervisor?->rut,
                    'Cargo supervisor' => $supervisor?->cargo,
                    'Departamento' => $supervisor?->departamento,
                    'Teléfono supervisor' => $supervisor?->telefono,
                    'Celular supervisor' => $supervisor?->celular,
                    'Correo supervisor' => $supervisor?->email,
                    'Cargo del estudiante' => $solicitud->cargo,
                    'Horario' => $solicitud->horario,
                    'Tipo de contrato' => $solicitud->contrato_indefinido ? 'Indefinido' : null,
                ], 'filled') as $etiqueta => $valor)
                    <div class="sgp-detail-field">
                        <strong>{{ $etiqueta }}</strong>
                        {{ $valor }}
                    </div>
                @endforeach
            </div>

            @if ($solicitud->descripcion_funciones)
                <div class="sgp-detail-field mt-6">
                    <strong>Funciones</strong>
                    {{ $solicitud->descripcion_funciones }}
                </div>
            @endif
        </div>
    @endif

    <div class="sgp-detail-panel">
        <h3>Documentación adjunta</h3>

        @if ($solicitud->documentos->isEmpty())
            <p>No hay documentos adjuntos en esta solicitud.</p>
        @else
            <div class="sgp-table-container">
                <table class="sgp-table">
                    <thead>
                        <tr>
                            <th>Tipo de documento</th>
                            <th>Nombre del archivo</th>
                            <th>Tamaño</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($solicitud->documentos as $documento)
                            <tr>
                                <td>{{ $documento->tipoDocumento->nombre }}</td>
                                <td>{{ $documento->nombre_original }}</td>
                                <td>{{ number_format($documento->tamano_kb, 0, ',', '.') }} KB</td>
                                <td>
                                    <a href="{{ route($rutaDescarga, ['solicitud' => $solicitud->id, 'documento' => $documento->id]) }}">
                                        Descargar PDF ↓
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="sgp-detail-panel">
        <h3>Historial de estados</h3>

        <div class="sgp-table-container">
            <table class="sgp-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Registrado por</th>
                        <th>Comentario</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($solicitud->historial as $registro)
                        <tr>
                            <td>{{ $registro->created_at->format('d/m/Y H:i') }}</td>
                            <td><span class="sgp-status {{ $registro->estado->codigo }}">{{ $registro->estado->nombre }}</span></td>
                            <td>{{ $registro->usuario->nombre_completo }}</td>
                            <td>{{ $registro->comentario ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <a href="{{ route($modoRevision ? 'coordinator.practices.index' : 'student.practices.index') }}" class="sgp-back">
        {{ $modoRevision ? '← Volver a solicitudes recibidas' : '← Volver a mis solicitudes' }}
    </a>

</x-app-layout>
