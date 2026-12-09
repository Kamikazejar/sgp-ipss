<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Region;
use App\Models\Usuario;
use App\Rules\RutChileno;
use App\Support\AlcanceEstudiantes;
use App\Support\DatosEstudiante;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pantalla "Estudiantes" (casilla estudiantes.editar; el administrador, siempre):
 * lista con búsqueda y corrección de los datos que el estudiante ingresó al completar
 * su perfil: RUT, carrera, año de ingreso, teléfono y domicilio. Cambiar la carrera
 * se confirma antes de guardar, porque sus solicitudes (también las en curso) pasan
 * a la nueva carrera. Qué estudiantes ve cada uno: App\Support\AlcanceEstudiantes.
 * Desactivar y reactivar cuentas es solo del administrador (AccountStatusController).
 */
class StudentController extends Controller
{
    private const POR_PAGINA = 20;

    private const ESTADOS = [
        'activos' => 'Activos',
        'desactivados' => 'Desactivados',
        'todos' => 'Todos',
    ];

    public function index(Request $request): View
    {
        $alcance = new AlcanceEstudiantes($request->user());
        $esAdministrador = $alcance->esAdministrador();
        $carreras = $alcance->carrerasDelFiltro();

        // Un filtro que no corresponde a las opciones de la pantalla se ignora.
        $filtros = [
            'buscar' => Str::limit(Str::squish((string) $request->query('buscar')), 100, ''),
            'carrera' => $carreras->firstWhere('id', (int) $request->query('carrera'))?->id,
            'estado' => $esAdministrador && array_key_exists((string) $request->query('estado'), self::ESTADOS)
                ? (string) $request->query('estado')
                : 'activos',
        ];

        $estudiantes = $alcance->consulta()
            ->with('estudiante.carrera')
            ->when($filtros['buscar'] !== '', function (Builder $consulta) use ($filtros) {
                // Cada palabra debe aparecer en el nombre, en un apellido, en el correo o en
                // el RUT (escrito con o sin puntos y guion). Solo se busca como RUT lo que tiene
                // forma de RUT: un correo con números (juan12@...) no trae los RUT con "12".
                foreach (explode(' ', $filtros['buscar']) as $palabra) {
                    $rut = preg_match('/^\d[\d.\-]*[kK]?$/', $palabra) ? preg_replace('/[^0-9kK]/', '', $palabra) : '';

                    $consulta->where(fn (Builder $donde) => $donde
                        ->where('nombre', 'like', "%{$palabra}%")
                        ->orWhere('apellido_paterno', 'like', "%{$palabra}%")
                        ->orWhere('apellido_materno', 'like', "%{$palabra}%")
                        ->orWhere('email', 'like', "%{$palabra}%")
                        ->when($rut !== '', fn (Builder $o) => $o->orWhereHas('estudiante', fn (Builder $ficha) => $ficha
                            ->where(DB::raw("REPLACE(rut, '-', '')"), 'like', '%'.strtoupper($rut).'%'))));
                }
            })
            ->when($filtros['carrera'], fn (Builder $consulta, int $carrera) => $consulta
                ->whereHas('estudiante', fn (Builder $ficha) => $ficha->where('carrera_id', $carrera)))
            ->when($filtros['estado'] !== 'todos', fn (Builder $consulta) => $consulta
                ->where('activo', $filtros['estado'] === 'activos'))
            ->orderBy('nombre')
            ->orderBy('apellido_paterno')
            ->orderBy('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        return view('estudiantes.index', [
            'esAdministrador' => $esAdministrador,
            'estudiantes' => $estudiantes,
            'filtros' => $filtros,
            'carreras' => $carreras,
            'estados' => self::ESTADOS,
        ]);
    }

    public function edit(Request $request, Usuario $estudiante): View
    {
        $alcance = new AlcanceEstudiantes($request->user());
        abort_unless($alcance->puedeVer($estudiante), 404);

        $ficha = $estudiante->estudiante?->loadMissing(['carrera', 'comuna']);

        return view('estudiantes.formulario', [
            'persona' => $estudiante,
            'ficha' => $ficha,
            'esAdministrador' => $alcance->esAdministrador(),
            'alcance' => $alcance,
            // Las activas y, si ya no lo está, la suya: puede quedarse donde está.
            'carreras' => Carrera::where('activa', true)
                ->when($ficha, fn (Builder $consulta) => $consulta->orWhere('id', $ficha->carrera_id))
                ->orderBy('nombre')
                ->get(),
            'regiones' => Region::with(['comunas' => fn ($consulta) => $consulta->orderBy('nombre')])->orderBy('id')->get(),
            'solicitudes' => $ficha?->solicitudes()->count() ?? 0,
        ]);
    }

    public function update(Request $request, Usuario $estudiante): RedirectResponse
    {
        $alcance = new AlcanceEstudiantes($request->user());
        abort_unless($alcance->puedeVer($estudiante), 404);

        // Sin perfil completo no hay datos que corregir (el formulario no aparece).
        $ficha = $estudiante->estudiante;
        abort_if($ficha === null, 404);

        $request->merge(['rut' => RutChileno::normalizar((string) $request->input('rut'))]);

        $reglas = Arr::only(DatosEstudiante::reglas($ficha), DatosEstudiante::CORREGIBLES);

        // Ficha básica (de la lista del Taller): los datos de contacto los completa el estudiante.
        if (! $ficha->perfilCompleto()) {
            foreach (Estudiante::DATOS_DEL_PERFIL as $campo) {
                $reglas[$campo] = ['nullable', ...array_filter($reglas[$campo], fn ($regla) => $regla !== 'required')];
            }
        }

        $datos = $request->validate([
            ...$reglas,
            'confirmar_carrera' => ['nullable', 'boolean'],
        ], DatosEstudiante::mensajes(), DatosEstudiante::atributos());

        $cambiaCarrera = (int) $datos['carrera_id'] !== (int) $ficha->carrera_id;

        // La pantalla pide confirmar en una ventana; sin ella (p. ej. sin JavaScript), se pide aquí.
        if ($cambiaCarrera && ! $request->boolean('confirmar_carrera')) {
            throw ValidationException::withMessages([
                'carrera_id' => 'Cambiaste la carrera: confírmalo en la ventana que aparece al guardar.',
            ]);
        }

        $cambios = DB::transaction(function () use ($ficha, $datos, $estudiante) {
            $antes = DatosEstudiante::legibles($ficha);

            $ficha->update(Arr::only($datos, DatosEstudiante::CORREGIBLES));

            $cambios = DatosEstudiante::cambios($antes, DatosEstudiante::legibles($ficha->unsetRelation('carrera')->unsetRelation('comuna')));

            if ($cambios !== []) {
                BitacoraAuditoria::registrar('editar_estudiante', $ficha, ['correo' => $estudiante->email, ...$cambios]);
            }

            return $cambios;
        });

        $detalle = DatosEstudiante::describir($cambios);

        if (isset($cambios['carrera'])) {
            $detalle[] = 'Sus solicitudes, también las que están en curso, ahora las ven los directores y coordinadores de '
                ."«{$cambios['carrera']['despues']}».";
        }

        $sigueEnLaLista = $alcance->puedeVer($estudiante);

        if (! $sigueEnLaLista) {
            $detalle[] = 'Esa carrera no está a tu cargo, así que deja de aparecer en tu lista.';
        }

        return redirect()->route($sigueEnLaLista ? 'staff.students.edit' : 'staff.students.index', $sigueEnLaLista ? $estudiante : [])
            ->with('estudiantes_resultado', [
                'titulo' => $cambios === []
                    ? 'No había cambios que guardar.'
                    : "Se guardaron los cambios de {$estudiante->nombre_completo}.",
                'detalle' => $detalle,
            ]);
    }
}
