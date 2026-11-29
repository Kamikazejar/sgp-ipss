
# SGP-IPSS
### Sistema de Gestión de Práctica Profesional y Titulación

**Instituto Profesional San Sebastián (IPSS)**

**Avance 2 — Prototipo funcional**

## 1. Descripción del proyecto

SGP-IPSS es una plataforma web desarrollada en el contexto de la Clínica Tecnológica del Instituto Profesional San Sebastián (IPSS).

El proyecto busca apoyar la gestión de los procesos relacionados con la práctica profesional y titulación, facilitando la administración de información y documentación mediante una plataforma centralizada.

El prototipo desarrollado para el Avance 2 (EA2) permite realizar inscripciones de práctica profesional, almacenar antecedentes y documentación, consultar solicitudes y facilitar su revisión por parte de coordinación académica.

## 2. Objetivo general

Desarrollar una plataforma web que permita centralizar y digitalizar los procesos asociados a la práctica profesional y titulación, mejorando la organización de los antecedentes, la trazabilidad de las solicitudes y la gestión académica.

## 3. Tecnologías utilizadas

| Tecnología | Versión de referencia o función |
|---|---|
| PHP | 8.3.x |
| Laravel | 13.x |
| Composer | 2.x |
| MySQL | 8.4 LTS |
| SQLite | Base de datos para pruebas |
| Laravel Breeze | Autenticación |
| Livewire | Según composer.lock |
| Blade | Motor de plantillas |
| Tailwind CSS | Estilos de interfaz |
| CSS personalizado | Diseño institucional |
| Vite | Compilación de recursos |
| Node.js | 22.x, desde 22.12 |
| NPM | Incluido con Node.js |
| Pest | Pruebas automatizadas |
| Xdebug | 3.5.3, utilizado para cobertura |
| Git | 2.x |
| GitHub | Repositorio colaborativo |
| Visual Studio Code | Versión estable |

Las versiones exactas de las dependencias del proyecto se encuentran registradas en `composer.lock` y `package-lock.json`.

## 4. Arquitectura del sistema

El proyecto utiliza una arquitectura basada en el patrón Modelo-Vista-Controlador (MVC) de Laravel.

- Modelos: representan las entidades y relaciones de la base de datos.
- Vistas: presentan las interfaces mediante Blade y Livewire.
- Controladores: administran las solicitudes y la lógica de negocio.
- Middleware y Gates: controlan la autenticación y autorización.
- Migraciones: administran la estructura de la base de datos.
- Seeders: inicializan los catálogos y datos de demostración.
- Tests: verifican funcionalidades, validaciones y restricciones de seguridad.

### Estructura principal

```text
app/
    Http/Controllers/
    Models/
    Providers/
    Livewire/

database/
    migrations/
    seeders/

resources/
    views/

public/
    css/

routes/

tests/
    Feature/
    Unit/
```

### Controladores principales

| Controlador | Responsabilidad |
|---|---|
| PracticeApplicationController | Inscripción, validación y almacenamiento de solicitudes |
| PracticeTrackingController | Seguimiento y descarga de documentos del estudiante |
| CoordinationPracticeController | Consulta, filtrado y revisión documental de coordinación |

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

