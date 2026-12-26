
# SGP-IPSS
### Sistema de Gestión de Prácticas Profesionales

**Instituto Profesional San Sebastián (IPSS) · Clínica Tecnológica · 2026**

Plataforma web para inscribir, revisar y seguir las prácticas profesionales y el Taller de Integración. Está hecha con Laravel 13 y MySQL 8.4.

**Estado:** versión de la EA3. El flujo completo funciona en un entorno local con datos ficticios (sección 26).

## Instalación rápida

Para un computador con Windows y PowerShell que ya tenga PHP 8.3, Composer, Node.js, Git y MySQL 8.4 (sección 5). Cada paso está explicado en las secciones 6 a 13.

1. Descargar el proyecto e instalar sus dependencias:

   ```powershell
   git clone https://github.com/Kamikazejar/sgp-ipss.git
   cd sgp-ipss
   composer install
   npm.cmd ci
   ```

2. Crear la configuración local:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```

3. Crear la base de datos y su usuario con el SQL de la sección 10, y escribir esa contraseña en `DB_PASSWORD`, dentro del archivo `.env`.

4. Crear las tablas y cargar los datos de prueba. **Este comando borra lo que haya en esa base de datos**, así que pide confirmación:

   ```powershell
   php artisan sgp:datos-prueba
   ```

5. Compilar los estilos e iniciar la aplicación:

   ```powershell
   npm.cmd run build
   php artisan serve
   ```

6. Abrir http://127.0.0.1:8000 e ingresar con una cuenta de prueba, por ejemplo `administracion.prueba@ipss.cl`. Todas las cuentas y su contraseña están en la sección 12.1.

Si algo falla, los errores más comunes y su solución están en la sección 13.3.

## Contenido

| Tema | Secciones |
|---|---|
| Diagramas | [Arquitectura (C4)](#diagramas-de-arquitectura-c4) · [Modelo de datos](#modelo-de-datos) |
| Conocer el proyecto | [1. Descripción del proyecto](#1-descripción-del-proyecto) · [2. Objetivo general](#2-objetivo-general) · [3. Tecnologías utilizadas](#3-tecnologías-utilizadas) · [4. Arquitectura del sistema](#4-arquitectura-del-sistema) |
| Instalar y ejecutar | [5. Programas necesarios y enlaces de descarga](#5-programas-necesarios-y-enlaces-de-descarga) · [6. Requisitos previos](#6-requisitos-previos) · [7. Descargar el proyecto desde GitHub](#7-descargar-el-proyecto-desde-github) · [8. Instalar las dependencias](#8-instalar-las-dependencias) · [9. Configurar el entorno](#9-configurar-el-entorno) · [10. Configurar la base de datos MySQL](#10-configurar-la-base-de-datos-mysql) · [11. Crear las tablas y catálogos](#11-crear-las-tablas-y-catálogos) · [12. Cargar los datos de prueba](#12-cargar-los-datos-de-prueba) · [13. Ejecutar la aplicación](#13-ejecutar-la-aplicación) |
| Cómo funciona | [14. Perfiles de usuario](#14-perfiles-de-usuario) · [15. Modalidades de práctica profesional](#15-modalidades-de-práctica-profesional) · [16. Estados de las solicitudes](#16-estados-de-las-solicitudes) · [17. Reglas de negocio implementadas](#17-reglas-de-negocio-implementadas) · [18. Seguridad](#18-seguridad) · [19. Rutas principales](#19-rutas-principales) |
| Probar y mantener | [20. Ejecutar pruebas automatizadas](#20-ejecutar-pruebas-automatizadas) · [21. Medición de cobertura](#21-medición-de-cobertura) · [22. Calidad del código](#22-calidad-del-código) · [23. Trabajo colaborativo con GitHub](#23-trabajo-colaborativo-con-github) |
| Estado del proyecto | [24. Funcionalidades pendientes](#24-funcionalidades-pendientes) · [25. Consideraciones importantes](#25-consideraciones-importantes) · [26. Alcance de esta versión (EA3)](#26-alcance-de-esta-versión-ea3) |

## 1. Descripción del proyecto

SGP-IPSS es una plataforma web desarrollada en la Clínica Tecnológica del Instituto Profesional San Sebastián (IPSS). Reúne en un solo lugar la inscripción de la práctica profesional, la revisión de sus documentos y la organización del Taller de Integración.

| Quién | Qué hace en la plataforma |
|---|---|
| Estudiante | Inscribe su práctica en una de las cuatro modalidades, sube sus documentos, sigue el estado, responde correcciones y forma su equipo de la Clínica |
| Coordinación académica y Dirección de carrera | Revisan las solicitudes de sus carreras, piden correcciones, aprueban o rechazan, y organizan los equipos, las plantillas y los periodos |
| Administración | Gestiona las cuentas, los roles y permisos, y los datos institucionales de la carta de presentación |

## 2. Objetivo general

Centralizar y digitalizar el proceso de práctica profesional, para que cada solicitud se pueda seguir de principio a fin, los antecedentes queden ordenados y la gestión académica sea más simple.

## 3. Tecnologías utilizadas

| Tecnología | Versión de referencia o función |
|---|---|
| PHP | 8.3 |
| Laravel | 13.42 |
| Composer | 2.x |
| MySQL | 8.4 LTS |
| SQLite | Base de datos para pruebas |
| Laravel Breeze | 2.4, base del ingreso local |
| Livewire y Volt | 3.8 y 1.11, para el ingreso y el perfil |
| Blade | Motor de plantillas |
| Tailwind CSS | 3.4, estilos de interfaz |
| CSS personalizado | Diseño institucional |
| Vite | 8, compilación de recursos |
| Node.js | 22.x, desde 22.12 |
| NPM | Incluido con Node.js |
| Pest | 4.7, pruebas automatizadas |
| Laravel Pint | 1.32, formato del código |
| Xdebug | 3.5.3, utilizado para cobertura |
| Git | 2.x |
| GitHub | Repositorio colaborativo |
| Visual Studio Code | Versión estable |

Las versiones exactas de las dependencias del proyecto se encuentran registradas en `composer.lock` y `package-lock.json`.

## 4. Arquitectura del sistema

SGP-IPSS es una **aplicación web monolítica y modular** hecha con Laravel. Se instala como una sola aplicación, con una base de datos MySQL y una carpeta privada para los archivos. Por dentro sigue el patrón Modelo-Vista-Controlador (MVC) de Laravel con una capa más: **los procesos de negocio no están en los controladores, sino en clases de acción** (`app/Actions`), apoyadas por clases reutilizables (`app/Support`).

Se eligió un monolito modular, y no servicios separados, porque hay un solo equipo, una sola institución y una sola base de datos: así la plataforma se instala, se prueba y se respalda como una sola pieza.

### Diagramas de arquitectura (C4)

En los dos diagramas, las flechas continuas son lo que funciona hoy y las punteadas, lo planificado con Microsoft 365.

**Nivel 1, contexto:** quién usa el sistema y con qué servicios externos se conecta.

[![Diagrama C4 de contexto: estudiante, revisor y administrador usan el SGP; Microsoft Entra ID y Microsoft Graph están planificados](docs/arquitectura/c4-1-contexto.png)](docs/arquitectura/c4-1-contexto.png)

**Nivel 2, contenedores:** las partes del sistema. Son la aplicación web, la tarea programada, la base de datos MySQL y el disco privado de archivos.

[![Diagrama C4 de contenedores: aplicación web Laravel, tarea programada, base de datos MySQL y almacenamiento privado de archivos](docs/arquitectura/c4-2-contenedores.png)](docs/arquitectura/c4-2-contenedores.png)

El modelo de datos está en la sección 11. Los archivos editables de los tres diagramas están en `docs/arquitectura/fuentes` y se abren con [draw.io](https://app.diagrams.net). Si cambia la arquitectura o la base de datos, hay que actualizar el archivo editable y volver a exportar su imagen.

### 4.1. Capas

```text
Navegador (pantallas Blade, ingreso y perfil con Livewire, Alpine.js)
   │
   ▼
Rutas ─ routes/web.php, routes/auth.php
   │    middleware: auth, CuentaActiva, perfil.estudiante, can:<permiso>, throttle
   ▼
Controladores ─ app/Http/Controllers, y Form Requests ─ app/Http/Requests
   │    validan, revisan el alcance de quien pide y devuelven la pantalla
   ▼
Acciones ─ app/Actions        Apoyo ─ app/Support        Avisos ─ app/Notifications
   │    procesos de negocio,     piezas reutilizables       correos
   │    con transacciones
   ▼
Modelos ─ app/Models (Eloquent)
   │
   ├──► MySQL ─ estructura en database/migrations
   ├──► Archivos ─ Storage, disco privado storage/app/private
   └──► Correo ─ canal mail de Laravel; MAIL_MAILER elige el servidor:
                 log (hoy) o microsoft-graph (app/Mail/Transport, apagado)

Consola ─ routes/console.php y app/Console/Commands:
   sgp:recordatorios-rtm (cada hora), sgp:admin, sgp:datos-prueba y sgp:probar-correo
```

| Capa | Dónde | Qué hace |
|---|---|---|
| Rutas | `routes/` | Dirección, nombre y middleware de cada pantalla, con el permiso que exige (`can:` con las constantes de `App\Models\Permiso`) |
| Middleware | `app/Http/Middleware` | `CuentaActiva` cierra la sesión de una cuenta desactivada. `PerfilEstudianteCompleto` pide completar el perfil antes de usar las pantallas del estudiante |
| Controladores | `app/Http/Controllers` | Reciben la petición, revisan qué puede ver quien pide (sus carreras, sus solicitudes), llaman a la acción y devuelven la pantalla o la redirección. Los formularios llegan ya validados por su Form Request |
| Validación | `app/Http/Requests`, `app/Rules`, `app/Support` | Un Form Request por formulario, con sus reglas y mensajes en español. Antes de validar revisa que el registro sea de quien pide (si no, 404); después de las reglas, lo que mira más de un dato, como que dos periodos no se crucen. Las reglas que usan varias pantallas están en `RutChileno`, `ReglasDocumento` y `DatosEstudiante` |
| Acciones | `app/Actions` | Los procesos de negocio. Los que guardan cambios lo hacen en una transacción, y bloquean las filas que dos personas podrían cambiar a la vez |
| Apoyo | `app/Support` | Piezas sin pantalla propia: alcances, envío de avisos, texto con formato, lectura de la lista del Taller, informe del Taller y descargas |
| Avisos | `app/Notifications` | El correo de cada aviso |
| Correo | `app/Mail/Transport`, `config/mail.php` | `MicrosoftGraphTransport` envía por Microsoft Graph cuando `MAIL_MAILER=microsoft-graph`. En esta versión está apagado: los correos quedan en el registro (`log`) |
| Modelos | `app/Models` | Tablas, relaciones, consultas con nombre (scopes) y constantes de catálogo (estados, roles, permisos, modalidades) |
| Vistas | `resources/views`, `app/View/Components`, `app/Livewire` | Pantallas Blade, componentes reutilizables (`<x-avisos-pendientes />`) y el ingreso y el perfil con Livewire y Volt |
| Consola | `routes/console.php`, `app/Console/Commands` | Recordatorio del RTM final cada hora, primer administrador, datos de prueba y correo de prueba |
| Datos | `database/migrations`, `database/seeders` | Estructura de la base de datos y catálogos |
| Pruebas | `tests/Feature`, `tests/Unit` | Pruebas con Pest (sección 20) |

### 4.2. Estructura de carpetas

```text
app/
    Actions/             Procesos de negocio
    Console/Commands/    sgp:admin, sgp:datos-prueba y sgp:probar-correo
    Http/
        Controllers/     Peticiones web
        Middleware/      CuentaActiva y PerfilEstudianteCompleto
        Requests/        Form Requests: la validación de cada formulario
    Livewire/            Formulario de ingreso y cierre de sesión
    Mail/Transport/      Envío por Microsoft Graph (apagado)
    Models/              Modelos Eloquent
    Notifications/       Correos de los avisos
    Providers/           Gates, eventos y Volt
    Rules/               Validación del RUT
    Support/             Piezas reutilizables
    View/Components/     Componentes Blade
config/sgp.php           Interruptores INGRESO_LOCAL e INSCRIPCION_ABIERTA_DEMO
config/mail.php          Servidor de correo (MAIL_MAILER): log o microsoft-graph
database/
    migrations/
    seeders/
docs/arquitectura/       Diagramas C4 y modelo de datos, con sus archivos editables
public/css/              Diseño institucional
resources/
    views/               Pantallas Blade y páginas Livewire (Volt)
    css/, js/            Recursos que compila Vite
routes/
    web.php              Pantallas
    auth.php             Ingreso local (solo con INGRESO_LOCAL=true)
    console.php          Recordatorio del RTM final y su horario
tests/
    Feature/
    Unit/
