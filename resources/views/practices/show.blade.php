<x-app-layout>

    <x-slot name="header">
        <h2>Detalle de solicitud N.º {{ $application->id }}</h2>
    </x-slot>

    <div class="sgp-detail-panel">

        <h3>Información de la solicitud</h3>

        <div class="sgp-detail-grid">

            <div class="sgp-detail-field">
                <strong>Modalidad</strong>
                {{ $application->modality->nombre }}
            </div>

            <div class="sgp-detail-field">
                <strong>Estado actual</strong>

                <span class="sgp-status {{ $application->status->codigo }}">
                    {{ $application->status->nombre }}
                </span>
            </div>

            <div class="sgp-detail-field">
                <strong>Fecha de envío</strong>
                {{ $application->fecha_envio?->format('d/m/Y H:i') ?? 'Sin fecha' }}
            </div>

            <div class="sgp-detail-field">
                <strong>Período académico</strong>
                {{ $application->periodo_academico }}
            </div>

        </div>

    </div>

    <div class="sgp-detail-panel">

        <h3>Datos del estudiante</h3>

        @php
            $studentFields = [
                'nombre_estudiante' => 'Nombre completo',
                'rut_estudiante' => 'RUT',
                'correo_estudiante' => 'Correo institucional',
                'carrera' => 'Carrera',
                'telefono' => 'Teléfono',
                'direccion' => 'Dirección',
                'comuna' => 'Comuna',
            ];
        @endphp

        <div class="sgp-detail-grid">

            @foreach ($studentFields as $field => $label)

                <div class="sgp-detail-field">
                    <strong>{{ $label }}</strong>
                    {{ $application->{$field} }}
                </div>

            @endforeach

        </div>

    </div>

    @if ($application->background)

        <div class="sgp-detail-panel">

            <h3>Antecedentes de la práctica o actividad laboral</h3>

            @php
                $background = $application->background;

                $backgroundFields = [
                    'empresa_nombre' => 'Empresa o razón social',
                    'empresa_rut' => 'RUT empresa',
                    'empresa_giro' => 'Giro',
                    'empresa_direccion' => 'Dirección empresa',
                    'empresa_region' => 'Región',
                    'empresa_comuna' => 'Comuna',
                    'empresa_telefono' => 'Teléfono empresa',
                    'supervisor_nombre' => 'Nombre del supervisor',
                    'supervisor_cargo' => 'Cargo del supervisor',
                    'supervisor_departamento' => 'Departamento o área',
                    'supervisor_telefono' => 'Teléfono supervisor',
                    'supervisor_celular' => 'Celular supervisor',
                    'supervisor_correo' => 'Correo supervisor',
                    'cargo_practicante' => 'Cargo o función',
                    'horario' => 'Horario',
                ];
            @endphp

            <div class="sgp-detail-grid">

                @foreach ($backgroundFields as $field => $label)

                    @if (filled($background->{$field}))

                        <div class="sgp-detail-field">
                            <strong>{{ $label }}</strong>
                            {{ $background->{$field} }}
                        </div>

                    @endif

                @endforeach

                @if ($background->fecha_inicio)

                    <div class="sgp-detail-field">
                        <strong>Fecha de inicio</strong>
                        {{ $background->fecha_inicio->format('d/m/Y') }}
                    </div>

                @endif

                @if ($background->contrato_indefinido)

                    <div class="sgp-detail-field">
                        <strong>Tipo de contrato</strong>
                        Indefinido
                    </div>

                @elseif ($background->fecha_termino)

                    <div class="sgp-detail-field">
                        <strong>Fecha de término</strong>
                        {{ $background->fecha_termino->format('d/m/Y') }}
                    </div>

                @endif

            </div>

            @if ($background->funciones)

                <div class="sgp-detail-field mt-6">
                    <strong>Funciones desarrolladas</strong>
                    {{ $background->funciones }}
                </div>

            @endif

        </div>

    @endif

    <div class="sgp-detail-panel">

        <h3>Documentación adjunta</h3>

        @php
            $documentLabels = [
                'ficha_inscripcion' => 'Ficha de inscripción',
                'rtm_inicial' => 'Registro de Trabajo Mensual',
                'certificado_antiguedad' => 'Certificado de antigüedad laboral',
                'certificado_cotizaciones' => 'Certificado de cotizaciones',
                'carpeta_tributaria' => 'Carpeta tributaria',
                'antecedentes_emprendimiento' => 'Antecedentes del emprendimiento',
            ];
        @endphp

        @if ($documents->isEmpty())

            <p>No hay documentos adjuntos en esta solicitud.</p>

        @else

            <div class="sgp-table-container">

                <table class="sgp-table">

                    <thead>
                        <tr>
                            <th>Tipo de documento</th>
                            <th>Nombre del archivo</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>

                        @foreach ($documents as $document)

                            <tr>

                                <td>
                                    {{ $documentLabels[$document->tipo] ?? $document->tipo }}
                                </td>

                                <td>
                                    {{ $document->nombre_original }}
                                </td>

                                <td>

                                    <a href="{{ route(($reviewMode ?? false) ? 'coordinator.practices.documents.download' : 'student.practices.documents.download', [
                                        'application' => $application->id,
                                        'document' => $document->id,
                                    ]) }}">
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

    <a href="{{ route(($reviewMode ?? false) ? 'coordinator.practices.index' : 'student.practices.index') }}"
    class="sgp-back">

        {{ ($reviewMode ?? false)
            ? '← Volver a solicitudes recibidas'
            : '← Volver a mis solicitudes' }}

    </a>

</x-app-layout>
