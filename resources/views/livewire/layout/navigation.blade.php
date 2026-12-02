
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

        <div class="sgp-user-role">

            @can('access-director-panel')
                Dirección de carrera
            @elsecan('access-coordinator-panel')
                Coordinación académica
            @elsecan('access-student-panel')
                Estudiante
            @else
                Usuario
            @endcan

        </div>

        <button type="button"
                wire:click="logout"
                class="sgp-logout">
            Cerrar sesión
        </button>

    </div>

</aside>