```

### 4.3. Módulos

| Módulo | Controladores o páginas | Acciones y apoyo |
|---|---|---|
| Ingreso | `routes/auth.php`, `app/Livewire/Forms/LoginForm.php` y páginas Volt | Middleware `CuentaActiva`, interruptor `INGRESO_LOCAL` |
| Inscripción de práctica | `PracticeApplicationController`, `PracticeLookupController` (autocompletado por RUT) | `RegistrarSolicitud`, `StoreSolicitudRequest`, `ReglasDocumento`, `RutChileno` |
| Seguimiento del estudiante | `PracticeTrackingController` | `ResponderCorreccion`, `RespondSolicitudRequest`, `ReglasDocumento`, `DescargaDocumento`, `TextoEnriquecido`, componente `AvisosPendientes` |
| Revisión y estados | `PracticeReviewController`, `PracticeStatusController` | `CambiarEstadoSolicitud`, `EmitirCartaPresentacion`, `SolicitudACargoRequest` y sus hijas (`RequestCorrectionRequest`, `ApproveSolicitudRequest`, `RejectSolicitudRequest`), `AvisoSolicitud`, `TextoEnriquecido`, componente `RespuestasPorRevisar` |
| Taller de Integración | `StudentTeamController`, `TeamManagementController` | `ConformarEquipos`, `AsignarSeccionTaller`, `InscribirDeOficio`, `ListaTaller`, `InformeTaller` |
| Recordatorio del RTM final | Comando `sgp:recordatorios-rtm` | `EnviarRecordatoriosRtm`, aviso `RecordatorioRtmFinal` |
| Personas | `StaffMemberController`, `StudentController`, `AccountStatusController` | `AlcanceFuncionarios`, `AlcanceEstudiantes`, `DatosEstudiante`, `StoreFuncionarioRequest`, `UpdateFuncionarioRequest`, `UpdateEstudianteRequest` |
| Administración | `RolePermissionController`, `InstitutionalSettingsController`, `AcademicPeriodController` | `Permiso::CATALOGO`, `BitacoraAuditoria::registrar`, `UpdatePermisosRequest`, `StoreRolRequest`, `UpdateConfiguracionRequest`, `PeriodoAcademicoRequest` |
| Plantillas | `TemplateController` | `AgregarPlantilla`, `SubirPlantilla`, `QuitarPlantilla`, `StorePlantillaRequest`, `UpdatePlantillaRequest`, `DescargaDocumento` |
| Correo con Microsoft 365 (apagado) | Comando `sgp:probar-correo` | `MicrosoftGraphTransport`, registrado con `Mail::extend` en `AppServiceProvider` |

### 4.4. Principios de diseño

**Responsabilidad única (la S de SOLID).** Cada clase tiene un solo motivo para cambiar.

- Cada proceso de negocio está en su propia acción: inscribir (`RegistrarSolicitud`), cambiar el estado (`CambiarEstadoSolicitud`), responder una corrección (`ResponderCorreccion`), emitir la carta (`EmitirCartaPresentacion`), armar los equipos (`ConformarEquipos`), asignar la sección (`AsignarSeccionTaller`), inscribir de oficio (`InscribirDeOficio`), enviar los recordatorios del RTM (`EnviarRecordatoriosRtm`) y agregar, subir o quitar una plantilla (`AgregarPlantilla`, `SubirPlantilla`, `QuitarPlantilla`).
- Cada formulario se valida en su Form Request (`app/Http/Requests`): el controlador no arma reglas ni mensajes. Ahí también está lo que se revisa antes de validar, como que la solicitud sea de una carrera a cargo (`SolicitudACargoRequest`) o que todavía espere correcciones (`RespondSolicitudRequest`).
- Cada pieza de apoyo hace una sola cosa: `TextoEnriquecido` sanea el HTML, `ListaTaller` lee el CSV, `AlcanceFuncionarios` decide a quién ve y cambia cada funcionario, `AvisoSolicitud` envía un aviso y lo registra.
- **Por qué:** cada regla se escribe una sola vez y se usa desde varios lugares. Las acciones las llaman los controladores, el comando del recordatorio y la carga de datos de prueba (`DatosDePruebaSeeder`). Así, los datos de demostración pasan por las mismas validaciones que un usuario real. Además, cada acción se prueba sin pasar por la web: por ejemplo, `RecordatorioRtmTest` llama directamente a `EnviarRecordatoriosRtm`.

**Abierto/cerrado (la O).** Se agrega comportamiento sin modificar lo que ya funciona.

- **Avisos:** `AvisoDeSolicitud` arma el correo y el texto que queda en la tabla `notificaciones`. Cada aviso es una subclase que solo define su asunto, sus párrafos y su enlace (`SolicitudRevisada`, `CorreccionRespondida`, `InscripcionDeOficio`, `RecordatorioRtmFinal`). Un aviso nuevo es una clase nueva; `AvisoSolicitud::enviar` no cambia.
- **Permisos:** `Permiso::CATALOGO` es la única lista de permisos. `AppServiceProvider` crea un Gate por cada uno y `PermisoSeeder` los copia a la tabla. Un permiso nuevo es una línea en el catálogo.
- **Estados:** `CambiarEstadoSolicitud::ACCIONES` es una tabla que dice, para cada acción, desde qué estados se puede, a qué estado pasa y qué permiso exige. Una transición nueva es una fila más; la revisión del estado de origen, del permiso y el bloqueo es la misma para todas.
- **Documentos:** lo que pide cada modalidad es un dato (`modalidad_tipo_documento`), no código. Coordinación agrega un documento desde «Plantillas» (`AgregarPlantilla`), y el formulario y su validación (`StoreSolicitudRequest`, `ReglasDocumento`) lo piden sin cambiar el código.
- **Correo:** el envío por Microsoft Graph se agregó como un transporte nuevo (`MicrosoftGraphTransport`), registrado con `Mail::extend`. Para agregarlo no se tocó ningún aviso, acción ni controlador.

**Sustitución de Liskov (la L).** `AvisoSolicitud::enviar` recibe cualquier `AvisoDeSolicitud` y funciona igual con las cuatro subclases: las registra y las envía sin preguntar de qué tipo son. Lo mismo pasa con el correo: `MicrosoftGraphTransport` cumple el contrato de transporte de Symfony Mailer (`TransportInterface`, por medio de `AbstractTransport`), el mismo que cumplen `log` y `smtp`, y cuando falla lanza `TransportException`, como el de SMTP. Por eso `AvisoSolicitud` registra el error igual con cualquier servidor.

**Segregación de interfaces (la I).** No se crearon interfaces propias, porque cada pieza tiene una sola implementación: una interfaz sería una capa sin uso. Se implementan las de Laravel cuando corresponde, como `ValidationRule` en `RutChileno`.

**Inversión de dependencias (la D).**

- Los controladores no crean las acciones: las reciben del contenedor de servicios de Laravel. Por ejemplo, `PracticeStatusController` recibe `CambiarEstadoSolicitud` en su constructor, y esta recibe `EmitirCartaPresentacion`.
- Las acciones dependen de abstracciones de Laravel, no de un servicio concreto. El correo sale por el canal `mail` (el servidor lo define `MAIL_MAILER`), los archivos se guardan con `Storage::disk(Documento::DISCO)` (el lugar lo define `config/filesystems.php`) y la persona que ingresó se obtiene de `Auth`. Por eso el paso a Microsoft 365 (sección 4.6) no toca las acciones.

**No repetir (DRY).**

- `ReglasDocumento`: la inscripción y la respuesta a las correcciones aceptan y rechazan exactamente los mismos archivos.
- `DatosEstudiante`: las mismas reglas y mensajes en «Completar perfil», «Mi perfil» y «Estudiantes».
- Form Requests que comparten lo común: `SolicitudACargoRequest` busca la solicitud para los cuatro botones del recuadro «Estado»; `ObservacionConAdjuntosRequest` tiene las reglas del texto y de los adjuntos de la corrección y del rechazo; `PlantillaRequest` y `FuncionarioRequest` reúnen las reglas y los mensajes de sus pantallas.
- `AlcanceFuncionarios` y `AlcanceEstudiantes`: quién ve a quién está en un solo lugar, que usan la lista, la edición y el guardado.
- Componentes Blade para los bloques que se repiten (`<x-avisos-pendientes />`, `<x-plantillas-disponibles />`, `<x-respuestas-por-revisar />`).
- Consultas con nombre en los modelos para las que se repiten (`Solicitud::aCargoDe`, `Solicitud::conEstado`, `Notificacion::pendientesDe`).

**Mantenerlo simple (KISS y YAGNI).** Lo que no se usó, a propósito:

- **Repositorios:** Eloquent ya es la capa de datos, y un repositorio encima solo repetiría sus métodos.
- **Colas:** los avisos se envían en el momento (`notifyNow`). Así quien cambia el estado sabe enseguida si el correo falló, y el servidor no necesita un proceso de colas. Si el volumen creciera, se pueden enviar con las colas de Laravel.
- **SDK de Microsoft:** el transporte de Graph usa el cliente HTTP de Laravel. Son dos peticiones (pedir el permiso y enviar el correo), y un SDK habría agregado un paquete al proyecto.
- **Pantallas de mantenimiento:** funcionarios, estudiantes, periodos, roles y configuración guardan sus cambios en su propio controlador, con su transacción y su registro en la bitácora, porque ninguna otra parte usa esa lógica. Plantillas sí tiene acciones, porque no es solo mantenimiento: agregar o quitar una plantilla cambia los documentos que pide la inscripción.
- **Validaciones simples:** Laravel propone el Form Request para las validaciones complejas. Las de uno o dos campos con reglas fijas quedan en el controlador con `$request->validate()`: el RUT del autocompletado, la modalidad elegida al inscribir y, en el Taller, la sección, el equipo de destino, la planilla de la lista y el periodo y la carrera de la pantalla. Los filtros de la lista de solicitudes tampoco usan Form Request: un filtro que no vale se ignora y se avisa en la lista, en vez de rechazar la página.

### 4.5. Patrones de diseño

| Patrón | Dónde | Para qué |
|---|---|---|
| Modelo-Vista-Controlador | Toda la aplicación | Separa los datos, las pantallas y las peticiones |
| Acción (Command) | `app/Actions` (clases con `__invoke`) | Un proceso de negocio por clase, que se usa desde la web, la consola y los datos de prueba |
| Método plantilla (Template Method) | `AvisoDeSolicitud::toMail()` y `mensaje()`; `ObservacionConAdjuntosRequest` y `PlantillaRequest` | El formato del correo es uno solo y cada aviso completa sus partes. Lo mismo en la validación: la corrección y el rechazo solo dicen sus campos, y cada recuadro de Plantillas dice el suyo |
| Máquina de estados | `CambiarEstadoSolicitud::ACCIONES` | Los cambios de estado de la solicitud (Recepcionado, En revisión, Pendiente de estudiante, Aprobada y Rechazada), en un solo lugar |
| Middleware (cadena de filtros) | `CuentaActiva`, `PerfilEstudianteCompleto`, `can:` | Cada petición pasa por los mismos controles antes de llegar al controlador |
| Gates de autorización | `AppServiceProvider` y rutas con `can:` | Permisos por casillas (`permiso_rol`), no por nombre de rol |
| Form Request | `app/Http/Requests` (`StoreSolicitudRequest`, `ApproveSolicitudRequest`, `PeriodoAcademicoRequest`…) | La validación de cada formulario, fuera del controlador. `prepareForValidation()` revisa antes el alcance (404) y `after()` hace las revisiones que miran más de un dato |
| Observador (eventos) | `Event::listen(Login::class, …)` en `AppServiceProvider` | Anota el último ingreso, sea con contraseña o, más adelante, con Microsoft |
| Interruptor de funciones (feature toggle) | `INGRESO_LOCAL` e `INSCRIPCION_ABIERTA_DEMO` (`config/sgp.php`) | Apaga el ingreso local para el paso a Microsoft sin borrar código, y abre la inscripción en la demostración |
| Transacción con bloqueo de filas | `DB::transaction` y `lockForUpdate` en las acciones | Dos personas a la vez no dejan datos a medias, como dos estudiantes que toman el último cupo de un equipo |
| Lista blanca | `TextoEnriquecido` | El HTML del revisor se vuelve a armar solo con las etiquetas permitidas |
| Consultas con nombre (scopes) | Modelos (`scopeACargoDe`, `scopeConEstado`) | Consultas reutilizables con un nombre del negocio |
| Adaptador (Adapter) | `MicrosoftGraphTransport` | Traduce el correo de Laravel (Symfony Mailer) a la API `sendMail` de Microsoft Graph. `MAIL_MAILER` lo elige sin tocar el código |
| Bitácora de auditoría | `BitacoraAuditoria::registrar` | Cada cambio administrativo queda con quién, cuándo y qué |
| Componentes de vista | `app/View/Components` | Bloques de pantalla reutilizables |

### 4.6. Preparada para Microsoft 365, sin conectarse todavía

En esta versión la plataforma no se conecta a ningún servicio de Microsoft. Se ingresa con correo y contraseña, y los correos se escriben en `storage/logs/laravel.log` (`MAIL_MAILER=log`). La arquitectura ya deja cada servicio detrás de una pieza que se puede cambiar sin tocar el resto:

| Servicio | En esta versión | En la versión oficial | Lo que ya está listo |
|---|---|---|---|
| Ingreso (Microsoft Entra ID) | Ingreso local con contraseña (`INGRESO_LOCAL=true`) | OAuth 2.0 / OpenID Connect con Laravel Socialite | `usuarios.microsoft_id`, contraseña opcional, el interruptor `INGRESO_LOCAL` y `sgp:admin` sin contraseña (sección 18) |
| Correo (Exchange Online) | Registro local (`MAIL_MAILER=log`) | Microsoft Graph con OAuth 2.0, desde un buzón del IPSS (`MAIL_MAILER=microsoft-graph`, sección 18) | El transporte `MicrosoftGraphTransport`, probado y apagado, y el comando `sgp:probar-correo`. Todo correo sale por el canal `mail` de Laravel, así que ningún aviso cambia |

El correo ya está programado: encenderlo es configuración. El ingreso con Microsoft está planificado, pero falta programarlo (sección 18).

### 4.7. Convenciones de Laravel

- Carpetas, clases (sufijo `Controller`, modelos en singular), migraciones y seeders siguen la estructura de Laravel, con carga automática PSR-4.
- Formato PSR-12 revisado con Laravel Pint (sección 22).
- `env()` se usa solo dentro de `config/`. El código lee la configuración con `config()`, por ejemplo `config('sgp.ingreso_local')`.
- Cada pantalla tiene una ruta con nombre (`staff.practices.approve`) y las vistas la enlazan con `route()`.
- Las llaves foráneas se declaran con `constrained()` y dicen qué pasa al borrar. La mayoría (29 de 40) usa `restrictOnDelete()`: no se puede borrar un registro que otro usa.
- Los modelos que convierten tipos de datos lo declaran con el método `casts()`.
- **Idioma:** el vocabulario del negocio va en español, como lo usa el IPSS: modelos, tablas, columnas, acciones y mensajes (`Solicitud`, `folio`, `ConformarEquipos`). Los nombres de los controladores, de sus métodos públicos y de las rutas van en inglés, como los de Laravel (`PracticeStatusController::approve`, ruta `staff.practices.approve`); los métodos privados, en español. Como Laravel forma los plurales en inglés, cada modelo declara su tabla (`protected $table = 'solicitudes'`).

## 5. Programas necesarios y enlaces de descarga

Antes de comenzar, cada integrante debe instalar los siguientes programas en su computador.

### 5.1. Visual Studio Code

Editor de código utilizado para desarrollar el proyecto.

**Descarga:** https://code.visualstudio.com/Download

### 5.2. Git para Windows

Herramienta para administrar las versiones del código y trabajar colaborativamente mediante GitHub.

**Descarga:** https://git-scm.com/install/win

### 5.3. PHP 8.3

Lenguaje de programación utilizado por Laravel.

**Descarga:** https://www.php.net/downloads.php?os=windows&version=8.3

Seleccionar una versión Windows x64 de PHP 8.3 compatible con el proyecto.

Después de descomprimir PHP (por ejemplo, en `C:\php83`):

1. Agregar esa carpeta a la variable `Path` de Windows, para que el comando `php` funcione en cualquier terminal.
2. Copiar `php.ini-development` como `php.ini`, en la misma carpeta.
3. En `php.ini`, quitar el `;` inicial de estas líneas para habilitar las extensiones que usa el proyecto:

   ```ini
   extension_dir = "ext"
   extension=curl
   extension=fileinfo
   extension=mbstring
   extension=openssl
   extension=pdo_mysql
   extension=pdo_sqlite
   extension=sqlite3
   extension=zip
   ```

4. Ajustar los topes de subida de archivos (sección 6).

### 5.4. Composer

Administrador de dependencias de PHP.

**Descarga:** https://getcomposer.org/download/

### 5.5. Node.js y NPM

Herramientas necesarias para administrar y compilar los recursos del frontend.

**Descarga:** https://nodejs.org/en/download/

El entorno de desarrollo utiliza Node.js 22.12 o una versión compatible posterior.

NPM se instala junto con Node.js.

### 5.6. MySQL Community Server 8.4

Sistema gestor de bases de datos utilizado para almacenar la información de SGP-IPSS.

**Descarga:** https://dev.mysql.com/downloads/mysql/8.4.html?os=3

Seleccionar:

- Windows (x86, 64-bit).
- MSI Installer.
- MySQL Community Server 8.4 LTS.

Durante la instalación se debe configurar la contraseña del usuario administrador `root`.

### 5.7. MySQL Workbench

Herramienta gráfica para administrar MySQL, crear bases de datos y ejecutar consultas SQL.

**Descarga:** https://dev.mysql.com/downloads/workbench/

Seleccionar la versión correspondiente a Windows de 64 bits.

MySQL Workbench es complementario: no reemplaza la instalación de MySQL Server.

**Importante:** no es necesario instalar XAMPP. Si ya está instalado, evitar ejecutar simultáneamente su servicio MySQL y el servidor MySQL independiente utilizando el mismo puerto 3306.

### 5.8. Xdebug (opcional)

Extensión PHP utilizada para medir la cobertura del código durante las pruebas automatizadas.

**Descarga:** https://xdebug.org/download

La versión descargada debe ser compatible con la versión de PHP, arquitectura, compilador y configuración Thread Safety de cada computador.

Xdebug no es necesario para ejecutar normalmente la aplicación.

## 6. Requisitos previos

Comprobar desde PowerShell que los programas funcionan:

```powershell
php -v
composer --version
node -v
npm.cmd -v
git --version
```

**Por qué `npm.cmd` y no `npm`:** en Windows, PowerShell viene con la ejecución de scripts deshabilitada y `npm` falla con «la ejecución de scripts está deshabilitada en este sistema». `npm.cmd` hace lo mismo y funciona siempre. En la consola CMD, macOS o Linux se escribe `npm`.

Comprobar las extensiones PDO:

```powershell
php -m | Select-String "PDO|pdo_mysql|pdo_sqlite"
```

Se requiere `pdo_mysql` para la aplicación y `pdo_sqlite` para las pruebas automatizadas.

Los documentos se suben en PDF de hasta 10 MB y una solicitud puede llevar hasta 5 (emprendimiento, si se adjuntan ambos documentos alternativos). En el `php.ini` que usa `php artisan serve` (se ve con `php --ini`), ajustar y reiniciar el servidor:

```ini
upload_max_filesize = 12M
post_max_size = 64M
```

- `upload_max_filesize` es el tope por archivo. Va 2 MB por encima del límite de la aplicación para que un PDF de 11 MB llegue a Laravel y el estudiante vea «no puede superar los 10 MB». Si PHP lo corta antes, solo puede decir «no se pudo cargar».
- `post_max_size` es el tope del envío completo: 5 archivos × 12 MB + los campos de texto. Si se supera, PHP descarta todo el formulario. Lo mismo vale para los archivos que adjunta el revisor al pedir una corrección o al rechazar (hasta 5 de 10 MB).
- Con los valores por defecto de PHP (2M / 8M), los archivos de más de 2 MB se rechazan antes de llegar a la aplicación.
- Son topes, no reservas: PHP escribe cada archivo en una carpeta temporal del disco (no en memoria), así que subirlos no aumenta el consumo de `memory_limit`.
- El formulario revisa formato y tamaño al elegir cada archivo, para no subir algo que el servidor rechazará.

En producción, el servidor web también debe aceptar envíos de ese tamaño. Por ejemplo, en Nginx `client_max_body_size 64m;` (por defecto es 1 MB).

## 7. Descargar el proyecto desde GitHub

Repositorio oficial:

https://github.com/Kamikazejar/sgp-ipss

Clonar el repositorio:

```powershell
git clone https://github.com/Kamikazejar/sgp-ipss.git
```

Ingresar a la carpeta:

```powershell
cd sgp-ipss
```

La rama por defecto, `main`, tiene la versión que se entrega. Las demás ramas están en la sección 23.

## 8. Instalar las dependencias

Instalar las dependencias de PHP:

```powershell
composer install
```

Instalar las dependencias de JavaScript:

```powershell
npm.cmd ci
```

Estos comandos instalan las versiones exactas registradas en `composer.lock` y `package-lock.json`. `composer install` puede tardar varios minutos la primera vez.

## 9. Configurar el entorno

Para una instalación nueva, crear el archivo de configuración local:

```powershell
Copy-Item .env.example .env
```

Generar la clave de aplicación:

```powershell
php artisan key:generate
```

No sobrescribir el archivo `.env` ni regenerar la clave de una instalación existente sin una razón justificada.

**Hora de Chile:** la zona horaria es `America/Santiago` (con horario de verano), fija en `config/app.php`; no depende del `.env`. Las fechas y horas que muestra el sistema y el "hoy" de la inscripción son los de Chile, igual que en MySQL. Hasta el 2026-12-07 era UTC: los registros guardados antes de ese cambio muestran 3 horas de más (4 en invierno) hasta regenerar los datos de demostración (`php artisan migrate:fresh --seed` y los seeders de la sección 12).

### 9.1. Interruptor del ingreso local (`INGRESO_LOCAL`)

La variable `INGRESO_LOCAL` del `.env` decide si se puede ingresar con correo y contraseña. Se lee en `config/sgp.php`.

| Valor | Uso | Qué pasa |
|---|---|---|
| `true` | Demostración (local) | Funcionan el registro de estudiantes, el ingreso con contraseña, "¿Olvidaste tu contraseña?" y "Cambiar contraseña" en "Mi perfil". |
| `false` | Versión oficial | Todo lo anterior se apaga: sus rutas dejan de existir (404), el login muestra el aviso de ingresar con Microsoft y "Mi perfil" no ofrece cambiar la contraseña. |

- Si la variable no está en el `.env`, vale `true`, porque el ingreso con Microsoft todavía no está programado (sección 18).
- Después de cambiarla, ejecutar `php artisan optimize:clear`. Si no, Laravel puede seguir usando la configuración y las rutas guardadas en caché.
- En la demostración, el correo de "¿Olvidaste tu contraseña?" no se envía: queda escrito en `storage/logs/laravel.log` (`MAIL_MAILER=log`). Ahí se copia el enlace.
- No hay verificación de correo. En la demostración los correos son inventados, y con Microsoft la cuenta institucional ya está verificada.

### 9.2. Inscripción abierta para la demostración (`INSCRIPCION_ABIERTA_DEMO`)

El único periodo cargado es el T3-2026 real, cuya inscripción cerró el 25-09-2026. Para probar inscripciones en cualquier fecha, agregar al `.env`:

```env
INSCRIPCION_ABIERTA_DEMO=true
```

- Si ningún periodo tiene la inscripción abierta hoy, el periodo activo (`activo = 1`, el T3-2026) recibe inscripciones igual, pero solo mientras su trimestre no termine: nunca se inscribe en un periodo terminado (el T3-2026 terminó el 20-12-2026; para seguir probando, crear un periodo en «Periodos» o cargar los datos de prueba, sección 12). La pantalla de inscripción dice "inscripción abierta para la demostración" en vez de la fecha de cierre.
- Solo funciona con `APP_ENV=local`. En la versión oficial no tiene efecto aunque quede en `true`.
- Si la variable no está en el `.env`, vale `false` y se respetan las fechas de cada periodo.
- Después de cambiarla, ejecutar `php artisan optimize:clear`.

## 10. Configurar la base de datos MySQL

Cada integrante debe crear su propia base de datos local.

Nombre de la base de datos:

`sgp_ipss`

Desde MySQL Workbench, conectarse con el usuario `root`, abrir una pestaña SQL y ejecutar:

```sql
CREATE DATABASE IF NOT EXISTS sgp_ipss
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'sgp_user'@'localhost'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

