{{-- Detalle de una solicitud. Lo usan el estudiante ($modoRevision = false) y los revisores (true). --}}
@php
    $estudiante = $solicitud->estudiante;
    $centro = $solicitud->centroPractica;
    $supervisor = $solicitud->supervisor;
    $estado = $solicitud->estado_actual;
    $esClinica = $solicitud->modalidad->esClinica();
    $rutaDescarga = $modoRevision ? 'staff.practices.documents.download' : 'student.practices.documents.download';
    $rutaAdjunto = $modoRevision ? 'staff.practices.attachments.download' : 'student.practices.attachments.download';
    $rutaVolver = route($modoRevision ? 'staff.practices.index' : 'student.practices.index');
    $textoVolver = $modoRevision ? '← Volver a solicitudes recibidas' : '← Volver a mis solicitudes';
    $acciones ??= [];
    $pendienteDeEstudiante = $estado?->codigo === \App\Models\Estado::REQUIERE_CORRECCION;
    $respuestaPorRevisar = $modoRevision && $solicitud->tieneRespuestaPorRevisar();
    // Inscrita de oficio desde la lista del Taller (HU-05): la creó Coordinación, no el estudiante.
    $inscripcionDeOficio = $solicitud->esDeOficio() ? $solicitud->primerHistorial : null;
    // Enlace para corregir sus datos o su carrera (casilla estudiantes.editar), si lo ve en "Estudiantes".
    $corregirEstudiante = $modoRevision
        && auth()->user()->can(\App\Models\Permiso::ESTUDIANTES_EDITAR)
        && (new \App\Support\AlcanceEstudiantes(auth()->user()))->puedeVer($estudiante->usuario);

    // Orden del historial: más antiguos primero (por defecto) o más recientes primero.
    $historialReciente = request('historial') === 'recientes';
    $historial = $historialReciente ? $solicitud->historial->sortByDesc('id') : $solicitud->historial;
@endphp