Es necesario habilitar las extensiones requeridas por Laravel, especialmente `pdo_mysql` y `pdo_sqlite`.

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
npm -v
git --version
```

Comprobar las extensiones PDO:

```powershell
php -m | Select-String "PDO|pdo_mysql|pdo_sqlite"
```

Se requiere `pdo_mysql` para la aplicación y `pdo_sqlite` para las pruebas automatizadas.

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

Seleccionar la rama que contiene el prototipo funcional de la EA2:

```powershell
git switch feature/inscripcion-practicas
```

## 8. Instalar las dependencias

Instalar las dependencias de PHP:

```powershell
composer install
```

Instalar las dependencias de JavaScript:

```powershell
npm ci
```

Estos comandos permiten utilizar las versiones de dependencias registradas en los archivos de bloqueo del proyecto.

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

Posteriormente, abrir el archivo `.env` y configurar:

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

Cada integrante debe utilizar sus propias credenciales locales.

**Importante:** el archivo `.env` no debe subirse a GitHub ni compartirse con otros integrantes.

## 11. Crear las tablas y catálogos

Ejecutar:

```powershell
php artisan config:clear
```

Después:

```powershell
php artisan migrate --seed
```

Este comando ejecuta las migraciones pendientes e inicializa los catálogos de:

- Roles de usuario.
- Modalidades de práctica.
- Estados de solicitudes.

### Entidades principales implementadas

| Tabla | Descripción |
|---|---|
| users | Usuarios del sistema |
| roles | Roles disponibles |
| role_user | Asignación de roles a usuarios |
| modalidades_practica | Catálogo de modalidades |
| estados_solicitud | Catálogo de estados |
| solicitudes_practica | Solicitudes de los estudiantes |
| antecedentes_practica | Antecedentes laborales y de práctica |
| documentos_solicitud | Información de documentos adjuntos |

No ejecutar `migrate:fresh` ni `db:wipe` sobre una base de datos que contenga información que se necesite conservar.

## 12. Crear datos de demostración

### 12.1. Usuarios de coordinación y dirección

Ejecutar:

```powershell
php artisan db:seed --class=DemoUserSeeder
```

El Seeder permite configurar las cuentas:

- coordinacion.prueba@ipss.cl
- direccion.prueba@ipss.cl

Las contraseñas se configuran localmente y no se almacenan directamente en el código fuente.

### 12.2. Estudiantes y solicitudes ficticias

Ejecutar:

```powershell
php artisan db:seed --class=DemoPracticeSeeder
```

Este Seeder genera seis estudiantes ficticios, antecedentes, solicitudes y documentos PDF de demostración.

| Estudiante | Modalidad | Estado |
|---|---|---|
| Estudiante Demo 01 | Convencional | Recepcionado |
| Estudiante Demo 02 | Experiencia profesional | En revisión |
| Estudiante Demo 03 | Emprendimiento | Con observaciones |
| Estudiante Demo 04 | Clínica Tecnológica | Preaprobado |
| Estudiante Demo 05 | Convencional | Aprobado |
| Estudiante Demo 06 | Experiencia profesional | Rechazado |

El Seeder está restringido al entorno local y omite los usuarios de demostración que ya existen.

Las cuentas estudiantiles generadas tienen contraseñas aleatorias y están destinadas principalmente a demostrar el módulo de coordinación.

Para probar personalmente el perfil de estudiante, se puede registrar una cuenta ficticia desde la aplicación utilizando el dominio autorizado.

Los estados de demostración se asignan directamente mediante el Seeder. No representan transiciones ejecutadas por coordinación o dirección.

## 13. Ejecutar la aplicación

Compilar los recursos del frontend:

```powershell
npm run build
```

Iniciar el servidor:

```powershell
php artisan serve
```

Abrir en el navegador:

http://127.0.0.1:8000

Para trabajar con recarga automática de recursos frontend, se puede ejecutar:

```powershell
npm run dev
```

Este último comando debe mantenerse activo en una segunda terminal durante el desarrollo.

## 14. Perfiles de usuario

### 14.1. Estudiante

Funcionalidades implementadas:

- Registro mediante dominio institucional estudiantil autorizado.
- Inicio y cierre de sesión.
- Panel independiente.
- Selección de modalidad.
- Inscripción de práctica profesional.
- Validación de antecedentes.
- Carga de documentos PDF.
- Consulta de solicitudes propias.
- Visualización del estado actual.
- Consulta de antecedentes registrados.
- Descarga de documentación propia.

### 14.2. Coordinación académica

Funcionalidades implementadas:

- Acceso mediante autorización por rol.
- Panel independiente.
- Listado general de solicitudes.
- Filtros por modalidad y estado.
- Consulta de información del estudiante.
- Consulta de antecedentes de práctica.
- Revisión documental preliminar.
- Descarga de archivos PDF.

El módulo de coordinación se encuentra habilitado únicamente en entornos locales y de testing.

La restricción de acceso por carrera y la gestión de cambios de estado se encuentran pendientes.

### 14.3. Dirección de carrera

Funcionalidades implementadas:

- Autenticación.
- Autorización por rol.
- Panel independiente.

Los procesos de aprobación, rechazo y resolución de solicitudes quedan pendientes para la siguiente etapa.

## 15. Modalidades de práctica profesional

El sistema contempla cuatro modalidades:

1. Práctica Profesional Convencional.
2. Convalidación por Experiencia Profesional.
3. Convalidación por Emprendimiento.
4. Clínica Tecnológica.

Cada modalidad dispone de un formulario adaptado a los antecedentes y requisitos documentales considerados para el prototipo.

Clínica Tecnológica utiliza un formulario simplificado, sin antecedentes laborales ni documentos obligatorios en esta etapa.

## 16. Estados de las solicitudes

El catálogo contempla los siguientes estados:

- Recepcionado.
- En revisión.
- Con observaciones.
- Preaprobado.
- Aprobado.
- Rechazado.

Las nuevas solicitudes se registran inicialmente con estado Recepcionado.

El estudiante puede consultar el estado actual de cada solicitud.

Los demás estados pueden visualizarse mediante datos ficticios de demostración. Las transiciones de estado y su historial quedan pendientes para la EA3.

## 17. Reglas de negocio implementadas

- Acceso a funcionalidades según el rol asignado.
- Registro de estudiantes mediante el dominio autorizado.
- Asociación de la solicitud con el usuario autenticado.
- Validación de campos obligatorios según modalidad.
- Validación de documentos PDF.
- Tamaño máximo de 5 MB por documento a nivel de aplicación.
- Validación de fechas y antecedentes.
- Registro inicial con estado Recepcionado.
- Bloqueo de nuevas inscripciones cuando existe una solicitud vigente o aprobada.
- Posibilidad de realizar una nueva inscripción cuando todas las solicitudes anteriores están rechazadas.
- Conservación de solicitudes anteriores.
- Acceso del estudiante exclusivamente a sus propias solicitudes.
- Verificación de pertenencia de los documentos a cada solicitud.

La regla de reinscripción después del rechazo corresponde al comportamiento definido para el prototipo y queda sujeta a validación institucional.

## 18. Seguridad

El sistema incorpora los siguientes mecanismos:

- Contraseñas almacenadas mediante hashing.
- Protección CSRF.
- Autenticación de usuarios.
- Autorización mediante roles, middleware y Gates.
- Validaciones del lado del servidor.
- Restricción de acceso a rutas protegidas.
- Almacenamiento documental mediante el disco local de Laravel.
- Verificación de propiedad de las solicitudes estudiantiles.
- Descarga de documentos mediante rutas autorizadas.
- Verificación de existencia de archivos.
- Restricción del módulo de coordinación fuera de entornos locales y de testing.

Los documentos se almacenan con nombres internos únicos y se descargan utilizando el nombre original registrado.

La autenticación actual corresponde a una implementación local. La utilización de un dominio institucional no constituye una verificación de identidad mediante Microsoft 365.

El prototipo no debe utilizarse con información personal real ni desplegarse como sistema institucional de producción.

## 19. Rutas principales

| Ruta | Funcionalidad |
|---|---|
| /login | Inicio de sesión |
| /register | Registro de estudiantes |
| /dashboard | Acceso al panel según rol |
| /dashboard/estudiante | Panel del estudiante |
| /dashboard/coordinacion | Panel de coordinación |
| /dashboard/direccion | Panel de dirección |
| /practicas/nueva | Inscripción de práctica |
| /mis-solicitudes | Seguimiento del estudiante |
| /coordinacion/solicitudes | Gestión de solicitudes |
| /profile | Perfil de usuario |

Las rutas protegidas requieren autenticación y autorización según el perfil correspondiente.

## 20. Ejecutar pruebas automatizadas

El proyecto utiliza Pest para verificar funcionalidades, reglas de negocio y restricciones de seguridad.

Ejecutar todas las pruebas:

```powershell
php artisan test
```

Las pruebas utilizan SQLite en memoria y almacenamiento simulado cuando corresponde, evitando modificar los registros de MySQL del entorno de desarrollo.

### Áreas evaluadas

- Autenticación y registro.
- Autorización por roles.
- Catálogos de modalidades y estados.
- Inscripción convencional.
- Convalidación por experiencia profesional.
- Convalidación por emprendimiento.
- Inscripción en Clínica Tecnológica.
- Validación y almacenamiento documental.
- Restricción de solicitudes vigentes.
- Seguimiento de solicitudes.
- Privacidad de antecedentes estudiantiles.
- Descarga autorizada de documentos.
- Listado y filtros de coordinación.
- Restricción de coordinación en producción.

### Resultados obtenidos en la EA2

Medición realizada el 29 de noviembre de 2026 mediante Pest y Xdebug 3.5.3.

| Indicador | Resultado |
|---|---:|
| Pruebas ejecutadas | 150 |
| Pruebas aprobadas | 150 |
| Pruebas fallidas | 0 |
| Aserciones verificadas | 493 |
| Cobertura total reportada | 93,8 % |
| Duración con cobertura | 41,52 segundos |

### Cobertura de controladores principales

| Componente | Cobertura |
|---|---:|
| PracticeApplicationController | 96 % |
| PracticeTrackingController | 100 % |
| CoordinationPracticeController | 100 % |
| AppServiceProvider | 100 % |

Los resultados superan el umbral del 60 % considerado para la evaluación de cobertura de la lógica de negocio.

La cobertura corresponde a las líneas de código incluidas en la configuración de medición. No garantiza por sí sola la ausencia de defectos ni la validación completa de todos los requerimientos institucionales.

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
| main | Rama principal |
| feature/perfiles-usuarios | Autenticación y perfiles |
| feature/inscripcion-practicas | Desarrollo del prototipo funcional EA2 |
| feature/migraciones_bbdd | Propuesta de ampliación del modelo de datos |

La versión funcional de la EA2 se encuentra en la rama:

`feature/inscripcion-practicas`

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

Para continuar el desarrollo desde el prototipo funcional EA2:

```powershell
git switch feature/inscripcion-practicas
git pull --ff-only origin feature/inscripcion-practicas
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