CREATE USER IF NOT EXISTS 'sgp_user'@'127.0.0.1'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

ALTER USER 'sgp_user'@'localhost'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

ALTER USER 'sgp_user'@'127.0.0.1'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

GRANT ALL PRIVILEGES ON sgp_ipss.*
TO 'sgp_user'@'localhost';

GRANT ALL PRIVILEGES ON sgp_ipss.*
TO 'sgp_user'@'127.0.0.1';

FLUSH PRIVILEGES;
```

Reemplazar todas las apariciones de `CAMBIAR_POR_CLAVE_PROPIA` por una misma contraseña privada.

Estas instrucciones corresponden a la configuración inicial de un entorno local. Si el usuario MySQL ya existe y funciona correctamente, no es necesario cambiar su contraseña.

Después, abrir el archivo `.env` y escribir la contraseña en `DB_PASSWORD`. Los demás valores ya vienen en `.env.example`; conviene revisar que sean estos:

```ini
APP_NAME=SGP-IPSS
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sgp_ipss
DB_USERNAME=sgp_user
DB_PASSWORD=CLAVE_PROPIA

MAIL_MAILER=log
```

Si la contraseña tiene espacios o el signo `#`, se escribe entre comillas dobles. Cada integrante debe utilizar sus propias credenciales locales.

**Importante:** el archivo `.env` no debe subirse a GitHub ni compartirse con otros integrantes.

## 11. Crear las tablas y catálogos

Hay dos caminos:

- **Para probar la plataforma con datos ficticios**, pasar directo a la sección 12.1: ese comando también crea las tablas y los catálogos.
- **Para partir con la base vacía**, solo con los catálogos, seguir con esta sección.

Ejecutar:

```powershell
php artisan config:clear
```

Después:

```powershell
php artisan migrate --seed
```

Si la base de datos ya tenía tablas de una versión anterior del esquema, usar `php artisan migrate:fresh --seed` (borra todos los datos locales).

Este comando ejecuta las migraciones e inicializa los catálogos:

- Roles de usuario (estudiante, coordinador, director, administrador) y el catálogo de permisos, con las casillas por defecto (sección 14).
- Las 23 carreras del formulario institucional (códigos provisionales). Las ingenierías quedan marcadas con título técnico intermedio.
- Las 16 regiones y 346 comunas de Chile.
- Las 4 modalidades del formulario "Inscripción Proceso de Título", con sus requisitos documentales e instrucciones.
- Los 5 estados de la solicitud.
- El periodo T3-2026 (inscripción del 12-08-2026 al 25-09-2026).

### Modelo de datos

[![Diagrama entidad-relación del SGP: usuarios y seguridad, solicitudes, gestión documental, Taller de Integración, comunicación y auditoría](docs/arquitectura/modelo-de-datos.png)](docs/arquitectura/modelo-de-datos.png)

La imagen se abre en tamaño completo al presionarla. Muestra las 28 tablas propias, con sus columnas y sus 40 relaciones, agrupadas por tema. El diagrama nombra algunas tablas en singular (`solicitud`); en la base de datos van en plural (`solicitudes`).

El centro del modelo es `solicitudes`: cada una pertenece a un estudiante, una modalidad y un periodo, y de ella salen sus documentos, observaciones e historial.

| Tabla | Descripción |
|---|---|
| usuarios, roles, rol_usuario | Usuarios y sus roles |
| permisos, permiso_rol | Catálogo de permisos y las casillas de cada rol (sección 14.4) |
| carreras, responsables_carrera | Carreras y sus directores/coordinadores |
| estudiantes | Datos académicos y domicilio del estudiante |
| regiones, comunas | División político-administrativa |
| periodos_academicos | Trimestres y su ventana de inscripción |
| modalidades, tipos_documentos, modalidad_tipo_documento | Modalidades, documentos que exige cada una y plantillas descargables |
| centros_practica, supervisores | Empresas (RUT y razón social) y supervisores (RUT, nombre, teléfono y correo). Se buscan por RUT; el estudiante puede actualizar sus datos |
| solicitudes | Solicitud de práctica (folio, fechas, cargo, título intermedio) |
| estados, historial_estados | Los 5 estados y cada cambio; el estado actual es el último registro |
| documentos | PDF adjuntos (con hash SHA-256). Un documento corregido apunta al que reemplaza (`documento_anterior_id`): la versión anterior se conserva, pero solo se muestran las vigentes |
| observaciones, adjuntos_observacion | Correcciones pedidas, respuestas del estudiante y motivos de rechazo; archivos de evidencia que adjunta el revisor (PDF, JPG o PNG, con hash SHA-256) |
| seguros_escolares | Carta de presentación con la constancia del seguro escolar: su número y la fecha en que se emitió |
| inscritos, grupos_trabajo | Taller de Integración: la sección de cada inscrito y su equipo de la Clínica |
| notificaciones | Avisos en la plataforma y por correo, con el resultado del envío |
| configuracion_institucional | Datos, logo, timbre y firmas que usa la carta |
| bitacora_auditoria | Registro de auditoría: quién hizo cada cambio administrativo, cuándo y qué cambió |

