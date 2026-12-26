{{--
    Comprobante de inscripción (HU-01, escenario 1): constancia de que la solicitud se recibió,
    con el requisito de horas de la modalidad. Se imprime o se guarda como PDF desde el navegador
    (no hay librería de PDF). No usa el layout de la aplicación: al imprimir no salen el menú ni
    los botones (.sgp-no-imprimir).
--}}
@php
    $estudiante = $solicitud->estudiante;
    $centro = $solicitud->centroPractica;
    $supervisor = $solicitud->supervisor;
    $esClinica = $solicitud->modalidad->esClinica();
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Comprobante de inscripción N.º {{ $solicitud->folio }} | SGP-IPSS</title>

        <link rel="stylesheet" href="{{ asset('css/sgp.css') }}">
    </head>

    <body class="sgp-comprobante-pagina">

        <nav class="sgp-comprobante-acciones sgp-no-imprimir">
            <a href="{{ route('student.practices.show', $solicitud) }}" class="sgp-back">← Volver a la solicitud</a>
            <button type="button" class="sgp-primary-button" onclick="window.print()">Imprimir o guardar como PDF</button>
        </nav>

        <main class="sgp-comprobante">

            <header>
                <p class="sgp-comprobante-institucion">Instituto Profesional San Sebastián · Gestión de Prácticas Profesionales</p>
                <h1>Comprobante de inscripción de práctica profesional</h1>
                <p class="sgp-comprobante-folio">Solicitud N.º <strong>{{ $solicitud->folio }}</strong></p>
            </header>

            <section>
                <h2>Solicitud</h2>

                <dl>
                    @foreach (array_filter([
                        'Recibida el' => $solicitud->created_at->format('d/m/Y \a \l\a\s H:i'),
                        'Periodo' => $solicitud->periodo->nombre,
                        'Modalidad' => $solicitud->modalidad->nombre,
                        'Estado actual' => $solicitud->estado_actual?->nombre,
                        'Fechas de la práctica' => $solicitud->fecha_inicio_practica->format('d/m/Y')
                            .' al '.$solicitud->fecha_termino_practica->format('d/m/Y'),
                        'Título intermedio' => $estudiante->carrera->otorga_titulo_intermedio
                            ? ($solicitud->titulo_intermedio ? 'Sí' : 'No')
                            : null,
                    ], 'filled') as $etiqueta => $valor)
                        <div>
                            <dt>{{ $etiqueta }}</dt>
                            <dd>{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section>
                <h2>Estudiante</h2>

                <dl>
                    @foreach ([
                        'Nombre completo' => $estudiante->usuario->nombre_completo,
                        'RUT' => $estudiante->rut,
                        'Carrera' => $estudiante->carrera->nombre,
                        'Correo institucional' => $estudiante->usuario->email,
                    ] as $etiqueta => $valor)
                        <div>
                            <dt>{{ $etiqueta }}</dt>
                            <dd>{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            {{-- En la clínica el estudiante hace un proyecto del instituto: no hay empresa ni cargo. --}}
            @php
                $practica = array_filter([
                    'Empresa' => $centro?->razon_social,
                    'RUT empresa' => $centro?->rut_empresa,
                    'Supervisor' => $supervisor?->nombre,
                    'Correo supervisor' => $supervisor?->email,
                    'Cargo del estudiante' => $esClinica ? null : $solicitud->cargo,
                ], 'filled');
            @endphp

            @if ($practica)
                <section>
                    <h2>Práctica</h2>

                    <dl>
                        @foreach ($practica as $etiqueta => $valor)
                            <div>
                                <dt>{{ $etiqueta }}</dt>
                                <dd>{{ $valor }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if ($solicitud->horas_comprometidas)
                <section class="sgp-comprobante-requisito">
                    <h2>Requisito de cumplimiento</h2>
                    <p><strong>Esta práctica debe completar {{ $solicitud->horas_comprometidas }} horas.</strong></p>
                    <p>Al enviar la solicitud, el estudiante declaró conocer este requisito.</p>
                </section>
            @endif

            @php($documentos = $solicitud->documentosEnOrden())

            @if ($documentos->isNotEmpty())
                <section>
                    <h2>Documentos recibidos</h2>

                    <ul>
                        @foreach ($documentos as $documento)
                            <li>{{ $documento->tipoDocumento->nombre }}: {{ $documento->nombre_original }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <footer>
                <p>
                    Este comprobante acredita que la solicitud fue recibida; no significa que esté aprobada.
                    Su estado se consulta en «Mis solicitudes» del Sistema de Gestión de Prácticas Profesionales.
                </p>
                <p>Emitido el {{ now()->format('d/m/Y \a \l\a\s H:i') }}.</p>
            </footer>

        </main>

    </body>
</html>
