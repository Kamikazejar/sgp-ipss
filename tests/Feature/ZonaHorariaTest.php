<?php

use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\Solicitud;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
| El sistema usa la hora de Chile (config/app.php: America/Santiago), no UTC.
| Con UTC, una solicitud enviada de noche quedaba con la hora (y hasta el día) adelantados.
*/

test('la zona horaria es la de Chile, fija en el código', function () {
    expect(config('app.timezone'))->toBe('America/Santiago')
        ->and(now()->getTimezone()->getName())->toBe('America/Santiago')
        ->and(file_get_contents(config_path('app.php')))->toContain("'timezone' => 'America/Santiago',");
});

test('una solicitud enviada de noche queda con la fecha y la hora de Chile', function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    $estudiante = crearEstudiante();

    // 1 de septiembre, 02:30 en UTC = 31 de agosto, 22:30 en Chile (invierno, UTC-4).
    $this->travelTo(Carbon::parse('2026-09-01 02:30:00', 'UTC'));

    $this->actingAs($estudiante->usuario)
        ->post(route('student.practices.store', Modalidad::CONVENCIONAL), datosSolicitud(Modalidad::CONVENCIONAL))
        ->assertSessionHasNoErrors();

    $solicitud = Solicitud::sole();

    expect($solicitud->created_at->format('d/m/Y H:i'))->toBe('31/08/2026 22:30');

    $this->get(route('student.practices.receipt', $solicitud))
        ->assertOk()
        ->assertSee('31/08/2026 a las 22:30')
        ->assertDontSee('01/09/2026 a las 02:30');
});