Laravel agrega sus propias tablas de apoyo (sesiones, caché, colas, recuperación de contraseña y migraciones).

No ejecutar `migrate:fresh` ni `db:wipe` sobre una base de datos que contenga información que se necesite conservar.

## 12. Cargar los datos de prueba

### 12.1. Con un comando (recomendado)

Con la base de datos creada (sección 10), un solo comando deja la plataforma lista para probar:

```powershell
php artisan sgp:datos-prueba
```

- Pide confirmación. Después **borra toda la base de datos** y los archivos subidos (`storage/app/private`: solicitudes, observaciones, cartas, plantillas y configuración), crea las tablas con los catálogos (`migrate:fresh --seed`) y carga `DatosDePruebaSeeder`.
- Crea 8 funcionarios y 56 estudiantes. **Todas las cuentas tienen la contraseña `12345678`**. La lista completa de cuentas, con el caso de cada estudiante, y el plan de pruebas, con sus casos formales, están en el informe de avance (pestañas «Datos de prueba» y «Plan de pruebas»).
- Las solicitudes pasan por los mismos pasos que en la plataforma: historial, observaciones, avisos en el panel, bitácora, tres cartas de presentación y equipos de la Clínica. Mientras se cargan no sale ningún correo.
- Sube las plantillas (ficha de inscripción, RTM y «Descripción del proceso y sus asignaturas») y deja completa la configuración de la carta (logo, timbre y firma de prueba). Los archivos están en `database/datos-prueba`.
- `database/datos-prueba/lista-del-taller-ejemplo.csv` es una planilla para probar la «Lista del Taller» (inscripción de oficio), con filas que se inscriben y filas que se omiten a propósito.
- Para **reiniciar** después de probar flujos, solicitudes o imágenes, se ejecuta el mismo comando. Con `--force` no pide confirmación.
- Solo funciona con `APP_ENV=local`. Para cargar los datos sin borrar nada (por ejemplo, en una base recién creada con `php artisan migrate --seed`): `php artisan db:seed --class=DatosDePruebaSeeder`. Si los datos ya están, no hace nada.

| Cuenta | Rol |
|---|---|
| administracion.prueba@ipss.cl | Administrador (ve todas las carreras) |
| direccion.prueba@ipss.cl | Director de Ingeniería en Informática |
| coordinacion.prueba@ipss.cl | Coordinadora de Ingeniería en Informática |
| direccion.logistica@ipss.cl / coordinacion.logistica@ipss.cl | Dirección y coordinación de Técnico en Logística |
| coordinacion.compartida@ipss.cl | Coordinadora de las dos carreras |
| tutoria.prueba@ipss.cl | Rol personalizado «Tutoría»: solo ve solicitudes |
| coordinacion.inactiva@ipss.cl | Cuenta desactivada: no puede ingresar |
| est01@estudiante.ipss.cl … est56@estudiante.ipss.cl | Estudiantes: cada número es un caso |

**Fechas.** El escenario está armado para el 08-12-2026: el T2-2026 ya terminó, el T3-2026 está en curso (inscripción cerrada) y la inscripción del T1-2027 está abierta. Al cargar los datos, todas las fechas (periodos, solicitudes, historial, avisos, cartas y equipos) se corren las semanas completas que van de ese día a hoy (`DatosDePruebaSeeder::desfaseEnDias`), así que el escenario es el mismo se cargue cuando se cargue y cada fecha cae en el mismo día de la semana: el T3-2026 sigue en curso por lo menos 6 días más y la inscripción del T1-2027, por lo menos 3 semanas. Al terminar, el comando dice hasta cuándo va cada periodo. Para una demostración, conviene cargarlos el mismo día. Los nombres de los periodos no cambian, y el número de cada carta lleva el año en que se emitió.

**Correos.** Con `MAIL_MAILER=log`, los correos que envía la plataforma durante las pruebas (avisos, «Crear mi contraseña») quedan en `storage/logs/laravel.log`.

**Recordatorio del RTM.** Dos convalidaciones del T3-2026 (est37 y est39) esperan su recordatorio: sale con `php artisan sgp:recordatorios-rtm` (o con `php artisan schedule:work` en otra terminal).

### 12.2. Seeders anteriores (opcional)

Antes de `sgp:datos-prueba` se usaban tres seeders sueltos. Siguen funcionando, pero **no se combinan con los datos de prueba** (repiten cuentas de funcionarios y nombres de equipos):

- `DemoUserSeeder`: las tres cuentas de coordinación, dirección y administración, con una contraseña que se escribe al ejecutarlo (se pide dos veces, sin mostrarla; si las cuentas existen, les pone la nueva y las reactiva). En Windows la contraseña se lee en la codificación de la consola y se convierte (`App\Support\ContrasenaConsola`).
- `DemoPracticeSeeder`: ocho estudiantes `demo.NN` con una solicitud del T3-2026 cada uno (no pueden ingresar).
- `DemoEquiposSeeder`: equipos de la Clínica con estudiantes `equipo.NN`, con la misma contraseña de las cuentas demo.

```powershell
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoUserSeeder
php artisan db:seed --class=DemoPracticeSeeder
php artisan db:seed --class=DemoEquiposSeeder
```

`migrate:fresh` borra **todos** los datos locales, incluidas las cuentas registradas a mano. En la versión oficial no se usa ninguno de estos seeders: el primer administrador se crea con `php artisan sgp:admin` (sección 18).

## 13. Ejecutar la aplicación

### 13.1. Iniciar

Compilar los recursos del frontend. Hay que hacerlo la primera vez y cada vez que cambien los archivos de `resources/css` o `resources/js`, o las clases de Tailwind de una vista:

```powershell
npm.cmd run build
```

Iniciar el servidor:

```powershell
php artisan serve
```

Abrir en el navegador la dirección que muestra la terminal, normalmente:

http://127.0.0.1:8000

La terminal debe quedar abierta mientras se usa la aplicación. Para detener el servidor, presionar `Ctrl + C`.

Otros procesos, cada uno en su propia terminal y solo si se necesitan:

| Comando | Para qué |
|---|---|
| `npm.cmd run dev` | Desarrollo: recarga los estilos y el JavaScript al guardar |
| `php artisan schedule:work` | Ejecuta la tarea programada que envía cada hora el recordatorio del RTM final |

En un servidor, `schedule:work` se reemplaza por una tarea del sistema que ejecute `php artisan schedule:run` cada minuto.

### 13.2. Comprobar que quedó bien instalada

1. La pantalla de ingreso se ve con sus estilos.
2. Se puede ingresar con una cuenta de la sección 12.1 y aparece su panel.
3. Las pruebas automatizadas pasan: `php artisan test` (sección 20). No usan MySQL ni modifican los datos cargados.

### 13.3. Problemas frecuentes

| Mensaje | Causa y solución |
|---|---|
| `npm : No se puede cargar el archivo ... la ejecución de scripts está deshabilitada en este sistema` | PowerShell bloquea scripts. Usar `npm.cmd` en vez de `npm`. |
| `could not find driver` | Falta la extensión `pdo_mysql`. Habilitarla en `php.ini` (sección 5.3) y abrir una terminal nueva. |
| `SQLSTATE[HY000] [1045] Access denied for user 'sgp_user'` | La contraseña de `DB_PASSWORD` no es la del usuario de MySQL (sección 10). |
| `SQLSTATE[HY000] [1044] Access denied ... to database` | La base de `DB_DATABASE` no existe o el usuario no tiene permisos en ella. Ejecutar el SQL de la sección 10. |
| `SQLSTATE[HY000] [2002]` | MySQL está detenido o usa otro puerto. Iniciar su servicio en Windows y revisar `DB_PORT`. |
| `No application encryption key has been specified` | Falta la clave de la aplicación. Ejecutar `php artisan key:generate`. |
| `Vite manifest not found` | Faltan los recursos compilados. Ejecutar `npm.cmd run build`. |
| Un cambio en `.env` no se aplica | Ejecutar `php artisan optimize:clear` y reiniciar `php artisan serve`. |
| Un PDF de más de 2 MB «no se pudo cargar» | Faltan los topes de subida en `php.ini` (sección 6). |
| «En este momento no hay un periodo con inscripción de prácticas abierta» | Volver a cargar los datos de prueba (sección 12.1) o crear un periodo en «Periodos». |
| El puerto 8000 está ocupado | Iniciar en otro: `php artisan serve --port=8001`. |

## 14. Perfiles de usuario

### 14.1. Estudiante

Funcionalidades implementadas:

- Registro mediante dominio institucional estudiantil autorizado, con nombres, apellido paterno y apellido materno (opcional) por separado.
- "Mi perfil": datos personales solo de lectura, la ficha de estudiante (carrera, RUT y año de ingreso, solo de lectura), **sus datos de contacto (teléfono y domicilio), que corrige él mismo**, y cambio de contraseña (temporal, mientras el ingreso sea local). La carrera, el RUT y el año de ingreso los corrige coordinación (sección 14.6).
- Completar perfil (RUT, carrera, teléfono, domicilio) antes de usar el panel.
- La carrera decide qué directores y coordinadores ven las solicitudes del estudiante, así que se le advierte en tres lugares:
  - al completar el perfil, bajo el campo de carrera, y en una ventana que pide confirmarla antes de guardar ("¿Esta es tu carrera?"). Si después cambia la carrera, se vuelve a preguntar;
  - en "Mi perfil", destacada sobre los demás datos;
  - en "Datos del estudiante" del formulario de inscripción ("Revisa tu carrera antes de enviar").
- Inicio y cierre de sesión.
- Selección de modalidad e inscripción de práctica durante la ventana de inscripción del periodo (en la demostración se puede abrir en cualquier fecha: sección 9.2).
- Formulario según la modalidad, con los datos personales tomados del perfil.
- Carga de los documentos PDF que exige cada modalidad.
- Pregunta de título intermedio para las carreras que lo otorgan.
- Consulta de solicitudes propias, su estado e historial.
- Consulta de las correcciones pedidas y del motivo de un rechazo ("Observaciones de la revisión"), descarga de los archivos que adjuntó el revisor, y aviso de cada cambio de estado en su panel ("Tienes 1 aviso nuevo") y por correo.
- Respuesta a las correcciones ("Responder a las correcciones", sección 16.1): sube los documentos corregidos, que reemplazan a los anteriores, y escribe un comentario. La solicitud vuelve sola a "En revisión".
- Descarga de documentación propia y del comprobante de inscripción, para imprimir o guardar como PDF.
- Carta de presentación con la constancia del seguro escolar, cuando se aprueba una práctica convencional (sección 14.9).
- "Mi equipo": con la Clínica Tecnológica aprobada, crea un equipo o se une a uno con cupo (sección 14.7).
- Descarga de las plantillas oficiales, como la ficha de inscripción y el RTM (sección 14.8).

### 14.2. Funcionarios: dirección de carrera y coordinación académica

Director y coordinador comparten el "Panel de gestión" (`/dashboard/funcionarios`). Cada tarjeta y cada pantalla aparece según los **permisos** de sus roles (sección 14.4). De inicio tienen los mismos, salvo registrar funcionarios, que es solo de Dirección.

Funcionalidades implementadas:

- Listado de las solicitudes de las carreras a su cargo (`responsables_carrera`).
- Un buscador por N.º de solicitud (por ejemplo `2026-T3-00004`, o solo `4`), RUT (con o sin puntos) o nombre del estudiante.
- Filtros por modalidad y estado, que se aplican apenas se elige una opción.
- Consulta del detalle, los documentos y el historial de estados (ordenable por fecha, ascendente o descendente).
- Descarga de archivos PDF.
- Cambio de estado desde el recuadro "Estado" de la solicitud (sección 16.1).
- "Respuestas de estudiantes por revisar" en el panel de gestión, y la marca "Respondida por el estudiante" en la lista (sección 16.1).
- Pantalla **Estudiantes** (`/estudiantes`), con la casilla `estudiantes.editar` (de inicio, Dirección y Coordinación; sección 14.6). Desde la solicitud, "Corregir datos o carrera →" lleva a la ficha del estudiante.
- Pantalla **Funcionarios** (`/funcionarios`), con la casilla `funcionarios.gestionar` (de inicio, solo Dirección; sección 14.5).
- Pantalla **Equipos** (`/equipos`), con la casilla `equipos.gestionar`: equipos de la Clínica, secciones, informe y lista del Taller (sección 14.7).
- Pantallas **Plantillas** (`/plantillas`) y **Periodos** (`/periodos`), con las casillas `plantillas.gestionar` y `periodos.gestionar` (sección 14.8).

### 14.3. Administración del sistema

Rol de soporte. Tiene **todos** los permisos, fijos en el código (`Usuario::tienePermiso`), así que nunca pierde el acceso por desmarcar una casilla. No tiene carreras a cargo y ve las solicitudes de todas. No entra al panel del estudiante, porque no tiene ficha ni solicitudes propias.

Además tiene funciones que no son casillas, sino fijas en el código (gate `administrar-sistema`), para que nadie pueda darse más acceso a sí mismo. Aparecen en el menú, bajo "Administración":