Posteriormente, crear un Pull Request en GitHub hacia la rama de integración acordada por el equipo.

## 24. Funcionalidades pendientes para la EA3

- Integración y ampliación del modelo de datos.
- Normalización de catálogos institucionales.
- Autenticación institucional mediante Microsoft 365.
- Asignación de coordinadores según carrera.
- Registro de observaciones.
- Corrección de solicitudes observadas.
- Gestión de transiciones de estado.
- Historial de cambios de estado.
- Preaprobación de solicitudes.
- Aprobación y rechazo por dirección de carrera.
- Generación de documentación institucional.
- Notificaciones.
- Gestión de seguro escolar.
- Conformación de grupos de Clínica Tecnológica.
- Validación de concurrencia mediante MySQL.
- Validación de reglas de negocio con el actor de interés.
- Preparación del entorno de producción.
- Desarrollo de las funcionalidades asociadas a titulación.

La priorización definitiva deberá acordarse con el equipo y el actor de interés.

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

## 26. Alcance del Avance 2

La EA2 presenta un prototipo funcional que permite ejecutar el proceso de inscripción de práctica profesional en sus cuatro modalidades, almacenar antecedentes y documentos, consultar solicitudes y realizar su revisión documental preliminar.

Las funcionalidades implementadas fueron sometidas a pruebas automatizadas, obteniendo 150 pruebas aprobadas y una cobertura total reportada del 93,8 %.

La ampliación e integración del modelo de datos, los procesos completos de aprobación y las funcionalidades de titulación se contemplan para etapas posteriores.

Los datos generados para demostración son ficticios y no poseen validez institucional ni legal.

---

**Proyecto académico — Clínica Tecnológica IPSS**

**Estado:** Avance 2 — Prototipo funcional

**Año:** 2026

**Repositorio de desarrollo:** GitHub / Kamikazejar / sgp-ipss
