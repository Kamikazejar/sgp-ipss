# SGP-IPSS
### Sistema de Gestión de Práctica Profesional y Titulación

## 1. Descripción del proyecto

SGP-IPSS es una plataforma web desarrollada en el contexto de la Clínica Tecnológica del Instituto Profesional San Sebastián (IPSS).

El proyecto busca apoyar la gestión de los procesos relacionados con la práctica profesional y titulación, facilitando la administración de información y documentación mediante una plataforma centralizada.

## 2. Tecnologías utilizadas

| Tecnología | Versión de referencia |
|---|---|
| PHP | 8.3.x |
| Laravel | 13.x |
| Composer | 2.x |
| MySQL | 8.4 LTS |
| Livewire | Según composer.lock |
| Node.js | 22 LTS |
| NPM | Incluido con Node.js |
| Git | 2.x |
| Visual Studio Code | Versión estable |

Las versiones exactas de las dependencias del proyecto se encuentran registradas en `composer.lock` y `package-lock.json`.

## 3. Programas necesarios y enlaces de descarga

Antes de comenzar, cada integrante debe instalar los siguientes programas en su computador.

### 3.1. Visual Studio Code

Editor de código que utilizaremos para desarrollar el proyecto.

**Descarga:** https://code.visualstudio.com/Download

### 3.2. Git para Windows

Herramienta para administrar las versiones del código y trabajar colaborativamente mediante GitHub.

**Descarga:** https://git-scm.com/install/win

### 3.3. PHP 8.3

Lenguaje de programación utilizado por Laravel.

**Descarga:** https://www.php.net/downloads.php?os=windows&version=8.3

Seleccionar una versión Windows x64 de PHP 8.3.

Es necesario habilitar las extensiones requeridas por Laravel, especialmente `pdo_mysql`.

### 3.4. Composer

Administrador de dependencias de PHP. Se utiliza para instalar Laravel y las bibliotecas necesarias para el funcionamiento del proyecto.

**Descarga:** https://getcomposer.org/download/

### 3.5. Node.js y NPM

Herramientas necesarias para administrar y compilar los recursos del frontend.

**Descarga:** https://nodejs.org/en/download/

Se recomienda utilizar Node.js 22 LTS.

NPM se instala junto con Node.js.

### 3.6. MySQL Community Server 8.4

Sistema gestor de bases de datos que utilizaremos para almacenar la información de SGP-IPSS.

**Descarga:** https://dev.mysql.com/downloads/mysql/8.4.html?os=3

Seleccionar:
- Windows (x86, 64-bit).
- MSI Installer.
- MySQL Community Server 8.4 LTS.

Durante la instalación se debe configurar la contraseña del usuario administrador `root`.

### 3.7. MySQL Workbench

Herramienta gráfica para administrar MySQL, crear bases de datos y ejecutar consultas SQL.

**Descarga:** https://dev.mysql.com/downloads/workbench/

Seleccionar la versión correspondiente a Windows de 64 bits.

MySQL Workbench es complementario: no reemplaza la instalación de MySQL Server.

**Importante:** no es necesario instalar XAMPP para este proyecto. Si ya está instalado, evitar ejecutar simultáneamente su servicio MySQL y el servidor MySQL independiente utilizando el mismo puerto 3306.

## 4. Requisitos previos

Una vez instalados los programas, comprobar desde PowerShell que funcionan:

```powershell
php -v
composer --version
node -v
npm -v
git --version
```

Comprobar que PHP tenga habilitado PDO MySQL:

```powershell
php -m | findstr /I "PDO mysql"
```

Debe aparecer `PDO` y `pdo_mysql`.

## 5. Descargar el proyecto desde GitHub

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

## 6. Instalar las dependencias

Instalar las dependencias de PHP:

```powershell
composer install
```

Instalar las dependencias de JavaScript:

```powershell
npm ci
```

## 7. Configurar el entorno

Crear el archivo de configuración local:

```powershell
Copy-Item .env.example .env
```

Generar la clave de aplicación:

```powershell
php artisan key:generate
```

## 8. Configurar la base de datos MySQL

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

## 9. Crear las tablas de la base de datos

Ejecutar:

```powershell
php artisan config:clear
```

Después:

```powershell
php artisan migrate
```

Este comando creará las tablas correspondientes a las migraciones existentes en el proyecto.

## 10. Ejecutar la aplicación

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

Para trabajar con recarga automática de recursos frontend, se puede ejecutar `npm run dev` en una segunda terminal.

## 11. Ejecutar pruebas

Para ejecutar las pruebas automatizadas:

```powershell
php artisan test
```

## 12. Trabajo colaborativo con GitHub

El repositorio utiliza GitHub para mantener el código fuente y coordinar el trabajo entre los integrantes.

Repositorio:

https://github.com/Kamikazejar/sgp-ipss

### Recomendaciones de trabajo

- Evitar realizar modificaciones directamente en la rama `main`.
- Cada integrante debe trabajar en una rama independiente.
- Actualizar el código antes de comenzar nuevas tareas.
- Realizar commits descriptivos.
- Revisar los cambios antes de integrarlos a la rama principal.
- Utilizar Pull Requests para integrar las modificaciones.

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

Posteriormente, crear un Pull Request en GitHub para revisar e integrar los cambios.

## 13. Consideraciones importantes

- No subir archivos `.env`.
- No compartir contraseñas ni claves privadas.
- No subir las carpetas `vendor` ni `node_modules`.
- No ejecutar `composer update` o `npm update` sin coordinación del equipo.
- Mantener actualizados los archivos `composer.lock` y `package-lock.json` cuando existan cambios justificados en las dependencias.
- Las modificaciones de la estructura de la base de datos deben realizarse mediante migraciones de Laravel y compartirse en GitHub.

---

**Proyecto académico — Clínica Tecnológica IPSS**

Repositorio de desarrollo: GitHub / Kamikazejar / sgp-ipss