- **Roles y permisos** (`/roles`, sección 14.4).
- **Configuración institucional** (`/configuracion`, sección 14.9).
- **Desactivar y reactivar cuentas**, desde las pantallas Funcionarios (sección 14.5) y Estudiantes (sección 14.6).

En la pantalla Funcionarios ve a todos (también las cuentas desactivadas), asigna cualquier carrera y puede dar el rol de administrador a otra persona. Así se puede tener más de un administrador, o cambiar a la persona de soporte, sin correr `sgp:admin`. Siempre debe quedar al menos un administrador activo.

### 14.4. Roles y permisos

- El código pregunta por **permisos** ("¿puede ver solicitudes?"), no por nombres de rol.
- Los permisos se marcan al **rol**, no a la persona (tabla `permiso_rol`). Todas las personas con ese rol los reciben. Una persona puede tener más de un rol (tabla `rol_usuario`).
- Dar o quitar un acceso es marcar o desmarcar una casilla, sin tocar el código, en la pantalla **Roles y permisos** (solo el administrador): una tabla con los permisos en las filas y los roles en las columnas. Al presionar "Guardar cambios", el cambio rige de inmediato para todas las personas con ese rol, y la pantalla resume qué se agregó o se quitó a cada rol. Cada cambio queda en `bitacora_auditoria` con las casillas de antes y de después.
- Una casilla que solo sirve junto con otra (`Permiso::REQUIERE`: revisar y resolver necesitan "ver") se marca sola al marcar la que la necesita, y el servidor rechaza un rol que no la tenga.
- La columna del administrador aparece marcada y bloqueada (tiene todo, fijo). El rol estudiante no aparece: no tiene casillas.
- El administrador puede **crear roles** para otros cargos (por ejemplo, "Secretaría académica"): el nombre se muestra tal cual y el código interno se arma solo (`secretaria_academica`). El rol nace sin casillas. Puede **eliminar** un rol creado mientras nadie lo tenga; los cuatro roles del sistema (`Rol::DEL_SISTEMA`) no se eliminan.
- El catálogo de permisos está en `App\Models\Permiso::CATALOGO`. Cada permiso es también un Gate con el mismo nombre (`can:solicitudes.ver`, `@can('solicitudes.ver')`).
- `PermisoSeeder` marca las casillas por defecto **solo** cuando crea un permiso. Si se vuelve a ejecutar, no vuelve a marcar lo que alguien desmarcó a propósito.

| Permiso | Descripción | Por defecto |
|---|---|---|
| `solicitudes.ver` | Ver las solicitudes de las carreras a cargo, con sus documentos e historial | Director, coordinador |
| `solicitudes.revisar` | Tomar solicitudes en revisión y pedir correcciones al estudiante | Director, coordinador |
| `solicitudes.resolver` | Aprobar o rechazar solicitudes | Director, coordinador |
| `funcionarios.gestionar` | Registrar funcionarios en las carreras a cargo y asignarles roles y carreras | Director |
| `estudiantes.editar` | Corregir los datos de los estudiantes de las carreras a cargo y cambiarlos de carrera | Director, coordinador |
| `plantillas.gestionar` | Subir, reemplazar o quitar las plantillas que descargan los estudiantes | Director, coordinador |
| `periodos.gestionar` | Crear periodos y cambiar sus fechas de inscripción y del trimestre | Director, coordinador |
| `equipos.gestionar` | Gestionar el Taller de Integración de las carreras a cargo: equipos, secciones, informe y lista | Director, coordinador |

`solicitudes.revisar` y `solicitudes.resolver` se usan desde la pantalla de la solicitud, así que solo sirven junto con `solicitudes.ver`. Van separados porque el cliente aún no define quién aprueba al final: la HU-04 dice director y coordinador; la descripción del proceso, solo el director. Si es solo el director, basta con desmarcar `solicitudes.resolver` al rol coordinador.

Ser estudiante no es un permiso, sino una identidad (tiene ficha y solicitudes propias). Por eso el panel del estudiante se protege por rol.

**Al agregar un permiso nuevo** (como `funcionarios.gestionar` o `estudiantes.editar`), en una base que ya existe basta con:

```bash
php artisan db:seed --class=PermisoSeeder
```

Crea el permiso y marca sus casillas por defecto, sin tocar las que ya existían ni los datos.

### 14.5. Funcionarios

Pantalla `/funcionarios`, para quien tenga la casilla `funcionarios.gestionar` y para el administrador. Qué ve y cambia cada uno lo decide `App\Support\AlcanceFuncionarios`.

| | Administrador | Con la casilla (de inicio, Dirección) |
|---|---|---|
| Ve | A todos los funcionarios, con filtro de cuentas activas, desactivadas o todas | A los funcionarios activos de sus carreras, sin los administradores |
| Asigna carreras | Cualquier carrera activa | Solo las suyas |
| Asigna roles | Cualquiera, incluido el de administrador | Solo roles cuyos permisos él también tiene, y solo a quien no esté a cargo de carreras ajenas |
| Edita a | Cualquiera, menos a sí mismo | A quien no tenga permisos que él no tiene, menos a sí mismo |
| Desactiva y reactiva | Sí | No |

- **Registrar:** correo institucional `@ipss.cl` (un correo `@estudiante.ipss.cl` no puede ser funcionario), nombres, apellidos, al menos un rol y al menos una carrera (el administrador no necesita carreras: ve todas). Con `INGRESO_LOCAL=true`, quien lo registra escribe una contraseña inicial; con `false` no hay contraseña y la persona entra con Microsoft (la cuenta se vincula por el correo).
- **Editar:** roles y carreras. Lo que quien edita no puede asignar se conserva: por ejemplo, si un director edita a alguien que también está a cargo de otra carrera, esa carrera no se toca. Si le quita todas sus carreras, la persona deja de aparecer en su lista.
- **Roles de quien también está en carreras ajenas:** los roles valen para todas las carreras de la persona (no hay roles por carrera). Si la persona también está a cargo de una carrera que no es de quien edita, este no le cambia los roles, porque el cambio también valdría allí: la pantalla lo explica y pide recurrir a Administración. Sí le cambia sus propias carreras. El administrador no tiene esta restricción.
- **Nombre y contraseña inicial:** se pueden corregir solo mientras la cuenta nunca se haya usado (`usuarios.ultimo_acceso` vacío; se anota en cada ingreso). Después, el nombre viene de la cuenta institucional.
- **Nadie cambia sus propios roles ni carreras**, para que nadie se dé más acceso ni se lo quite por error.
- **Desactivar** (solo el administrador): la persona no puede ingresar (se le cierra la sesión abierta) ni recibe correos, pero conserva sus roles y carreras. Al reactivarla, vuelve como estaba. Siempre debe quedar al menos un administrador activo: el último no se puede desactivar ni perder el rol.
- Cada registro, cambio, desactivación y reactivación queda en `bitacora_auditoria`, con el antes y el después.
- `responsables_carrera.cargo` guarda los códigos de los roles de la persona. Hoy no decide permisos: los permisos vienen de los roles.

Las cuentas que ya existían antes de anotar el último ingreso aparecen como "aún no ha ingresado" hasta que vuelvan a entrar.

### 14.6. Estudiantes

Pantalla `/estudiantes`, para quien tenga la casilla `estudiantes.editar` y para el administrador. Qué estudiantes ve cada uno lo decide `App\Support\AlcanceEstudiantes`.

| | Administrador | Con la casilla (de inicio, Dirección y Coordinación) |
|---|---|---|
| Ve | A todos los estudiantes, también los que aún no completan su perfil, con filtro de cuentas activas, desactivadas o todas | A los estudiantes activos de sus carreras (los mismos cuyas solicitudes ve) |
| Corrige | RUT, carrera, año de ingreso, teléfono y domicilio | Lo mismo |
| Cambia de carrera | A cualquier carrera activa | A cualquier carrera activa, también una que no tiene a cargo |
| Desactiva y reactiva | Sí | No |

- **Buscar:** por nombre, correo o RUT (con o sin puntos y guion), y filtrar por carrera.
- **Cambiar de carrera:** las solicitudes no guardan la carrera; se ven por la carrera del estudiante. Por eso, al cambiarla, **sus solicitudes, también las que están en curso, pasan a la nueva carrera**. Antes de guardar, una ventana lo explica y pide confirmarlo (sin JavaScript, lo pide el servidor). Si la nueva carrera no está a cargo de quien lo cambia, este deja de verlo a él y a sus solicitudes. Una carrera que ya no está activa se puede conservar, pero no elegir.
- **Estudiante en una carrera equivocada:** la coordinación de su carrera real no lo ve en su lista. Lo cambia la dirección o coordinación de la carrera equivocada, o Administración. La pantalla lo indica.
- El RUT se valida (dígito verificador) y no puede repetirse. El nombre y el correo no se corrigen aquí: vienen de la cuenta institucional.
- **El propio estudiante** corrige su teléfono y su domicilio en "Mi perfil".
- Cada corrección, del estudiante o de un funcionario, queda en `bitacora_auditoria` (`editar_estudiante`) con el antes y el después de lo que cambió.
- Las reglas de los datos (`App\Support\DatosEstudiante`) son las mismas al completar el perfil, en "Mi perfil" y en esta pantalla.

### 14.7. Taller de Integración: equipos, secciones y lista

Pantalla `/equipos`, para quien tenga la casilla `equipos.gestionar` (de sus carreras) y para el administrador. Las reglas están en `App\Actions\ConformarEquipos`, `AsignarSeccionTaller` e `InscribirDeOficio`.

- **Quién trabaja en equipo:** solo la Clínica Tecnológica aprobada, en equipos de 2 a 3 integrantes de la misma carrera y periodo. Las otras modalidades cursan el Taller en forma individual.
- **El estudiante**, en "Mi equipo", crea un equipo (el sistema lo nombra "Grupo N"), se une a uno con cupo o sale de él, hasta el cierre de la inscripción y mientras no esté confirmado.
- **Coordinación o Dirección** mueven integrantes, confirman o reabren equipos y asignan las secciones. Cerrada la inscripción, "Repartir automáticamente" ubica de una vez a quienes quedaron sin equipo.
- **Excepción:** un cuarto integrante, solo cuando un estudiante quedaría solo y ningún equipo tiene cupo. La autoriza quien gestiona los equipos.
- **Informe del Taller:** quién está en qué sección y equipo, en pantalla y en planilla.
- **Lista del Taller (inscripción de oficio):** se sube un `.csv` de hasta 500 filas y quien no tiene solicitud queda inscrito en la Clínica. Si no tiene cuenta, se le crea una básica.
- Terminado el periodo, los equipos ya no cambian. Cada cambio queda en `bitacora_auditoria`.

### 14.8. Plantillas y periodos

**Plantillas** (`/plantillas`, casilla `plantillas.gestionar`): los archivos que descargan los estudiantes, en Word, Excel o PDF, de hasta 10 MB.

- La ficha de inscripción y el RTM aparecen siempre. Con "Agregar otra plantilla" se suma una para otro documento.
- Un documento nuevo se pide en las modalidades que se marquen, sin tocar el código. Si se quita su plantilla, deja de pedirse. Las solicitudes ya enviadas conservan lo que subieron.

**Periodos** (`/periodos`, casilla `periodos.gestionar`): los trimestres, comunes a todas las carreras. Cada uno tiene sus fechas de inscripción y las del trimestre.

- La inscripción cierra antes de que empiece el trimestre, y dos periodos no se cruzan.
- Las fechas que ya pasaron no se cambian. Solo el administrador puede corregirlas, y también eliminar un periodo que nadie use.

### 14.9. Configuración institucional y carta de presentación

**Configuración institucional** (`/configuracion`, solo el administrador): nombre, RUT, ciudad, logo, timbre, una o dos firmas, los textos de la carta y los datos de EVA. Las imágenes se aceptan en PNG o JPG, de hasta 2 MB.

**Carta de presentación** (`App\Actions\EmitirCartaPresentacion`):

- Se emite al aprobar una práctica convencional, con un número correlativo por año y la constancia del seguro escolar.
- Va en la misma transacción que la aprobación: si algo falla, no queda ni la aprobación ni la carta.
- Se guarda como una página completa. Aunque después cambie la configuración, las cartas ya emitidas quedan igual.
- La ven el estudiante y los funcionarios a cargo, y se imprime o se guarda como PDF desde el navegador. La plataforma no la envía a nadie (sección 24).

## 15. Modalidades de práctica profesional

Las modalidades y sus documentos siguen el formulario institucional "Inscripción Proceso de Título":

| Modalidad | Documentos (PDF) | Otros datos |
|---|---|---|
| Clínica Tecnológica (Taller de Integración) | Ficha de inscripción (sin firma del empleador) | Usa las fechas del periodo |
| Taller de Integración + Práctica Convencional | Ficha firmada por el empleador | Empresa, supervisor y práctica (360 h) |
| Taller de Integración + Convalidación Experiencia Profesional | Ficha · certificado de antigüedad **o** de cotizaciones · RTM firmado por el empleador | Empresa, jefatura y práctica; contrato indefinido |
| Taller de Integración + Convalidación por Emprendimiento | Ficha · inicio de actividades SII · boletas/facturas **o** contrato · RTM firmado por el cliente | Empresa opcional, sin supervisor |

Los requisitos de cada modalidad (documentos, alternativas e instrucciones) están en la tabla `modalidad_tipo_documento` y se cargan con `TipoDocumentoSeeder`.

## 16. Estados de las solicitudes

- Recepcionado (estado inicial al enviar).
- En revisión.
- Pendiente de estudiante (código `requiere_correccion`: se le pidieron correcciones y avanzar depende del estudiante).
- Aprobada (final).
- Rechazada (final).

El estado actual no es una columna de la solicitud: es el último registro de `historial_estados`.

### 16.1. Revisión: recuadro "Estado"

En la esquina superior derecha de la solicitud, quien tenga los permisos ve el recuadro "Estado" con un botón desplegable:

