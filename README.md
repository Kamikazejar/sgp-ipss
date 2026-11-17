# SGP-IPSS
### Sistema de Gestión de Práctica Profesional y Titulación

## 1. Descripción del proyecto

SGP-IPSS es una plataforma web desarrollada en el contexto de la Clínica Tecnológica del Instituto Profesional San Sebastián (IPSS).

El proyecto busca apoyar la gestión de los procesos relacionados con la práctica profesional y titulación, facilitando la administración de información y documentación mediante una plataforma centralizada.

## 2. Tecnologías utilizadas

| Tecnología | Versión |
|---|---|
| PHP | 8.3.9 |
| Laravel | 13.42.0 |
| Composer | 2.7.7 |
| MySQL | 8.4.13 |
| Livewire | 3.8.11 |
| Laravel Breeze | 2.4.2 |
| Node.js | 22.12.0 |
| NPM | 10.9.0 |
| Vite | 8.3.8 |
| Pest | 4.7.8 |
| Git | 2.42.0 |

## 3. Requisitos previos

Antes de comenzar, cada integrante debe tener instalado:

- Visual Studio Code.
- PHP 8.3 o superior, con la extensión PDO MySQL habilitada.
- Composer.
- MySQL Server 8.4.
- Node.js y NPM.
- Git.

MySQL Workbench es opcional, pero recomendado para administrar visualmente la base de datos.

**Importante:** evitar ejecutar simultáneamente dos servidores MySQL que utilicen el puerto 3306, por ejemplo, MySQL instalado independientemente y el servicio MySQL de XAMPP.

## 4. Descargar el proyecto

Clonar el repositorio desde GitHub:

```powershell
git clone https://github.com/Kamikazejar/sgp-ipss.git
```

Ingresar a la carpeta:

```powershell
cd sgp-ipss
```

## 5. Instalar dependencias

Instalar las dependencias de PHP:

```powershell
composer install
```

Instalar las dependencias de JavaScript:

```powershell
npm ci
```

## 6. Configurar el entorno

Crear el archivo de configuración local:

```powershell
Copy-Item .env.example .env
```

Generar la clave de aplicación:

```powershell
php artisan key:generate
```

## 7. Configurar la base de datos MySQL

Cada integrante debe crear su propia base de datos local.

Nombre de la base de datos:

`sgp_ipss`

Desde MySQL Workbench, ejecutar el siguiente código:

```sql
CREATE DATABASE sgp_ipss
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'sgp_user'@'localhost'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

CREATE USER IF NOT EXISTS 'sgp_user'@'127.0.0.1'
IDENTIFIED BY 'CAMBIAR_POR_CLAVE_PROPIA';

GRANT ALL PRIVILEGES ON sgp_ipss.*
TO 'sgp_user'@'localhost';

GRANT ALL PRIVILEGES ON sgp_ipss.*
TO 'sgp_user'@'127.0.0.1';

FLUSH PRIVILEGES;
```

Reemplazar las dos apariciones de `CAMBIAR_POR_CLAVE_PROPIA` por la misma contraseña privada.

Posteriormente, abrir el archivo `.env` y configurar:

```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sgp_ipss
DB_USERNAME=sgp_user
DB_PASSWORD=CLAVE_PROPIA
```

Cada integrante debe utilizar sus propias credenciales locales.

**Importante:** el archivo `.env` no debe subirse a GitHub ni compartirse con otros integrantes.

## 8. Crear las tablas de la base de datos

Ejecutar:

```powershell
php artisan config:clear
```

Después:

```powershell
php artisan migrate
```

Este comando crea las tablas correspondientes a las migraciones existentes en el proyecto.

## 9. Ejecutar la aplicación

Para compilar los recursos:

```powershell
npm run build
```

Iniciar el servidor:

```powershell
php artisan serve
```

Abrir en el navegador:

http://127.0.0.1:8000

Para trabajar con recarga automática de recursos frontend, se puede utilizar `npm run dev` en una segunda terminal.

## 10. Ejecutar pruebas

Para ejecutar las pruebas automatizadas:

```powershell
php artisan test
```

## 11. Trabajo colaborativo con GitHub

El repositorio utiliza GitHub para mantener el código fuente y coordinar el trabajo entre los integrantes.

Repositorio:

https://github.com/Kamikazejar/sgp-ipss

### Recomendaciones de trabajo

- Evitar realizar modificaciones directamente en la rama `main`.
- Cada integrante debe trabajar en una rama independiente.
- Actualizar el código antes de comenzar nuevas tareas.
- Realizar commits descriptivos.
- Revisar los cambios antes de integrarlos a `main`.

### Crear una rama de trabajo

Actualizar la rama principal:

```powershell
git switch main
git pull origin main
```

Crear una rama para una nueva funcionalidad:

```powershell
git switch -c feature/nombre-funcionalidad
```

Guardar los cambios:

```powershell
git add .
git commit -m "feat: descripcion del cambio"
```

Subir la rama:

```powershell
git push -u origin feature/nombre-funcionalidad
```

Posteriormente, crear un Pull Request en GitHub para revisar e integrar los cambios a `main`.

## 12. Consideraciones importantes

- No subir archivos `.env`.
- No compartir contraseñas ni claves privadas.
- No subir las carpetas `vendor` ni `node_modules`.
- No utilizar `composer update` o `npm update` sin coordinación del equipo.
- Mantener actualizados los archivos `composer.lock` y `package-lock.json` cuando existan cambios justificados en las dependencias.
- Las modificaciones de la estructura de la base de datos deben realizarse mediante migraciones de Laravel y compartirse en GitHub.

---

**Proyecto académico — Clínica Tecnológica IPSS**

Repositorio de desarrollo: GitHub / Kamikazejar / sgp-ipss