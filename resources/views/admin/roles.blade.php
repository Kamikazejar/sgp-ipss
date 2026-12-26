{{-- Roles y permisos (solo el administrador). Ver App\Http\Controllers\RolePermissionController. --}}
@php
    use App\Models\Permiso;
    use App\Models\Rol;
    use Illuminate\Support\Str;

    $resultado = session('roles_resultado');

    // Tras un error, las casillas vuelven como el administrador las dejó.
    $conValoresAnteriores = old('roles') !== null;
    $marcado = fn (Rol $rol, Permiso $permiso) => $conValoresAnteriores
        ? in_array($permiso->nombre, (array) old('permisos.'.$rol->id, []), true)
        : $rol->permisos->contains('nombre', $permiso->nombre);

    $erroresCasillas = collect($errors->getMessages())
        ->filter(fn ($mensajes, $campo) => Str::startsWith($campo, ['roles', 'permisos']))
        ->flatten()
        ->unique();

    $personas = fn (Rol $rol) => $rol->usuarios_count === 1 ? '1 persona' : $rol->usuarios_count.' personas';
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Roles y permisos</h2>
    </x-slot>

    <div class="sgp-info">
        Marca qué puede hacer cada rol. Los permisos se dan al rol, no a la persona: al guardar,
        el cambio rige para todas las personas que tienen ese rol.
    </div>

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

    @error('eliminar')
        <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
    @enderror

    <div class="sgp-detail-panel">
        <h3>Permisos de cada rol</h3>

        {{-- Marcar «revisar» o «resolver» marca «ver»; desmarcar «ver» desmarca los que lo necesitan.
             El servidor vuelve a revisarlo (Permiso::REQUIERE). --}}
        <form method="POST" action="{{ route('admin.roles.permissions') }}"
              x-data="{
                  requiere: @js(Permiso::REQUIERE),
                  casilla(rol, permiso) {
                      return this.$root.querySelector(`input[data-rol='${rol}'][value='${permiso}']`);
                  },
                  cambio(evento) {
                      const { rol } = evento.target.dataset;
                      const permiso = evento.target.value;

                      if (! rol) return;

                      if (evento.target.checked && this.requiere[permiso]) {
                          const necesaria = this.casilla(rol, this.requiere[permiso]);
                          if (necesaria) necesaria.checked = true;
                      }

                      if (! evento.target.checked) {
                          for (const [dependiente, necesario] of Object.entries(this.requiere)) {
                              const casilla = necesario === permiso ? this.casilla(rol, dependiente) : null;
                              if (casilla) casilla.checked = false;
                          }
                      }
                  },
              }"
              x-on:change="cambio($event)">
            @csrf
            @method('PUT')

            @foreach ($roles as $rol)
                @if ($rol->nombre !== Rol::ADMINISTRADOR)
                    <input type="hidden" name="roles[]" value="{{ $rol->id }}">
                @endif
            @endforeach

            <div class="sgp-table-container">
                <table class="sgp-table sgp-matriz">
                    <thead>
                        <tr>
                            <th scope="col">Permiso</th>

                            @foreach ($roles as $rol)
                                <th scope="col">
                                    {{ $rol->descripcion }}
                                    <span class="sgp-matriz-personas">{{ $personas($rol) }}</span>

                                    @if (! $rol->esDelSistema() && $rol->usuarios_count === 0)
                                        <button type="button" class="sgp-enlace-peligro"
                                                x-on:click="$dispatch('open-modal', 'eliminar-rol-{{ $rol->id }}')">
                                            Eliminar
                                        </button>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($permisos as $permiso)
                            <tr>
                                <th scope="row">
                                    {{ $permiso->descripcion }}
                                    <code>{{ $permiso->nombre }}</code>
                                </th>

                                @foreach ($roles as $rol)
                                    <td>
                                        @if ($rol->nombre === Rol::ADMINISTRADOR)
                                            <input type="checkbox" checked disabled
                                                   aria-label="{{ $rol->descripcion }}: {{ $permiso->descripcion }} (fijo)">
                                        @else
                                            <input type="checkbox"
                                                   name="permisos[{{ $rol->id }}][]"
                                                   value="{{ $permiso->nombre }}"
                                                   data-rol="{{ $rol->id }}"
                                                   @checked($marcado($rol, $permiso))
                                                   aria-label="{{ $rol->descripcion }}: {{ $permiso->descripcion }}">
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach ($erroresCasillas as $mensaje)
                <p class="sgp-ventana-error" role="alert">{{ $mensaje }}</p>
            @endforeach

            <p class="sgp-nota">
                Administración tiene todos los permisos, fijos: nunca pierde el acceso.
                Los estudiantes no aparecen porque no tienen casillas: su panel es solo para ellos.
            </p>

            <div class="sgp-ventana-acciones">
                <button type="submit" class="sgp-primary-button">Guardar cambios</button>
            </div>
        </form>
    </div>

    <div class="sgp-detail-panel">
        <h3>Crear un rol</h3>

        <p class="sgp-nota">
            Para un cargo nuevo, por ejemplo secretaría o tutoría. El rol nace sin casillas:
            márcalas en la tabla y guarda. Después se asigna a las personas.
        </p>

        <form method="POST" action="{{ route('admin.roles.store') }}" class="sgp-crear-rol">
            @csrf

            <label for="nombre-rol">Nombre del rol</label>

            <div>
                <input type="text" id="nombre-rol" name="nombre" value="{{ old('nombre') }}" maxlength="60"
                       placeholder="Por ejemplo: Secretaría académica" required>

                <button type="submit" class="sgp-primary-button">Crear rol</button>
            </div>

            @error('nombre')
                <p class="sgp-ventana-error">{{ $message }}</p>
            @enderror
        </form>
    </div>

    @foreach ($roles as $rol)
        @if (! $rol->esDelSistema() && $rol->usuarios_count === 0)
            <x-modal name="eliminar-rol-{{ $rol->id }}" maxWidth="md" focusable>
                <form method="POST" action="{{ route('admin.roles.destroy', $rol->id) }}" class="sgp-ventana">
                    @csrf
                    @method('DELETE')

                    <h3>¿Eliminar el rol «{{ $rol->descripcion }}»?</h3>
                    <p class="sgp-ventana-descripcion">Nadie lo tiene asignado. Esta acción no se puede deshacer.</p>

                    <div class="sgp-ventana-acciones">
                        <button type="button" class="sgp-boton-secundario" x-on:click="$dispatch('close')">Cancelar</button>
                        <button type="submit" class="sgp-boton-peligro">Eliminar</button>
                    </div>
                </form>
            </x-modal>
        @endif
    @endforeach

</x-app-layout>