```text
Recepcionado ──"En revisión"──────────> En revisión
En revisión ─────────────"Solicitar corrección"──> Pendiente de estudiante
            ├────────────"Aprobar"───────────────> Aprobada
            └────────────"Rechazar"──────────────> Rechazada
Pendiente de estudiante ──"Rechazar"─────────────> Rechazada
Pendiente de estudiante ──(el estudiante responde)──> En revisión (solo, sin que nadie lo elija)
```

Recepcionado es el estado con que llega toda solicitud enviada.

- Abrir una solicitud no cambia su estado: hay que elegirlo en el botón.
- **Solicitar corrección** abre una ventana con un comentario obligatorio en un editor con formato (negrita, cursiva, subrayado, tachado, tamaño, color y listas). Al enviarlo aparece "Enviado con éxito".
- En esa ventana se pueden **adjuntar archivos** de evidencia, opcionales: hasta 5, en PDF, JPG o PNG, de máximo 10 MB cada uno. Se eligen de a uno o varios a la vez y se puede quitar cualquiera antes de enviar; el tipo, el tamaño y la cantidad se revisan al elegirlos y de nuevo en el servidor. Se guardan en el disco privado (`storage/app/private/observaciones/{solicitud}`) y en la tabla `adjuntos_observacion`; el revisor y el estudiante los descargan desde "Observaciones de la revisión". Si el envío vuelve con un error, hay que adjuntarlos de nuevo (el navegador no los conserva).
- **Aprobar** pide confirmación ("¿Confirmas la aprobación de esta solicitud?") y luego muestra "Aprobación exitosa".
- **Rechazar** pide el motivo, obligatorio, en el mismo editor, y también permite adjuntar archivos (mismas reglas; cada ventana tiene su propio campo, `adjuntos` y `adjuntos_rechazo`, para que un error vuelva a abrir la ventana correcta). También se puede rechazar mientras la solicitud está "Pendiente de estudiante", para cerrarla si el estudiante nunca responde (si quedara abierta, le impediría inscribir otra).
- Cada cambio queda en el historial (quién y cuándo) y en `bitacora_auditoria`. Las correcciones y el motivo del rechazo quedan en `observaciones` y se muestran al estudiante y al revisor en "Observaciones de la revisión".
- Si dos revisores actúan a la vez sobre la misma solicitud, el segundo recibe un aviso de que el estado cambió y no se aplica nada.
- El editor está hecho con Alpine (incluido en Livewire), sin librerías externas. El HTML que envía se arma de nuevo en el servidor solo con el formato permitido (`App\Support\TextoEnriquecido`, con `DOMDocument` de PHP): se descartan scripts, enlaces, imágenes y estilos.

**Avisos al estudiante (RF_12).** En cada cambio de estado que hace un revisor (tomarla en revisión, pedir corrección, aprobar o rechazar), al estudiante le llega un aviso por dos vías (`App\Support\AvisoSolicitud`). El aviso dice "Tu solicitud N.º … ha cambiado de estado: En revisión" (o "Aprobada", "Rechazada"); el de la corrección, "Tienes un mensaje de observación sobre tu solicitud N.º …". El mensaje del revisor (el texto con formato y los archivos) se lee en la plataforma, en "Observaciones de la revisión":

- **En la plataforma:** su panel muestra "Tienes 1 aviso nuevo" con el último cambio de estado de cada solicitud (si cambió dos veces antes de que entrara, solo el último) y un enlace directo a la solicitud, o a sus observaciones si trae un mensaje del revisor. El aviso desaparece cuando abre esa solicitud (`notificaciones.leida_en`).
- **Por correo** (`App\Notifications\SolicitudRevisada`): el mismo aviso, con un botón "Ver el mensaje" ("Ver mi solicitud" si quedó en revisión o aprobada). El correo no copia el comentario ni lleva los archivos; dice cuántos archivos hay.

Cada aviso queda dos veces en la tabla `notificaciones`: canal `plataforma` y canal `correo`, este con su resultado (`enviado` o `error`). Si el correo falla, el cambio de estado igual queda guardado, la ventana lo informa y el aviso de la plataforma queda. Con `MAIL_MAILER=log` (local) los correos no salen: quedan al final de `storage/logs/laravel.log`.

**Respuesta del estudiante** (`App\Actions\ResponderCorreccion`). Mientras la solicitud está "Pendiente de estudiante", su pantalla muestra "Responder a las correcciones" (en "Mis solicitudes", la acción es "Responder correcciones →"):

- Un campo por cada documento de la modalidad, con el archivo actual. Sube solo los que corrige, con las mismas reglas que en la inscripción (PDF, máximo 10 MB; `App\Support\ReglasDocumento`). También puede agregar un documento alternativo que no había subido (por ejemplo, el certificado de cotizaciones en vez del de antigüedad).
- Un comentario opcional en el mismo editor con formato, para la información que se le pidió.
- Algo tiene que enviar: al menos un documento o un comentario.
- Los datos del formulario (empresa, supervisor, fechas) no se cambian al responder.

Al enviarla:

- Cada documento nuevo reemplaza al anterior del mismo tipo (`documentos.documento_anterior_id`). El anterior se conserva en el disco y en la base de datos, pero ya no se muestra: revisor y estudiante ven solo el vigente, marcado "Corregido" con su fecha.
- La solicitud vuelve sola a "En revisión" (el historial la registra a nombre del estudiante, con qué documentos reemplazó) y el revisor tiene otra vez las tres opciones: solicitar corrección, aprobar y rechazar.
- El comentario queda en "Observaciones de la revisión" como "Respuesta del estudiante" (`observaciones`, tipo `respuesta_estudiante`) y las correcciones respondidas quedan marcadas "Respondida".
- **Correo solo a quien pidió la corrección** (`App\Notifications\CorreccionRespondida`), para no llenar de correos a quienes tienen muchas solicitudes. No copia el comentario: dice qué documentos reemplazó y si dejó un comentario, con un botón "Ver la respuesta". No se envía si esa persona ya no puede ver la solicitud (cuenta desactivada o sin la carrera a cargo). Queda en `notificaciones` solo con el canal `correo`.
- **En el panel de gestión**, todos los funcionarios a cargo de la carrera ven "Respuestas de estudiantes por revisar" (las que llevan más tiempo esperando, primero; hasta 10) y, en la lista de solicitudes, la marca "Respondida por el estudiante". Salen de ahí cuando alguien pide otra corrección, aprueba o rechaza.
- Si el revisor rechaza la solicitud al mismo tiempo, solo se aplica lo primero que llegue; al estudiante se le avisa que su solicitud ya no espera correcciones.

## 17. Reglas de negocio implementadas

- Acceso a funcionalidades según los permisos de los roles asignados (sección 14.4).
- Una cuenta desactivada (`usuarios.activo = false`) no puede ingresar, aunque la contraseña sea correcta. Si tenía la sesión abierta, sale en su siguiente clic. Los usuarios no se borran: se desactivan.
- Registro de estudiantes mediante el dominio autorizado y perfil obligatorio.
- La solicitud se asocia al periodo cuya ventana de inscripción incluye la fecha de envío.
- Validación de campos y documentos obligatorios según la modalidad.
- Solo documentos PDF, de hasta 10 MB.
- Validación de RUT (dígito verificador) de empresa y supervisor.
- Las fechas de práctica son obligatorias (también con contrato indefinido), salvo en clínica. El horario de trabajo ya no se pide, y la migración `2026_12_25_100001_quitar_horario_de_solicitudes` quitó la columna `solicitudes.horario`.
- **Requisito de horas (HU-01):** en las modalidades con horas requeridas (convencional y las dos convalidaciones: 360), el formulario lo destaca con un aviso amarillo y, antes de enviar, el estudiante marca "Declaro conocer que debo cumplir 360 horas de práctica". Sin marcarla, la solicitud no se envía; por eso la declaración no se guarda aparte: toda solicitud con horas la aceptó. La clínica no tiene horas ni declaración.
- **Comprobante de inscripción (HU-01):** al enviar, el mensaje de confirmación y la solicitud ("Comprobante de inscripción →") llevan a una página para imprimir o guardar como PDF desde el navegador (`practices/comprobante`, sin librería de PDF). Trae folio, fecha y hora de recepción, periodo, modalidad, estado actual, datos del estudiante y de la práctica, el requisito de horas con la declaración y los documentos recibidos, y aclara que acredita la recepción, no la aprobación. Al imprimir no salen los botones. Solo lo ve el estudiante dueño de la solicitud.
- De la empresa solo se pide RUT y razón social; del supervisor, RUT, nombre, teléfono y correo. El resto del detalle (giro, dirección, cargo, área) viene en la ficha de inscripción en PDF.
- Autocompletado por RUT: si la empresa (o el supervisor, dentro de esa empresa) ya está registrada, el formulario carga sus datos apenas el estudiante termina de escribir un RUT válido, sin salir del campo. Si no, el estudiante la registra al enviar.
- El estudiante puede corregir los datos de una empresa o supervisor registrado, salvo el RUT. Cada cambio queda en `bitacora_auditoria` con el valor anterior y el nuevo, porque las solicitudes antiguas pasan a mostrar los datos actualizados.
- Usar una empresa o un supervisor inactivo lo reactiva (también queda en la bitácora). Si un supervisor se cambia de empresa, se registra en la nueva y el registro anterior se conserva.
- Folio de solicitud con formato `AAAA-Tn-00000`.
- Bloqueo de nuevas inscripciones cuando existe una solicitud en proceso (en cualquier periodo) o aprobada en el mismo periodo. El aviso indica cuál es la solicitud y qué hacer; si quedó abierta una de otro periodo, pide contactar a coordinación para cerrarla.
- Una solicitud rechazada no bloquea: el estudiante puede inscribir otra mientras la inscripción esté abierta.
- Una solicitud aprobada para el **título final** bloquea nuevas inscripciones para siempre, de cualquier periodo. En las carreras sin título intermedio, su único título es el final. Así, un estudiante que terminó y conserva su correo no puede inscribir una solicitud "fantasma" otro año.
- Una solicitud aprobada para el **título intermedio** permite inscribir otra en un periodo siguiente, pero solo para el título final (el formulario deja marcado "No" y el servidor lo exige).
- En la Clínica Tecnológica no se guardan cargo ni funciones, aunque lleguen en el envío, y la pantalla de la solicitud no los muestra.
- Acceso del estudiante exclusivamente a sus propias solicitudes; del director y el coordinador, a las de sus carreras; del administrador, a todas.
- Verificación de pertenencia de los documentos y de los adjuntos de las observaciones a cada solicitud.
- El estudiante solo responde mientras su solicitud está "Pendiente de estudiante"; cada documento corregido reemplaza al anterior y se revisa solo la versión vigente.

## 18. Seguridad

El sistema incorpora los siguientes mecanismos:

- Contraseñas almacenadas mediante hashing.
- Protección CSRF.
- Autenticación de usuarios.
- Autorización mediante permisos asignados a roles (`permiso_rol`), middleware y Gates.
- Bloqueo de cuentas desactivadas en el ingreso y en cada petición (middleware `CuentaActiva`).
- **La sesión se cierra tras 30 minutos sin actividad** (RNF_02):
  - **30 minutos es el máximo, diga lo que diga el `.env`** (`config/session.php`). Un `.env` antiguo con `SESSION_LIFETIME=120` queda en 30; el `.env` solo puede acortarla (por ejemplo, `SESSION_LIFETIME=2` para probar el aviso). Vacío o `0` también es 30. No hay "Recordarme", así que no hay forma de saltarse la expiración.
  - **Mientras la persona escribe, hace clic o se desplaza** en una página abierta, la sesión se mantiene viva: el navegador avisa al servidor como mucho una vez por minuto (ruta `session.keep-alive`). Así no se pierde un formulario largo, como la inscripción con sus PDF. Las respuestas de Livewire también cuentan, y la actividad en una pestaña mantiene abiertas las demás.
  - **Sin actividad, 2 minutos antes** aparece la ventana "¿Sigues ahí?" con la cuenta regresiva y el botón "Seguir conectado" (`resources/views/partials/sesion-activa.blade.php`, solo Alpine).
  - **Al cerrarse**, la persona llega al inicio de sesión con el aviso "Tu sesión se cerró tras 30 minutos sin actividad", en vez de la página "Page Expired" (formularios: `bootstrap/app.php`) o del aviso en inglés de Livewire (`resources/views/partials/sesion-expirada.blade.php`).
- "¿Olvidaste tu contraseña?" muestra el mismo mensaje exista o no el correo, para no revelar qué cuentas están registradas.
- Validaciones del lado del servidor.
- Restricción de acceso a rutas protegidas.
- Almacenamiento documental mediante el disco local de Laravel.
- Verificación de propiedad de las solicitudes estudiantiles.
- Descarga de documentos mediante rutas autorizadas.
- Verificación de existencia de archivos.
- Alcance del director y del coordinador limitado a las carreras a su cargo, también para cambiar estados.
- Cambios de estado solo desde el estado que corresponde, con el permiso de la casilla y bloqueando la solicitud mientras se guarda.
- Texto con formato saneado en el servidor (lista de etiquetas permitidas), al guardar y al mostrar.
- Integridad de los documentos mediante hash SHA-256.
- Consultas con parámetros (Eloquent), para evitar la inyección SQL, y salida escapada en las vistas (Blade), para evitar XSS.
- Límite de 5 intentos fallidos de ingreso.
- Credenciales solo en variables de entorno (`.env`), fuera del repositorio.

**Acceso a la base de datos.** La configuración actual es para un entorno local de pruebas, donde MySQL puede escuchar en todas las interfaces de red. En QA y producción, solo la aplicación debe poder conectarse a la base: se limita con `bind-address` en la configuración de MySQL y con el firewall del servidor.

Los documentos se almacenan con nombres internos únicos y se descargan utilizando el nombre original registrado.

La autenticación actual corresponde a una implementación local. La utilización de un dominio institucional no constituye una verificación de identidad mediante Microsoft 365.

