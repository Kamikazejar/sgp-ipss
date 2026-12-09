
<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
};

?>

<aside class="sgp-sidebar">

    <div class="sgp-brand">
        <strong>SGP-IPSS</strong>
        <span>
            Instituto Profesional San Sebastián
        </span>
    </div>

    <nav class="sgp-menu">

        <div class="sgp-menu-label">
            Menú principal
        </div>

        <a href="{{ route('dashboard') }}"
           class="sgp-menu-link {{ request()->routeIs('dashboard', '*.dashboard') ? 'active' : '' }}">

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M3 10L12 3L21 10V21H3Z"/>
                <path d="M9 21V14H15V21"/>
            </svg>

            Inicio
        </a>

        @can('access-student-panel')

            <a href="{{ route('student.practices.create') }}"
               class="sgp-menu-link {{ request()->routeIs('student.practices.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M5 3H14L19 8V21H5Z"/>
                    <path d="M14 3V8H19M8 13H16M8 17H16"/>
                </svg>

                Inscripción de práctica
            </a>

            <a href="{{ route('student.team.show') }}"
               class="sgp-menu-link {{ request()->routeIs('student.team.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <circle cx="9" cy="8" r="3"/>
                    <circle cx="17" cy="9" r="2.5"/>
                    <path d="M3 20C3 16.7 5.7 14 9 14C12.3 14 15 16.7 15 20M15 14.5C18.5 14.2 21 16.4 21 19.5"/>
                </svg>

                Mi equipo
            </a>

        @endcan

        @can(\App\Models\Permiso::SOLICITUDES_VER)

            <a href="{{ route('staff.practices.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.practices.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M4 5H20V19H4Z"/>
                    <path d="M8 9H16M8 13H16M8 17H12"/>
                </svg>

                Solicitudes
            </a>

        @endcan

        @can(\App\Models\Permiso::ESTUDIANTES_EDITAR)

            <a href="{{ route('staff.students.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.students.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M2 9L12 4L22 9L12 14Z"/>
                    <path d="M6 11V16C6 16 8.5 18.5 12 18.5C15.5 18.5 18 16 18 16V11M22 9V15"/>
                </svg>

                Estudiantes
            </a>

        @endcan

        @can(\App\Models\Permiso::FUNCIONARIOS_GESTIONAR)

            <a href="{{ route('staff.members.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.members.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M9 11A3.5 3.5 0 1 0 9 4A3.5 3.5 0 0 0 9 11Z"/>
                    <path d="M3 20C3 16.7 5.7 14 9 14C12.3 14 15 16.7 15 20"/>
                    <path d="M16 4.5A3.5 3.5 0 0 1 16 11M18 14.5C19.8 15.3 21 17.5 21 20"/>
                </svg>

                Funcionarios
            </a>

        @endcan

        @can(\App\Models\Permiso::PLANTILLAS_GESTIONAR)

            <a href="{{ route('staff.templates.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.templates.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M5 3H14L19 8V21H5Z"/>
                    <path d="M14 3V8H19M12 11V17M9 14L12 17L15 14"/>
                </svg>

                Plantillas
            </a>

        @endcan

        @can(\App\Models\Permiso::PERIODOS_GESTIONAR)

            <a href="{{ route('staff.periods.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.periods.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <rect x="3" y="5" width="18" height="16" rx="2"/>
                    <path d="M3 10H21M8 3V7M16 3V7M7 14H9M11 14H13M15 14H17M7 17H9M11 17H13"/>
                </svg>

                Periodos
            </a>

        @endcan

        @can(\App\Models\Permiso::EQUIPOS_GESTIONAR)

            <a href="{{ route('staff.teams.index') }}"
               class="sgp-menu-link {{ request()->routeIs('staff.teams.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <circle cx="9" cy="8" r="3"/>
                    <circle cx="17" cy="9" r="2.5"/>
                    <path d="M3 20C3 16.7 5.7 14 9 14C12.3 14 15 16.7 15 20M15 14.5C18.5 14.2 21 16.4 21 19.5"/>
                </svg>

                Equipos
            </a>

        @endcan

        @can('administrar-sistema')

            <div class="sgp-menu-label">
                Administración
            </div>

            <a href="{{ route('admin.roles.index') }}"
               class="sgp-menu-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M12 3L20 6V12C20 16.5 16.5 20 12 21C7.5 20 4 16.5 4 12V6Z"/>
                    <path d="M8.5 12L11 14.5L15.5 10"/>
                </svg>

                Roles y permisos
            </a>

            <a href="{{ route('admin.settings.edit') }}"
               class="sgp-menu-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M3 21H21M5 21V10M19 21V10M9 21V14H15V21"/>
                    <path d="M2 10L12 3L22 10"/>
                </svg>

                Configuración institucional
            </a>

        @endcan

        <div class="sgp-menu-label">
            Mi cuenta
        </div>

        <a href="{{ route('profile') }}"
           class="sgp-menu-link {{ request()->routeIs('profile') ? 'active' : '' }}">

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <circle cx="12" cy="7" r="4"/>
                <path d="M4 21V19A8 8 0 0 1 20 19V21Z"/>
            </svg>

            Mi perfil
        </a>

    </nav>

    <div class="sgp-user-card">

        <div class="sgp-avatar">
            {{ mb_strtoupper(mb_substr(auth()->user()->nombre, 0, 1)) }}
        </div>

        <div class="sgp-user-name">
            {{ auth()->user()->nombre }}
        </div>

        {{-- Todos sus roles (una persona puede tener más de uno, p. ej. director y administrador). --}}
        <div class="sgp-user-role">
            {{ auth()->user()->roles->pluck('descripcion')->join(' · ') ?: 'Usuario' }}
        </div>

        <button type="button"
                wire:click="logout"
                class="sgp-logout">
            Cerrar sesión
        </button>

    </div>

</aside>
