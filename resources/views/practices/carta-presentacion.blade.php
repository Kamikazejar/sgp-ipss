{{--
    Carta de presentación con la constancia del seguro escolar, con el formato del documento
    «SEGURO ESCOLAR - IPSS». La arma EmitirCartaPresentacion UNA vez, al aprobar la solicitud, y
    se guarda tal cual: por eso lleva sus estilos y sus imágenes dentro (no enlaza nada de la
    aplicación) y no usa el layout. Se imprime o se guarda como PDF desde el navegador; el botón
    no sale en el papel (.no-imprimir).

    El texto es el del documento. Como el registro del estudiante no dice cómo tratarlo, las palabras
    que cambian con el sexo van con «/a» (al/a la Sr./Srta., domiciliado/a, alumno/a). El área
    («realizada en el Área de …») la escribe quien aprueba.
--}}
@php
    use App\Rules\RutChileno;

    $estudiante = $solicitud->estudiante;
    $nombre = $estudiante->usuario->nombre_completo;
    $carrera = $estudiante->carrera->nombre;
    $horas = $solicitud->horas_comprometidas ?? $solicitud->modalidad->horas_requeridas;
@endphp
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Carta de presentación N.º {{ $numero }} · {{ $nombre }}</title>

        <style>
            @page {
                size: letter;
                margin: 12mm 20mm 10mm;
            }

            * {
                box-sizing: border-box;
            }

            html {
                background: #e4e9ee;
            }

            body {
                margin: 0;
                font-family: Calibri, Carlito, "Segoe UI", Arial, sans-serif;
                font-size: 11pt;
                line-height: 1.32;
                color: #1b1b1b;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            p {
                margin: 0;
            }

            .acciones {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                max-width: 216mm;
                margin: 20px auto 0;
                font-family: "Segoe UI", Arial, sans-serif;
                font-size: 14px;
                color: #344454;
            }

            .acciones button {
                padding: 10px 18px;
                font: inherit;
                font-weight: 600;
                color: #ffffff;
                cursor: pointer;
                background: #244d6c;
                border: 0;
                border-radius: 6px;
            }

            .hoja {
                display: flex;
                flex-direction: column;
                width: 216mm;
                min-height: 279mm;
                margin: 14px auto 32px;
                padding: 12mm 20mm 10mm;
                background: #ffffff;
                box-shadow: 0 2px 12px rgba(18, 48, 74, 0.18);
            }

            .membrete {
                display: flex;
                align-items: center;
                min-height: 20mm;
                padding-bottom: 3mm;
                margin-bottom: 6mm;
                border-bottom: 2px solid #12304a;
            }

            .membrete img {
                display: block;
                max-width: 70mm;
                max-height: 20mm;
            }

            .membrete strong {
                font-family: Georgia, "Times New Roman", serif;
                font-size: 15pt;
                font-weight: normal;
                letter-spacing: 0.04em;
                color: #12304a;
                text-transform: uppercase;
            }

            .encabezado {
                display: flex;
                align-items: flex-start;
                gap: 8mm;
            }

            .destinatario {
                flex: 1;
            }

            .referencia {
                flex: none;
                width: 62mm;
            }

            .referencia p + p {
                margin-top: 1mm;
            }

            .referencia .fecha {
                margin-top: 4mm;
                font-weight: bold;
            }

            .destinatario .presente {
                margin: 3mm 0;
                text-decoration: underline;
            }

            .cuerpo {
                margin-top: 5mm;
                text-align: justify;
            }

            .cuerpo p + p {
                margin-top: 3.5mm;
            }

            /* El RUT no se corta en el guion al final de una línea. */
            .rut {
                white-space: nowrap;
            }

            .final {
                display: grid;
                grid-template-columns: 1fr 66mm;
                column-gap: 12mm;
                align-items: end;
                margin: 8mm 0 6mm;
            }

            .final .firmas {
                grid-column: 2;
                grid-row: 1;
            }

            .final .distribucion {
                grid-column: 1;
                grid-row: 1;
            }

            /* Con dos firmas, van lado a lado y la distribución queda debajo. */
            .final.dos-firmas {
                grid-template-columns: 1fr;
            }

            .final.dos-firmas .firmas {
                display: flex;
                justify-content: space-between;
                grid-column: 1;
            }

            .final.dos-firmas .firma {
                width: 66mm;
            }

            .final.dos-firmas .distribucion {
                grid-row: 2;
                margin-top: 4mm;
            }

            .firma {
                position: relative;
                text-align: center;
            }

            .rubrica {
                display: flex;
                align-items: flex-end;
                justify-content: center;
                height: 18mm;
            }

            .rubrica img {
                max-width: 100%;
                max-height: 18mm;
            }

            .timbre {
                position: absolute;
                bottom: 12mm;
                left: 0;
                max-width: 26mm;
                max-height: 26mm;
                opacity: 0.9;
            }

            .firma .linea {
                padding-top: 1.5mm;
                font-weight: bold;
                border-top: 1px solid #1b1b1b;
            }

            .firma .cargo {
                text-transform: uppercase;
            }

            .distribucion {
                font-size: 8pt;
                line-height: 1.4;
            }

            .distribucion p {
                margin-bottom: 2mm;
                font-weight: bold;
                text-decoration: underline;
            }

            .distribucion ul {
                margin: 0;
                padding: 0;
                list-style: none;
            }

            .pie {
                display: flex;
                justify-content: space-between;
                gap: 8mm;
                padding-top: 2mm;
                margin-top: auto;
                font-size: 8pt;
                color: #5b6875;
                border-top: 1px solid #c9d3dc;
            }

            @media print {
                html {
                    background: none;
                }

                .no-imprimir {
                    display: none;
                }

                .hoja {
                    width: auto;
                    min-height: 254mm;
                    margin: 0;
                    padding: 0;
                    box-shadow: none;
                }
            }
        </style>
    </head>

    <body>

        <div class="acciones no-imprimir">
            <p>Carta N.º {{ $numero }}, emitida el {{ $emitidaEn->format('d/m/Y') }} al aprobar la solicitud N.º {{ $solicitud->folio }}.</p>
            <button type="button" onclick="window.print()">Imprimir o guardar como PDF</button>
        </div>

        <main class="hoja">

            <header class="membrete">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $institucion }}">
                @else
                    <strong>{{ $institucion }}</strong>
                @endif
            </header>

            {{-- Como en el documento, en dos columnas: el destinatario a la izquierda y la referencia a la derecha. --}}
            <div class="encabezado">
                <div class="destinatario">
                    <p>Señores<br><strong>{{ $solicitud->centroPractica?->razon_social }}</strong></p>
                    <p class="presente">PRESENTE</p>
                    <p>Estimados Señores:</p>
                </div>

                <div class="referencia">
                    <p><strong>CARTA Nº{{ $numero }}</strong></p>

                    @if ($materia)
                        <p>
                            <strong>MAT.:</strong>
                            @foreach ($materia as $linea)
                                {{ $linea }}@unless ($loop->last)<br>@endunless
                            @endforeach
                        </p>
                    @endif

                    <p class="fecha">{{ $ciudad }}, {{ $fecha }}</p>
                </div>
            </div>

            <div class="cuerpo">
                <p>
                    Me es grato presentar a ustedes al/a la Sr./Srta. <strong>{{ $nombre }}</strong>, Cédula de
                    Identidad Nº <strong class="rut">{{ RutChileno::conPuntos($estudiante->rut) }}</strong>, domiciliado/a en
                    <strong>{{ $estudiante->direccion }}</strong> comuna de <strong>{{ $estudiante->comuna?->nombre }}</strong>,
                    quien es alumno/a de la carrera de <strong>{{ $carrera }}.</strong>
                </p>

                <p>
                    Por Reglamento Académico del {{ $institucion }}, el/la alumno/a mencionado/a, debe cumplir
                    con un período de Práctica Profesional de <strong>{{ $horas }} horas cronológicas</strong> para
                    optar al título {{ $solicitud->titulo_intermedio ? 'intermedio de la carrera de' : 'de' }}
                    <strong>{{ $carrera }}</strong>.
                </p>

                <p>
                    Esta Práctica deberá ser realizada en el Área de {{ $area }}, y estará sujeta a los
                    requerimientos de la Institución en lo que a puntualidad, asistencia y presentación personal se
                    refiere. Se deja expresa constancia que la realización de la Práctica Profesional está cubierta
                    por el Seguro Escolar, según lo establecido en el Art. 3, Ley Nº16.744 regulado por el D.S. 313,
                    art. 1; publicado el 12 de mayo de 1973 en el Diario Oficial.
                </p>

                <p>
                    El Director Académico de la Institución quien suscribe, agradecerá a usted otorgar las
                    facilidades, para que el/la alumno/a en referencia pueda realizar la práctica profesional en su
                    empresa, en el área de su especialidad.
                </p>

                <p>Sin otro particular, saluda atentamente a Uds.</p>
            </div>

            <div @class(['final', 'dos-firmas' => count($firmantes) > 1])>
                <div class="firmas">
                    @foreach ($firmantes as $firmante)
                        <div class="firma">
                            @if ($loop->first && $timbre)
                                <img class="timbre" src="{{ $timbre }}" alt="Timbre">
                            @endif

                            <div class="rubrica">
                                @if ($firmante['firma'])
                                    <img src="{{ $firmante['firma'] }}" alt="Firma">
                                @endif
                            </div>

                            <p class="linea">
                                {{ $firmante['nombre'] }}
                                @if ($firmante['cargo'])
                                    <br><span class="cargo">{{ $firmante['cargo'] }}</span>
                                @endif
                            </p>
                        </div>
                    @endforeach
                </div>

                @if ($distribucion)
                    <div class="distribucion">
                        <p>Distribución:</p>

                        <ul>
                            @foreach ($distribucion as $linea)
                                <li>-{{ $linea }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <footer class="pie">
                <span>{{ $institucion }}@if ($rutInstitucion) · RUT {{ $rutInstitucion }}@endif</span>
                <span>Solicitud N.º {{ $solicitud->folio }}</span>
            </footer>

        </main>

    </body>
</html>