### Paso a Microsoft 365 (Entra ID)

El ingreso con correo y contraseña es temporal: sirve para mostrar el sistema en local. En la versión oficial se ingresará con la cuenta institucional de Microsoft.

Lo que ya está preparado:

- `usuarios.microsoft_id` (único, admite NULL) guardará el identificador de la cuenta de Entra ID.
- `usuarios.password` admite NULL: los usuarios que entren con Microsoft no tendrán contraseña.
- En "Mi perfil" los datos personales (nombre, apellidos y correo) son solo de lectura, porque vendrán de la cuenta institucional.
- "Cambiar contraseña" aparece solo si el usuario tiene contraseña (`Usuario::tieneContrasenaLocal()`). Con Microsoft se oculta sola.
- El interruptor `INGRESO_LOCAL` (sección 9.1) apaga de una vez el registro, el ingreso con contraseña, la recuperación y el cambio de contraseña. No hay que borrar código.
- El login ya bloquea las cuentas desactivadas (`activo = false`), y el middleware `CuentaActiva` cierra la sesión que tuvieran abierta. Ambos sirven igual con Microsoft.
- La inscripción, el seguimiento y el panel de gestión dependen del usuario autenticado, no de la forma de ingreso. No hay que cambiarlos.

Lo que falta hacer ese día:

1. Que TI del IPSS registre la aplicación en Entra ID. Después, instalar Laravel Socialite y su proveedor de Microsoft (`composer require laravel/socialite socialiteproviders/microsoft`; aprobado el 09-12-2026 para el lanzamiento oficial, única excepción a no agregar paquetes) y registrar el proveedor en `AppServiceProvider`. Socialite hace la ida y la vuelta con Microsoft; la plataforma decide qué hacer con la persona (puntos 2 a 4). El detalle está en el informe de avance, pestaña «Paso a Microsoft 365».
2. Crear las rutas de ingreso y de retorno (callback). Buscar al usuario por `microsoft_id`; si no existe, crearlo. Mantener el bloqueo de usuarios con `activo = false`.
   - Vincular por correo solo las cuentas creadas por la institución que nunca se han usado: `microsoft_id` y `password` en NULL, como las de coordinación y dirección cargadas antes del lanzamiento y las cuentas básicas de estudiantes que crea la lista del Taller de Integración (inscripción de oficio, HU-05).
   - Con `INGRESO_LOCAL=false`, el aviso de inscripción de oficio ya no ofrece «Crear mi contraseña»: le dice al estudiante que ingrese con su cuenta de Microsoft 365 (`App\Notifications\InscripcionDeOficio`).
   - Nunca vincular por correo una cuenta creada con el registro local. Ese registro no comprueba que la persona sea dueña del correo, así que alguien podría registrar el correo de otro estudiante y quedarse con su cuenta.
   - La versión oficial parte con una base de datos limpia, sin los usuarios inventados de la demo.
3. En cada ingreso, actualizar nombre, apellidos y correo con los datos de la cuenta institucional. Entra ID entrega los nombres (`givenName`) y los apellidos (`surname`) en dos campos. Si `surname` trae los dos apellidos juntos, habrá que definir cómo separarlos en paterno y materno; los apellidos compuestos son un riesgo.
4. Roles: los correos `@estudiante.ipss.cl` reciben el rol `estudiante`, igual que en el registro actual. Un correo `@ipss.cl` sin cuenta no entra: a dirección y coordinación las registra Dirección o Administración en «Funcionarios» (sección 14.5), sin contraseña cuando `INGRESO_LOCAL=false`, y su cuenta se vincula en el primer ingreso (punto 2).
5. Primer administrador. TI ejecuta una vez, en el servidor:

   ```powershell
   php artisan sgp:admin correo.de.la.persona@ipss.cl
   ```

   - Si la cuenta no existe, pide nombres y apellidos y la crea sin contraseña. Se vincula con Microsoft por el correo en el primer ingreso (punto 2).
   - Si ya existe, le da el rol de administrador y la reactiva si estaba desactivada.
   - Es también la puerta de emergencia: si todos los administradores pierden el acceso, TI lo vuelve a ejecutar. Solo puede usarlo quien tiene acceso al servidor.
   - No acepta cuentas de estudiante. Queda anotado en `bitacora_auditoria` (sin usuario, con origen "consola").
   - Se recomiendan cuentas personales, idealmente dos (por ejemplo, la de quien da soporte), y no una cuenta compartida: así la bitácora muestra quién hizo qué.
   - Con `INGRESO_LOCAL=true` el comando pide además una contraseña. Con `--contrasena` la cambia en una cuenta que ya existe.
6. Poner `INGRESO_LOCAL=false` en el `.env` y ejecutar `php artisan optimize:clear` (sección 9.1).
7. La columna `usuarios.password` y la tabla `password_reset_tokens` pueden quedarse. Borrarlas es opcional.

### Correo con Microsoft 365 (Exchange Online)

En la instalación local ningún correo sale de la plataforma: quedan escritos en `storage/logs/laravel.log` (`MAIL_MAILER=log`). Todos pasan por el canal `mail` de Laravel: los avisos de `app/Notifications`, que heredan de `AvisoDeSolicitud`, y el de "¿Olvidaste tu contraseña?". Ninguno sabe qué servidor los envía, así que conectar el correo institucional no cambia los avisos.

