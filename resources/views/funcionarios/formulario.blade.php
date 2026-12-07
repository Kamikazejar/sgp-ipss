{{-- Registrar o editar un funcionario. Ver App\Http\Controllers\StaffMemberController. --}}
@php
    use App\Models\Rol;

    $editando = $persona->exists;
    $esTuCuenta = $editando && $persona->is(auth()->user());
    $nombreEditable = ! $editando || $persona->nuncaHaIngresado();
    $pideContrasena = $ingresoLocal && $nombreEditable;

    // Tras un error, las casillas vuelven como se dejaron.
    $conAnterior = session()->hasOldInput();
    $rolesMarcados = $conAnterior ? array_map('intval', (array) old('roles', [])) : $persona->roles->pluck('id')->all();
    $carrerasMarcadas = $conAnterior ? array_map('intval', (array) old('carreras', [])) : $persona->carrerasACargo->pluck('id')->all();

    $errorRoles = $errors->first('roles') ?: $errors->first('roles.*');
    $errorCarreras = $errors->first('carreras') ?: $errors->first('carreras.*');

    $resultado = session('funcionarios_resultado');
@endphp

<x-app-layout>

    <x-slot name="header">
        <a href="{{ route('staff.members.index') }}" class="sgp-back sgp-back-arriba">← Volver a funcionarios</a>

        <h2>{{ $editando ? 'Editar funcionario' : 'Registrar funcionario' }}</h2>
    </x-slot>

    @if ($resultado)
        <div class="sgp-confirmation" role="status">
            <strong>{{ $resultado['titulo'] }}</strong>

            @if ($resultado['detalle'] !== [])
                <ul class="sgp-lista-resultado">
                    @foreach ($resultado['detalle'] as $linea)
                        <li>{{ $linea }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @if (session('cuenta_resultado'))
        <div class="sgp-confirmation" role="status">{{ session('cuenta_resultado') }}</div>
    @endif

    @error('cuenta')
        <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
    @enderror

    @if (! $editando)
        <div class="sgp-info">
            @if ($ingresoLocal)
                La persona ingresará con su correo institucional y la contraseña inicial que escribas aquí.
            @else
                La persona ingresará con su cuenta de Microsoft: la cuenta se vincula por el correo.
            @endif
        </div>
    @endif

    <form method="POST"
          action="{{ $editando ? route('staff.members.update', $persona) : route('staff.members.store') }}"
          class="sgp-formulario-funcionario">
        @csrf
        @if ($editando)
            @method('PUT')
        @endif

        <div class="sgp-detail-panel">
            <h3>Datos de la persona</h3>

            <div class="sgp-campos">
                <div class="sgp-campo sgp-campo-ancho">
                    <label for="email">Correo institucional</label>
                    @if ($editando)
                        <p class="sgp-campo-fijo">{{ $persona->email }}</p>
                    @else
                        <input type="email" id="email" name="email" value="{{ old('email') }}" maxlength="255"
                               placeholder="nombre.apellido@ipss.cl" autocomplete="off" required>
                        @error('email')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    @endif
                </div>

                @foreach ([
                    'nombre' => ['Nombres', true],
                    'apellido_paterno' => ['Apellido paterno', ! $editando || filled($persona->apellido_paterno)],
                    'apellido_materno' => ['Apellido materno (opcional)', false],
                ] as $campo => [$etiqueta, $obligatorio])
                    <div class="sgp-campo">
                        <label for="{{ $campo }}">{{ $etiqueta }}</label>
                        @if ($nombreEditable)
                            <input type="text" id="{{ $campo }}" name="{{ $campo }}"
                                   value="{{ old($campo, $persona->{$campo}) }}" maxlength="255" @required($obligatorio)>
                            @error($campo)
                                <p class="sgp-ventana-error">{{ $message }}</p>
                            @enderror
                        @else
                            <p class="sgp-campo-fijo">{{ filled($persona->{$campo}) ? $persona->{$campo} : '—' }}</p>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($editando)
                <p class="sgp-nota">
                    @if ($nombreEditable)
                        Esta persona aún no ha ingresado a la plataforma: puedes corregir su nombre por si quedó mal escrito.
                        Cuando ingrese, ya no se podrá cambiar aquí.
                    @else
                        Último ingreso: {{ $persona->ultimo_acceso->format('d/m/Y H:i') }}. Como ya usó su cuenta,
                        el nombre no se cambia aquí: viene de su cuenta institucional.
                    @endif
                </p>

                @if ($esAdministrador)
                    <p class="sgp-nota">
                        Cuenta:
                        <span class="sgp-status {{ $persona->activo ? 'cuenta-activa' : 'cuenta-desactivada' }}">
                            {{ $persona->activo ? 'Activa' : 'Desactivada' }}
                        </span>
                    </p>
                @endif
            @endif
        </div>

        <div class="sgp-detail-panel">
            <h3>Roles</h3>

            @if ($carrerasAjenas->isNotEmpty())
                {{-- Los roles valen en todas sus carreras: ver App\Support\AlcanceFuncionarios::carrerasAjenas. --}}
                <p class="sgp-campo-fijo">{{ $persona->roles->sortBy('id')->pluck('descripcion')->join(', ', ' y ') }}</p>

                <p class="sgp-advertencia">
                    <strong>No puedes cambiarle los roles: también está a cargo de
                    {{ $carrerasAjenas->pluck('nombre')->map(fn ($nombre) => "«{$nombre}»")->join(', ', ' y ') }}.</strong>
                    Sus roles valen en todas sus carreras, así que un cambio aquí también cambiaría lo que puede hacer allí.
                    Si hay que cambiarlos, pídeselo a Administración. Tus carreras sí puedes cambiarlas, más abajo.
                </p>
            @else
                <p class="sgp-nota">
                    Cada rol trae sus permisos, que se configuran en «Roles y permisos».
                    @unless ($esAdministrador)
                        Solo aparecen los roles cuyos permisos tú también tienes.
                    @endunless
                </p>

                <div class="sgp-opciones">
                    @foreach ($roles as $rol)
                        <label>
                            <input type="checkbox" name="roles[]" value="{{ $rol->id }}" @checked(in_array($rol->id, $rolesMarcados, true))>
                            <span>
                                {{ $rol->descripcion }}
                                @if ($rol->nombre === Rol::ADMINISTRADOR)
                                    <small>Todos los permisos, todas las carreras y esta administración.</small>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>

                @if ($rolesFijos->isNotEmpty())
                    <p class="sgp-nota">
                        También tiene {{ $rolesFijos->pluck('descripcion')->map(fn ($nombre) => "«{$nombre}»")->join(', ', ' y ') }}:
                        {{ $rolesFijos->count() === 1 ? 'no lo puedes cambiar, así que se conserva.' : 'no los puedes cambiar, así que se conservan.' }}
                    </p>
                @endif
            @endif

            @if ($errorRoles)
                <p class="sgp-ventana-error">{{ $errorRoles }}</p>
            @endif
        </div>

        <div class="sgp-detail-panel">
            <h3>Carreras a cargo</h3>

            <p class="sgp-nota">
                Verá las solicitudes de los estudiantes de las carreras que marques.
                @if ($esAdministrador)
                    Si le das el rol «Administración del sistema», no necesita carreras: ve todas.
                @else
                    Solo aparecen tus carreras.
                @endif
            </p>

            <div class="sgp-opciones">
                @foreach ($carreras as $carrera)
                    <label>
                        <input type="checkbox" name="carreras[]" value="{{ $carrera->id }}" @checked(in_array($carrera->id, $carrerasMarcadas, true))>
                        <span>{{ $carrera->nombre }}</span>
                    </label>
                @endforeach
            </div>

            @if ($carrerasFijas->isNotEmpty())
                <p class="sgp-nota">
                    También está a cargo de {{ $carrerasFijas->pluck('nombre')->map(fn ($nombre) => "«{$nombre}»")->join(', ', ' y ') }}:
                    {{ $carrerasFijas->count() === 1 ? 'no la puedes cambiar, así que se conserva.' : 'no las puedes cambiar, así que se conservan.' }}
                </p>
            @endif

            @if ($errorCarreras)
                <p class="sgp-ventana-error">{{ $errorCarreras }}</p>
            @endif
        </div>

        @if ($pideContrasena)
            <div class="sgp-detail-panel">
                <h3>Contraseña inicial</h3>

                <p class="sgp-nota">
                    @if ($editando)
                        Como la persona aún no ha ingresado, puedes cambiar la contraseña inicial. Déjala en blanco para no cambiarla.
                    @else
                        Entrégasela a la persona por un medio seguro. Podrá cambiarla en «Mi perfil».
                    @endif
                </p>

                <div class="sgp-campos">
                    <div class="sgp-campo">
                        <label for="password">Contraseña (mínimo 8 caracteres)</label>
                        <input type="password" id="password" name="password" autocomplete="new-password" @required(! $editando)>
                        @error('password')
                            <p class="sgp-ventana-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="sgp-campo">
                        <label for="password_confirmation">Repite la contraseña</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" @required(! $editando)>
                    </div>
                </div>
            </div>
        @endif

        <div class="sgp-ventana-acciones sgp-acciones-formulario">
            <a href="{{ route('staff.members.index') }}" class="sgp-boton-secundario">Cancelar</a>
            <button type="submit" class="sgp-primary-button">{{ $editando ? 'Guardar cambios' : 'Registrar funcionario' }}</button>
        </div>
    </form>

    @if ($editando && $esAdministrador && ! $esTuCuenta)
        <x-panel-cuenta :persona="$persona" conserva="sus roles y carreras" />
    @endif

    <a href="{{ route('staff.members.index') }}" class="sgp-back">← Volver a funcionarios</a>

</x-app-layout>