<x-app-layout>

    <x-slot name="header">
        <a href="{{ $rutaVolver }}" class="sgp-back sgp-back-arriba">{{ $textoVolver }}</a>

        <div class="sgp-solicitud-titulo">
            <h2>
                Solicitud N.º {{ $solicitud->folio }}
                @if ($inscripcionDeOficio)
                    <span class="sgp-marca-oficio">de oficio</span>
                @endif
            </h2>

            @if ($modoRevision)
                @include('practices.partials.estado-revision')
            @endif
        </div>
    </x-slot>

    @if (session('practice_success'))
        <div class="sgp-confirmation">
            <strong>{{ session('practice_success') }}</strong>

            @if (! $modoRevision)
                <a href="{{ route('student.practices.receipt', $solicitud) }}" class="sgp-enlace-comprobante">
                    Ver e imprimir el comprobante de inscripción →
                </a>
            @endif
        </div>
    @endif

    {{-- Al revisor, este error se le muestra en el recuadro "Estado". --}}
    @if (! $modoRevision)
        @error('estado')
            <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
        @enderror
    @endif

    @if ($inscripcionDeOficio)
        <div class="sgp-detail-panel sgp-aviso-oficio" role="note">
            @if ($modoRevision)
                <h3>Solicitud creada de oficio</h3>

                <p>
                    No la envió el estudiante: la creó {{ $inscripcionDeOficio->usuario->nombre_completo }} el
                    {{ $inscripcionDeOficio->created_at->format('d/m/Y \a \l\a\s H:i') }} al subir la lista del Taller de
                    Integración del periodo {{ $solicitud->periodo->nombre }}, porque no tenía una solicitud de práctica.
                    Quedó en la Clínica Tecnológica y «Aprobada» desde el inicio, sin antecedentes de práctica ni documentos.
                </p>
            @else
                <h3>Inscripción de oficio</h3>

                <p>
                    Coordinación te inscribió en la Clínica Tecnológica el {{ $inscripcionDeOficio->created_at->format('d/m/Y') }},
                    desde la lista del Taller de Integración del periodo {{ $solicitud->periodo->nombre }}, porque no tenías
                    una solicitud de práctica. No tienes que enviar documentos.
                </p>
            @endif
        </div>
    @endif

    {{-- Clínica aprobada (HU-03 E2): el equipo del Taller de Integración, o el próximo paso para formarlo. --}}
    @include('equipos.partials.proximo-paso')

    {{-- Carta de presentación (convencional aprobada): se abre en otra pestaña para imprimirla. --}}
    @if ($carta = $solicitud->seguroEscolar)
        <div class="sgp-detail-panel sgp-carta">
            <div class="sgp-panel-encabezado">
                <h3>Carta de presentación N.º {{ $carta->numero_carta }}</h3>
                <a href="{{ route($modoRevision ? 'staff.practices.letter' : 'student.practices.letter', $solicitud) }}"
                   target="_blank" rel="noopener" class="sgp-enlace-panel">Ver e imprimir →</a>
            </div>

            <p>
                @if ($modoRevision)
                    Se emitió al aprobar la solicitud, el {{ $carta->emitido_en->format('d/m/Y') }}. Deja constancia de
                    que la práctica está cubierta por el seguro escolar.
                @else
                    Tu práctica está cubierta por el seguro escolar. Imprime esta carta (o guárdala como PDF) y
                    entrégala en {{ $centro?->razon_social ?? 'tu centro de práctica' }}.
                @endif
            </p>
        </div>
    @endif

    {{-- Convalidación aprobada (HU-02 E2, HU-04 E2): el RTM final se sube a EVA al empezar el trimestre. --}}
    @if ($solicitud->esConvalidacionAprobada())
        @php
            $periodo = $solicitud->periodo;
            $recordatorioDesde = $periodo->recordatorioRtmDesde();
            $inicioTrimestre = $periodo->fecha_inicio->format('d/m/Y');
            $direccionEva = \App\Models\ConfiguracionInstitucional::valor('eva_url');
            $instruccionesEva = \App\Models\ConfiguracionInstitucional::valor('eva_instrucciones');
        @endphp

        <div class="sgp-detail-panel sgp-proximos-pasos">
            <div class="sgp-panel-encabezado">
                <h3>Próximos pasos</h3>

                @if ($direccionEva)
                    <a href="{{ $direccionEva }}" target="_blank" rel="noopener" class="sgp-enlace-panel">Ir a EVA →</a>
                @endif
            </div>

            @if ($modoRevision)
                <p>
                    Convalidación aprobada: no requiere seguro escolar. El estudiante debe subir su Registro de Trabajo
                    Mensual (RTM) final, firmado, en EVA desde el {{ $inicioTrimestre }}, inicio del trimestre {{ $periodo->nombre }}.
                </p>

                <p>
                    @if ($recordatorio = $solicitud->recordatorioRtm())
                        Recordatorio enviado el {{ $recordatorio->created_at->format('d/m/Y') }} a las
                        {{ $recordatorio->created_at->format('H:i') }}{{ $recordatorio->estado_envio === \App\Models\Notificacion::ENVIO_ERROR ? ' (el correo no salió; el aviso quedó en su panel)' : '' }}.
                    @elseif (! $solicitud->esperaRecordatorioRtm())
                        No se le envía recordatorio: al aprobarse, el trimestre ya había empezado y el aviso de aprobación lo incluyó.
                    @elseif (now()->lt($recordatorioDesde))
                        La plataforma le enviará un recordatorio el {{ $recordatorioDesde->format('d/m/Y') }} a las {{ $recordatorioDesde->format('H:i') }}.
                    @elseif ($periodo->fecha_fin->endOfDay()->isPast())
                        No se le envió recordatorio: el trimestre terminó antes de que corriera el envío automático.
                    @else
                        El recordatorio está pendiente: sale en la próxima pasada del envío automático, que corre cada hora.
                    @endif
                </p>
            @else
                <p>
                    Tu práctica quedó convalidada: no requiere seguro escolar.
                    @if (now()->lt($recordatorioDesde))
                        Desde el {{ $inicioTrimestre }}, inicio del trimestre {{ $periodo->nombre }}, debes subir
                    @else
                        El trimestre {{ $periodo->nombre }} ya empezó: sube
                    @endif
                    tu Registro de Trabajo Mensual (RTM) final, firmado, en EVA.
                </p>

                @if ($instruccionesEva)
                    <p>{{ $instruccionesEva }}</p>
                @endif
            @endif
        </div>
    @endif

    <div class="sgp-detail-panel">
        @if (! $modoRevision)
            <div class="sgp-panel-encabezado">
                <h3>Información de la solicitud</h3>
                <a href="{{ route('student.practices.receipt', $solicitud) }}" class="sgp-enlace-panel">Comprobante de inscripción →</a>
            </div>
        @else
            <h3>Información de la solicitud</h3>
        @endif

        <div class="sgp-detail-grid">
            <div class="sgp-detail-field">
                <strong>Modalidad</strong>
                {{ $solicitud->nombreDeModalidad() }}
            </div>

            <div class="sgp-detail-field">
                <strong>Estado actual</strong>
                <span class="sgp-status {{ $estado?->codigo }}">{{ $estado?->nombre ?? 'Sin estado' }}</span>
            </div>

            <div class="sgp-detail-field">
                <strong>{{ $inscripcionDeOficio ? 'Fecha de inscripción' : 'Fecha de envío' }}</strong>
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

    @if ($solicitud->observaciones->isNotEmpty())
        <div class="sgp-detail-panel" id="observaciones">
            <h3>Observaciones de la revisión</h3>

            @if (! $modoRevision && $pendienteDeEstudiante)
                <p class="sgp-observaciones-aviso">
                    Tu solicitud necesita correcciones. Revisa lo que se te pide a continuación y envía tu respuesta
                    en <a href="#responder">«Responder a las correcciones»</a>.
                </p>
            @elseif ($respuestaPorRevisar)
                <p class="sgp-observaciones-aviso">
                    El estudiante respondió las correcciones el {{ $solicitud->ultimoHistorial->created_at->format('d/m/Y \a \l\a\s H:i') }}.
                    Revisa su respuesta y los documentos marcados como «Corregido».
                </p>
            @endif

            @foreach ($solicitud->observaciones as $observacion)
                <article class="sgp-observacion {{ $observacion->tipo }}">
                    <header>
                        <strong>
                            {{ $observacion->titulo() }}
                            @if ($observacion->resuelta)
                                <span class="sgp-observacion-respondida">Respondida</span>
                            @endif
                        </strong>
                        <span>{{ $observacion->usuario->nombre_completo }} · {{ $observacion->created_at->format('d/m/Y H:i') }}</span>
                    </header>

                    @if ($observacion->detalle !== '')
                        <div class="sgp-texto-enriquecido">
                            {!! \App\Support\TextoEnriquecido::limpiar($observacion->detalle) !!}
                        </div>
                    @else
                        {{-- Una respuesta sin comentario siempre trae documentos corregidos. --}}
                        <p class="sgp-observacion-sin-comentario">
                            Sin comentario: respondió solo con documentos corregidos (ver «Documentación adjunta»).
                        </p>
                    @endif

                    @if ($observacion->adjuntos->isNotEmpty())
                        <div class="sgp-observacion-adjuntos">
                            <strong>Archivos adjuntos</strong>

                            <ul>
                                @foreach ($observacion->adjuntos as $adjunto)
                                    <li>
                                        <a href="{{ route($rutaAdjunto, ['solicitud' => $solicitud->id, 'adjunto' => $adjunto->id]) }}">
                                            {{ $adjunto->nombre_original }} ↓
                                        </a>
                                        <span>{{ $adjunto->tamanoLegible() }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
    @endif

    @if (! $modoRevision && $pendienteDeEstudiante)
        @include('practices.partials.responder-correccion')
    @endif

    <div class="sgp-detail-panel">
        @if ($corregirEstudiante)
            <div class="sgp-panel-encabezado">
                <h3>Datos del estudiante</h3>
                <a href="{{ route('staff.students.edit', $estudiante->usuario) }}" class="sgp-enlace-panel">Corregir datos o carrera →</a>
            </div>
        @else
            <h3>Datos del estudiante</h3>
        @endif

        <div class="sgp-detail-grid">
            @foreach ([
                'Nombre completo' => $estudiante->usuario->nombre_completo,
                'RUT' => $estudiante->rut,
                'Correo institucional' => $estudiante->usuario->email,
                'Carrera' => $estudiante->carrera->nombre,
                'Teléfono' => $estudiante->telefono,
                'Domicilio' => $estudiante->domicilio(),
            ] as $etiqueta => $valor)
                <div class="sgp-detail-field">
                    <strong>{{ $etiqueta }}</strong>
                    {{ filled($valor) ? $valor : 'Sin completar: lo completa el estudiante al entrar' }}
                </div>
            @endforeach
        </div>
    </div>

    {{-- En la clínica el estudiante hace un proyecto del instituto: no tiene cargo, horario ni funciones. --}}
    @if ($centro || ($solicitud->cargo && ! $esClinica))
        <div class="sgp-detail-panel">
            <h3>Antecedentes de la práctica</h3>

            <div class="sgp-detail-grid">
                @foreach (array_filter([
                    'Empresa' => $centro?->razon_social,
                    'RUT empresa' => $centro?->rut_empresa,
                    'Supervisor' => $supervisor?->nombre,
                    'RUT supervisor' => $supervisor?->rut,
                    'Teléfono supervisor' => $supervisor?->telefono,
                    'Correo supervisor' => $supervisor?->email,
                    'Cargo del estudiante' => $esClinica ? null : $solicitud->cargo,
                    'Horario' => $esClinica ? null : $solicitud->horario,
                    'Tipo de contrato' => $solicitud->contrato_indefinido ? 'Indefinido' : null,
                ], 'filled') as $etiqueta => $valor)
                    <div class="sgp-detail-field">
                        <strong>{{ $etiqueta }}</strong>
                        {{ $valor }}
                    </div>
                @endforeach
            </div>

            @if ($solicitud->descripcion_funciones && ! $esClinica)
                <div class="sgp-detail-field mt-6">
                    <strong>Funciones</strong>
                    {{ $solicitud->descripcion_funciones }}
                </div>
            @endif
        </div>
    @endif

    <div class="sgp-detail-panel">
        <h3>Documentación adjunta</h3>

        @php
            // Solo las versiones vigentes: un documento corregido reemplaza al anterior.
            $documentos = $solicitud->documentosEnOrden();
        @endphp

        @if ($documentos->isEmpty())
            <p>{{ $inscripcionDeOficio ? 'Inscrita de oficio: no lleva documentos.' : 'No hay documentos adjuntos en esta solicitud.' }}</p>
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
                        @foreach ($documentos as $documento)
                            <tr>
                                <td>{{ $documento->tipoDocumento->nombre }}</td>
                                <td>
                                    {{ $documento->nombre_original }}
                                    @if ($documento->esCorreccion())
                                        <span class="sgp-documento-corregido">
                                            Corregido · {{ $documento->created_at->format('d/m/Y H:i') }}
                                        </span>
                                    @endif
                                </td>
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

    <div class="sgp-detail-panel" id="historial">
        <h3>Historial de estados</h3>

        <div class="sgp-table-container">
            <table class="sgp-table">
                <thead>
                    <tr>
                        <th aria-sort="{{ $historialReciente ? 'descending' : 'ascending' }}">
                            <a href="{{ request()->fullUrlWithQuery(['historial' => $historialReciente ? 'antiguos' : 'recientes']) }}#historial"
                               class="sgp-orden"
                               title="{{ $historialReciente ? 'Ver primero los más antiguos' : 'Ver primero los más recientes' }}">
                                Fecha {{ $historialReciente ? '↓' : '↑' }}
                            </a>
                        </th>
                        <th>Estado</th>
                        <th>Registrado por</th>
                        <th>Comentario</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($historial as $registro)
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

    <a href="{{ $rutaVolver }}" class="sgp-back">{{ $textoVolver }}</a>

    @if ($modoRevision)
        @include('practices.partials.ventanas-revision')
    @endif

</x-app-layout>