**Por qué Microsoft Graph y no SMTP.** Microsoft está retirando el SMTP con usuario y contraseña (SMTP AUTH con autenticación básica) en Exchange Online. Ya no está disponible por defecto en los tenants creados después de diciembre de 2026. En los existentes se desactiva por defecto en un despliegue gradual desde fines de enero de 2027, aunque un administrador todavía puede reactivarlo. Microsoft anunciará la fecha del retiro definitivo en el segundo semestre de 2027 ([calendario de Microsoft](https://techcommunity.microsoft.com/blog/Exchange/updated-exchange-online-smtp-auth-basic-authentication-deprecation-timeline/4489835)). Por eso la plataforma envía con Microsoft Graph y autenticación moderna (OAuth 2.0): se identifica con los datos de su aplicación en Entra ID, sin la contraseña de ningún buzón.

Lo que ya está hecho (apagado):

- El transporte `App\Mail\Transport\MicrosoftGraphTransport`, registrado con `Mail::extend` en `AppServiceProvider`, y el servidor `microsoft-graph` en `config/mail.php`. Pide el permiso (token) a Entra ID, lo reutiliza desde la caché mientras dura (cerca de una hora) y envía cada correo con `sendMail` desde el buzón de `MAIL_FROM_ADDRESS`. Lleva el asunto, el texto con formato, los destinatarios (también en copia y copia oculta), la dirección de respuesta y los adjuntos. Microsoft guarda una copia en «Elementos enviados» del buzón. No usa paquetes nuevos, solo el cliente HTTP de Laravel.
- Si Microsoft rechaza el correo o no responde, el envío falla como con cualquier servidor: el cambio de estado queda guardado, el aviso queda con `estado_envio` en `error` y el motivo que da Microsoft (código, mensaje e identificador de la petición) queda en `storage/logs/laravel.log`.
- El comando `sgp:probar-correo` envía un correo de prueba con el servidor configurado y, si falla, muestra el motivo.
- Las pruebas (`tests/Feature/CorreoMicrosoftGraphTest.php`) simulan las respuestas de Microsoft: no se conectan a Microsoft.

Lo que hace TI del IPSS ese día:

1. Elegir el buzón que envía los avisos, por ejemplo un buzón compartido como `buzon.de.practicas@ipss.cl` (un buzón compartido no necesita licencia). Los destinatarios ven el nombre de ese buzón.
2. Registrar en Entra ID una aplicación para el correo (por ejemplo, «SGP-IPSS correo»), con un secreto de cliente, y anotar cuándo vence el secreto: si vence, no sale ningún correo. Se recomienda que sea distinta de la del ingreso, para poder revocarla sin afectar el ingreso. No se le agrega nada en «Permisos de API»: el permiso se da en Exchange (punto 3).
3. Darle permiso para enviar **solo desde ese buzón**, con RBAC para aplicaciones de Exchange Online, que reemplaza a las Application Access Policies ([documentación de Microsoft](https://learn.microsoft.com/exchange/permissions-exo/application-rbac)). En PowerShell, con el módulo ExchangeOnlineManagement:

   ```powershell
   Connect-ExchangeOnline
   New-ServicePrincipal -AppId <ID de aplicación> -ObjectId <ID de objeto> -DisplayName "SGP-IPSS correo"
   New-ManagementScope -Name "SGP-IPSS buzón de avisos" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'buzon.de.practicas@ipss.cl'"
   New-ManagementRoleAssignment -App <ID de aplicación> -Role "Application Mail.Send" -CustomResourceScope "SGP-IPSS buzón de avisos"
   Test-ServicePrincipalAuthorization -Identity <ID de aplicación> -Resource buzon.de.practicas@ipss.cl
   ```

   - Los dos ID se copian de «Aplicaciones empresariales», no de «Registros de aplicaciones», que muestra otro ID de objeto.
   - No dar el permiso `Mail.Send` de aplicación en Entra ID (consentimiento de administrador): vale para todos los buzones y se suma al de Exchange, así que la aplicación podría enviar como cualquier persona del IPSS.
   - El permiso puede tardar entre 30 minutos y 2 horas en aplicarse.
4. Poner en el `.env` del servidor los datos de la aplicación, que deben llegar por un canal seguro (nunca por correo ni en el repositorio), y ejecutar `php artisan optimize:clear`:

   ```env
   MAIL_MAILER=microsoft-graph
   MAIL_FROM_ADDRESS="buzon.de.practicas@ipss.cl"
   MAIL_MICROSOFT_TENANT_ID=<ID de directorio (inquilino)>
   MAIL_MICROSOFT_CLIENT_ID=<ID de aplicación (cliente)>
   MAIL_MICROSOFT_CLIENT_SECRET=<valor del secreto>
   ```

5. Probar con una cuenta propia:

   ```powershell
   php artisan sgp:probar-correo correo.de.la.persona@ipss.cl
   ```

   Si falla, el mensaje trae el código de Microsoft. Por ejemplo, `ErrorAccessDenied` si falta el permiso del punto 3 o todavía no se aplica, e `invalid_client` si el secreto está mal o venció.

Para apagarlo, basta volver a `MAIL_MAILER=log` y ejecutar `php artisan optimize:clear`. No hay que tocar el código.

El prototipo no debe utilizarse con información personal real ni desplegarse como sistema institucional de producción.

## 19. Rutas principales

| Ruta | Funcionalidad |
|---|---|
| /login | Inicio de sesión |
| /register | Registro de estudiantes (solo con `INGRESO_LOCAL=true`) |
| /forgot-password | Recuperar contraseña (solo con `INGRESO_LOCAL=true`) |
| /dashboard | Acceso al panel según rol |
| /dashboard/estudiante | Panel del estudiante |
| /dashboard/funcionarios | Panel de gestión (director, coordinador y administrador) |
| /practicas/nueva, /practicas/{modalidad} | Formulario de inscripción y su envío (POST) |
| /practicas/consulta/empresa, /practicas/consulta/supervisor | Autocompletado por RUT (JSON, máximo 30 consultas por minuto) |
| /mis-solicitudes, /mis-solicitudes/{id} | Seguimiento del estudiante: lista y detalle de sus solicitudes |
| /mis-solicitudes/{id}/comprobante | Comprobante de inscripción para imprimir o guardar como PDF (solo el estudiante dueño) |
| /mis-solicitudes/{id}/carta, /solicitudes/{id}/carta | Carta de presentación con el seguro escolar (estudiante dueño y revisor) |
| /mis-solicitudes/{id}/respuesta | Respuesta del estudiante a las correcciones (POST) |
| /mi-equipo | Equipo de la Clínica: ver, crear (POST), unirse (POST /mi-equipo/{grupo}/unirse) y salir (DELETE) |
| /solicitudes, /solicitudes/{id} | Revisión de solicitudes (permiso `solicitudes.ver`); `?buscar=` busca por N.º, RUT o nombre |
| /solicitudes/{id}/revision, /correccion, /aprobacion, /rechazo | Cambios de estado (POST; permisos `solicitudes.revisar` o `solicitudes.resolver`) |
| /solicitudes/{id}/adjuntos/{adjunto}, /mis-solicitudes/{id}/adjuntos/{adjunto} | Descarga de un archivo adjunto a una observación (revisor y estudiante) |
| /solicitudes/{id}/documentos/{documento}, /mis-solicitudes/{id}/documentos/{documento} | Descarga de un documento de la solicitud (revisor y estudiante) |
| /equipos | Equipos y secciones del Taller (casilla `equipos.gestionar`); el reparto automático es POST /equipos/repartir |
| /equipos/informe, /equipos/lista | Informe del Taller, también en planilla, y lista del Taller (inscripción de oficio) |
| /plantillas | Plantillas descargables (casilla `plantillas.gestionar`); /plantillas/{codigo}/descargar sirve a cualquier persona con sesión |
| /periodos, /periodos/nuevo, /periodos/{id}/editar | Periodos académicos (casilla `periodos.gestionar`) |
| /configuracion | Configuración institucional (solo el administrador) |
| /roles | Roles y permisos (solo el administrador): casillas (PUT /roles/permisos), crear (POST) y eliminar (DELETE /roles/{id}) roles |
| /funcionarios, /funcionarios/nuevo, /funcionarios/{id}/editar | Funcionarios (casilla `funcionarios.gestionar`): lista, registro y edición de roles y carreras |
| /estudiantes, /estudiantes/{id}/editar | Estudiantes (casilla `estudiantes.editar`): lista y corrección de datos y carrera (PUT /estudiantes/{id}) |
| /usuarios/{id}/desactivar, /usuarios/{id}/reactivar | Desactivar y reactivar una cuenta (PATCH, solo el administrador) |
| /sesion-expirada | Aviso de sesión cerrada por inactividad: lleva al inicio de sesión con el mensaje |
| /sesion/mantener | Mantiene viva la sesión mientras la persona trabaja en una página abierta (responde sin contenido) |
| /profile | Mi perfil: datos personales y, para el estudiante, su ficha con el aviso sobre la carrera y sus datos de contacto (teléfono y domicilio), que puede corregir |

Las rutas protegidas requieren autenticación y autorización según el perfil correspondiente. La lista completa se obtiene con `php artisan route:list --except-vendor`.

**API.** El sistema no ofrece una API pública: las pantallas se arman en el servidor. Solo dos rutas internas responden en JSON, las del autocompletado por RUT, y exigen la sesión de un estudiante.

## 20. Ejecutar pruebas automatizadas

El proyecto utiliza Pest para verificar funcionalidades, reglas de negocio y restricciones de seguridad.

Ejecutar todas las pruebas:

```powershell
php artisan test
```

Las pruebas utilizan SQLite en memoria y almacenamiento simulado cuando corresponde, evitando modificar los registros de MySQL del entorno de desarrollo.

### Áreas evaluadas

- Autenticación, registro, cuentas desactivadas y recuperación de contraseña.
- Hora de Chile: zona horaria fija y una solicitud enviada de noche que queda con la fecha y la hora de Chile, no las de UTC.
- Sesión de 30 minutos sin actividad: máximo de 30 aunque el `.env` diga más, ruta que la mantiene viva, ventana "¿Sigues ahí?" y aviso en español al volver (formularios y Livewire). La lógica de la ventana (JavaScript) no la cubren estas pruebas: se prueba en el navegador con `SESSION_LIFETIME=2`.
- Completar el perfil: validaciones, confirmación de la carrera (también al cambiarla, y sin que el navegador pueda saltársela) y avisos sobre la carrera en "Mi perfil" y en el formulario de inscripción.
- Interruptores `INGRESO_LOCAL` e `INSCRIPCION_ABIERTA_DEMO` (este solo en local), y comando `sgp:admin`.
- Correo con Microsoft 365 por Graph, con las respuestas de Microsoft simuladas: viene apagado; un aviso sale desde el buzón del IPSS con su mismo asunto y texto; el permiso de Entra ID se reutiliza y se renueva; un rechazo de Microsoft, o la falta de conexión, deja el correo con error y su motivo; copia, copia oculta y adjuntos; y el comando `sgp:probar-correo`.
- Autorización por roles y permisos (casillas por rol, administrador con todo).
- Pantalla de roles y permisos: solo el administrador, casillas que rigen de inmediato, casillas que necesitan otra, roles que no estaban en la pantalla, crear y eliminar roles, y un rol nuevo que da acceso sin tocar el código.
- Pantalla de funcionarios: quién entra, qué ve cada uno, búsqueda y filtros, registro (correo, roles, carreras y contraseña inicial, también sin ingreso local), roles con más permisos, carreras ajenas que se conservan (y, con ellas, los roles), nombre corregible solo si la cuenta no se usó, nadie se edita a sí mismo, desactivar y reactivar, y siempre al menos un administrador activo.
- Pantalla de estudiantes: quién entra, qué estudiantes ve cada uno, búsqueda por nombre, correo o RUT, corrección de datos con bitácora, RUT válido y no repetido, cambio de carrera confirmado (sus solicitudes en curso se van con él, y quien lo cambia a una carrera ajena deja de verlo), carrera inactiva, desactivar y reactivar, y el enlace desde la solicitud.
- "Mi perfil": el estudiante corrige su teléfono y su domicilio (con bitácora y validaciones); nada más.
- Cambios de estado: transiciones permitidas (también rechazar mientras espera al estudiante), casillas, carreras a cargo, observaciones, avisos en el panel y por correo (también cuando el correo falla) y saneado del texto con formato.
- Archivos adjuntos a las correcciones y a los rechazos: tipo, tamaño y cantidad, limpieza si algo falla, ventana que se vuelve a abrir, y descarga solo desde la propia solicitud.
- Respuesta del estudiante: reemplazo de documentos (también varias veces), comentario saneado, respuesta vacía, reglas de los PDF, solicitud que ya no espera correcciones, solicitud ajena, correo solo a quien pidió la corrección (y no si ya no la puede ver) y "Respuestas de estudiantes por revisar" en el panel.
- Buscador y filtros de la revisión (un filtro no válido se ignora con un aviso), orden del historial y datos de demostración.
- Regla de inscripción: título final aprobado, título intermedio aprobado y rechazos.
- Catálogos de modalidades y estados.
- Inscripción convencional.
- Requisito de horas y comprobante (HU-01): aviso y declaración en las modalidades con horas (no en la clínica), solicitud que no se envía sin la declaración, horario que ya no se pide ni existe como columna, y comprobante con sus datos, solo para el estudiante dueño.
- Convalidación por experiencia profesional.
- Convalidación por emprendimiento.
- Inscripción en Clínica Tecnológica.
- Validación y almacenamiento documental.
- Restricción de solicitudes vigentes.
- Seguimiento de solicitudes.
- Privacidad de antecedentes estudiantiles.
- Descarga autorizada de documentos.
- Listado y filtros de la revisión de solicitudes.
- Alcance de dirección y coordinación por carrera.
- Título intermedio según la carrera.
- Carta de presentación: cuándo se emite, su contenido y quién la puede ver.
- Taller de Integración: equipos del estudiante y de Coordinación, reparto automático, secciones, informe y lista del Taller.
- Recordatorio del RTM final.
- Plantillas, periodos y configuración institucional.
- Pruebas unitarias del módulo de lógica (`tests/Unit`): cada acción de `app/Actions`, cada clase de `app/Support` y la regla del RUT, llamadas directamente, sin rutas ni pantallas (ver la sección 21).

### Ejecutar solo una parte

```powershell
php artisan test tests/Unit
php artisan test tests/Feature/Solicitudes
php artisan test --filter=CartaPresentacion
```

### Resultados

Última ejecución completa: 25 de diciembre de 2026, en una instalación nueva hecha con los pasos de este README.

| Indicador | EA2 (29-11-2026) | EA3 (25-12-2026) |
|---|---:|---:|
| Pruebas ejecutadas | 150 | 865 |
| Pruebas aprobadas | 150 | 865 |
| Pruebas fallidas | 0 | 0 |
| Aserciones verificadas | 493 | 4.205 |

La cobertura del módulo de lógica es de 99,9 % (sección 21). Una cobertura alta no garantiza la ausencia de defectos ni reemplaza la validación con los usuarios del IPSS.

## 21. Medición de cobertura

Para medir la cobertura es necesario disponer de Xdebug o de otra extensión compatible.

Comprobar la instalación:

```powershell
php -m | Select-String "xdebug|pcov"
```

Si se utiliza Xdebug, activar el modo de cobertura:

```powershell
$env:XDEBUG_MODE = "coverage"
```

Ejecutar:

```powershell
php artisan test --coverage
```

### Generar informe HTML

```powershell
.\vendor\bin\pest.bat --coverage --coverage-html storage/app/coverage
```

Abrir el informe:

```powershell
Start-Process "storage/app/coverage/index.html"
```

Desactivar el modo de cobertura:

```powershell
Remove-Item Env:XDEBUG_MODE
```

Los informes HTML generados localmente no deben incorporarse al repositorio de código fuente.

### Cobertura del módulo de lógica

El plan de pruebas (informe, sección 9.3) pide que las pruebas unitarias, solas, cubran al menos el 60 % del módulo de lógica: `app/Actions`, `app/Support` y `app/Rules`. Para medir solo eso se usa `phpunit.logica.xml`: es igual a `phpunit.xml`, pero corre solo la suite `Unit` y limita `<source>` a esas tres carpetas.

```powershell
$env:XDEBUG_MODE = "coverage"
.\vendor\bin\pest.bat -c phpunit.logica.xml --coverage --min=60
Remove-Item Env:XDEBUG_MODE
```

`--min=60` hace fallar el comando si la cobertura queda bajo el 60 %. Para guardar además el informe HTML, agregar `--coverage-html storage/app/coverage-logica`.

Si el equipo no tiene Xdebug instalado, se puede cargar solo para ese comando, sin tocar `php.ini`. La DLL debe ser la de la misma versión de PHP, del mismo tipo (TS o NTS) y compilador (por ejemplo, PHP 8.3 TS VS16 x64):

```powershell
php -d zend_extension="C:\ruta\php_xdebug.dll" -d xdebug.mode=coverage vendor\bin\pest -c phpunit.logica.xml --coverage --min=60
```

Las pruebas de `tests/Unit/Actions` y `tests/Unit/Support` llaman a cada clase directamente, sin rutas ni pantallas, pero arrancan Laravel con SQLite en memoria (lo configura `tests/Pest.php`), porque las acciones guardan en la base de datos. Los archivos, los correos y los avisos se simulan. Las de `tests/Unit/Rules` y las de la raíz de `tests/Unit` no arrancan Laravel.

Resultado del 25 de diciembre de 2026, con Xdebug 3.5.3: las 244 pruebas unitarias pasan y cubren el 99,9 % del módulo (1362 de 1363 líneas ejecutables): `app/Actions` 100 %, `app/Support` 99,8 % y `app/Rules` 100 %. La única línea sin cubrir es una defensa de `TextoEnriquecido` para un HTML sin `<body>`, al que ninguna entrada llega.

## 22. Calidad del código

El proyecto utiliza Laravel Pint para verificar la consistencia del formato del código PHP.

Ejecutar la revisión sin modificar archivos:

```powershell
.\vendor\bin\pint.bat --test
```

También se recomienda verificar errores de espacios en los cambios pendientes:

```powershell
git diff --check
```

Las correcciones de formato deben revisarse y quedar respaldadas mediante commits descriptivos.

## 23. Trabajo colaborativo con GitHub

Repositorio:

https://github.com/Kamikazejar/sgp-ipss

### Ramas de trabajo

| Rama | Propósito |
|---|---|
| main | Rama principal, con la versión que se entrega |
| chore/detalles-finales | Últimos ajustes, pruebas y documentación de la EA3 |
| feature/gestion-equipos-taller-integracion | Equipos, secciones y lista del Taller de Integración |
| feature/revision-y-administracion | Revisión de solicitudes, roles, funcionarios y estudiantes |
| integracion/migraciones-equipo | Integración del modelo de datos |
| feature/migraciones_bbdd | Propuesta de ampliación del modelo de datos |
| feature/inscripcion-practicas | Prototipo funcional de la EA2 |
| feature/perfiles-usuarios | Autenticación y perfiles |

### Recomendaciones de trabajo

- Evitar realizar modificaciones directamente en `main`.
- Cada integrante debe trabajar en una rama independiente.
- Actualizar el código antes de comenzar nuevas tareas.
- Realizar commits descriptivos.
- Revisar los cambios antes de integrarlos.
- Utilizar Pull Requests para revisar las modificaciones.
- Ejecutar las pruebas antes y después de una integración.
- Coordinar previamente los cambios que afecten la estructura de la base de datos.

### Crear una rama de trabajo

Partir siempre desde la última versión de `main`:

```powershell
git switch main
git pull --ff-only origin main
```

Crear una rama para una nueva funcionalidad:

```powershell
git switch -c feature/nombre-funcionalidad
```

Revisar los archivos modificados:

```powershell
git status --short
git diff
```

Agregar únicamente los archivos correspondientes a la funcionalidad y realizar un commit:

```powershell
git add ruta-del-archivo
git commit -m "feat: descripcion del cambio"
```

Subir la rama:

```powershell
git push -u origin feature/nombre-funcionalidad
```

Posteriormente, crear un Pull Request en GitHub hacia `main`.

## 24. Funcionalidades pendientes

| Pendiente | Situación actual |
|---|---|
| Ingreso con Microsoft Entra ID | Falta programarlo. La base de datos y el interruptor `INGRESO_LOCAL` ya están preparados (sección 18) |
| Correo con Microsoft Graph | Programado y apagado. Falta la autorización de TI del IPSS (sección 18) |
| Envío del seguro escolar | La carta se emite con su constancia, pero no se envía. El IPSS debe definir a quién y por qué medio |
| Ambientes de QA y producción | Aún no existen. Los administrará TI del IPSS |
| Reglas por confirmar con el IPSS | Por ejemplo, si Coordinación puede aprobar o solo Dirección (sección 14.4) |
| Proceso de titulación | Fuera del alcance de esta versión |

## 25. Consideraciones importantes

- No subir archivos `.env`.
- No compartir contraseñas ni claves privadas.
- No subir las carpetas `vendor` ni `node_modules`.
- No subir documentos privados de los estudiantes.
- No incorporar informes generados automáticamente al código fuente.
- No ejecutar `composer update` o `npm update` sin coordinación del equipo.
- Mantener actualizados `composer.lock` y `package-lock.json` cuando existan cambios justificados en las dependencias.
- Realizar las modificaciones de estructura mediante migraciones de Laravel.
- Evitar la eliminación de datos locales mediante comandos destructivos.
- Utilizar exclusivamente información ficticia durante las demostraciones.

## 26. Alcance de esta versión (EA3)

Funciona de principio a fin, en un entorno local y con datos ficticios:

- Registro, perfil e inscripción en las cuatro modalidades, con sus documentos.
- Revisión por carrera: tomar, pedir correcciones, aprobar o rechazar, con historial y avisos.
- Carta de presentación con la constancia del seguro escolar.
- Equipos, secciones, informe y lista del Taller de Integración.
- Plantillas, periodos, funcionarios, estudiantes, roles y permisos, y configuración institucional.
- Bitácora de los cambios administrativos.

Está verificado con 865 pruebas automatizadas (sección 20). Lo que falta está en la sección 24.

Los datos generados para demostración son ficticios y no poseen validez institucional ni legal.

---

**Proyecto académico — Clínica Tecnológica IPSS**

**Estado:** EA3 — Prototipo funcional en entorno local

**Año:** 2026

**Repositorio de desarrollo:** GitHub / Kamikazejar / sgp-ipss
