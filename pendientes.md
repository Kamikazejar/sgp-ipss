# Pendientes del SGP

Revisión del 25-12-2026 sobre la rama `chore/detalles-finales` (commit `36747ae`). Compara la documentación con el código y reúne lo que falta decidir. Ninguna de estas diferencias se resolvió por cuenta propia: en las diapositivas y en el guion se cuenta lo que el sistema hace hoy.

## 1. Antes de grabar

| Qué | Por qué importa |
|---|---|
| **Confirmar la duración.** El plan es de 20 minutos (8 + 12), pero la rúbrica (C6) pide 15. | C6 vale 15 % y evalúa el manejo del tiempo. El guion trae recortes para llegar a 15 minutos. |
| **Reemplazar «Integrante 1, 2 y 3»** por los nombres reales. | Aparecen en la portada, en las notas del orador y en el guion. |
| **Corregir la fecha del decreto en la carta.** Dice «Decreto Nº 2154 Del 05.11.200», con el año incompleto. | Se ve en el paso 10 de la demo. Viene así en el formato oficial del IPSS; se corrige en «Configuración institucional», pero hace falta la fecha correcta. |
| **Confirmar si se hizo el análisis con OWASP ZAP.** No encontré evidencia y la carpeta `7.16-SEC` está vacía. | La diapositiva 8 dice que falta. Si ya se hizo, hay que cambiar esa línea y su nota. |
| **Ensayar la demo completa en el computador de la grabación.** | Los pasos se verificaron en una copia aislada con MySQL 8.4; falta ensayarlos en ese equipo y con cronómetro. |

## 2. Preguntas para el equipo o el IPSS

| Tema | Qué dice la documentación | Qué hace el código | Pregunta |
|---|---|---|---|
| Quién resuelve | RF_10: resuelve Dirección. HU-04: Dirección o Coordinación. | Los dos roles pueden aprobar y rechazar. Se cambia en «Roles y permisos». | ¿Coordinación debe poder aprobar y rechazar? |
| Qué significa rechazar | HU-04, escenario 3: rechazar reabre el formulario en «Requiere Corrección». RF_09 separa la corrección del rechazo definitivo. | «Rechazar» es definitivo. Para corregir existe «Solicitar corrección». | ¿El IPSS acepta que sean dos acciones distintas? |
| Nombres de los estados | Las HU usan «Pendiente de Validación», «En Revisión de Convalidación» y «Requiere Corrección». RF_08 usa «Con observaciones» y deja «Preaprobado» por confirmar. | Recepcionado, En revisión, Pendiente de estudiante, Aprobada y Rechazada. | ¿Se aprueban estos cinco nombres? ¿Se necesita «Preaprobado»? |
| Seguro escolar | HU-04, escenario 1: al aprobar se activa la solicitud o envío del seguro. | Se emite la carta con la constancia. El envío queda en «pendiente» y no sale a nadie. | ¿A quién se envía y por qué medio? |
| Cuarto integrante | HU-03 y RF_13: de 2 a 3 integrantes, sin excepción. | Coordinación puede sumar un cuarto cuando alguien quedaría solo. | ¿El IPSS acepta esa excepción? |
| Documentos de emprendimiento | RF_05 pide la «carpeta tributaria». | Pide ficha, inicio de actividades, Registro de Trabajo Mensual y una prueba de ventas (documento tributario o contrato). | ¿Esos documentos reemplazan a la carpeta tributaria? |
| Microsoft 365 | RF_01 pide ingreso institucional y permite uno local si no hay autorización. | El ingreso con Entra ID no está programado. El correo con Graph está programado y apagado. | ¿Quién pide la autorización y los datos de conexión a TI? |
| Acceso a MySQL | El IPSS pide no exponer la base a conexiones externas. | En local, MySQL escucha en todas las interfaces de red. QA y producción aún no existen. | ¿Se limita también en local? Se hace con `bind-address` en la configuración de MySQL. Si lo cambian, ajusten la nota de la diapositiva 7. |

## 3. Documentación por corregir

**Diagramas.** Las versiones corregidas están en `docs/arquitectura` y el README las muestra. **Los originales de `Recursos/Arquitectura` no se modificaron:** si el informe usa esas imágenes, hay que reemplazarlas por las corregidas. Los cambios fueron estos:

| Diagrama | Qué se corrigió |
|---|---|
| C4 de contexto y de contenedores | Antes de enviar un correo por Graph, el sistema le pide un permiso a Entra ID (`app/Mail/Transport/MicrosoftGraphTransport.php`). Faltaba en la caja de Entra ID y en su flecha. |
| C4 de contenedores | La tarea programada usa ese mismo permiso para enviar el recordatorio. |
| C4 de contexto y de contenedores | La leyenda aclara que en local se usa HTTP y que HTTPS corresponde a QA y producción. |
| Entidad-relación | El permiso de ejemplo era `solicitudes.aprobar`, que no existe. Ahora dice `solicitudes.resolver`. |

**Informe EA1**

- La descripción del diagrama de contexto habla de tres modalidades. RF_02 y el código tienen cuatro, porque las dos convalidaciones van por separado.
- Dice que el sistema no guarda contraseñas y que se descartó Breeze. Hoy el ingreso local usa Breeze y guarda las contraseñas con hash.
- Menciona Policies y colas de correo. El código usa Gates con consultas limitadas por carrera, y envía los avisos en el momento, sin cola.

**README** (criterio C4 de la rúbrica, 10 %): actualizado el 25-12-2026. Incluye los diagramas de arquitectura y el modelo de datos.

**Texto de la Clínica Tecnológica.** `Observaciones.txt` (punto 5.1) pide «Para estudiantes que no encuentran donde realizar una Práctica Convencional…». El sistema muestra el texto anterior (`database/seeders/ModalidadSeeder.php:20`). Se ve en el paso 3 de la demo.

## 4. Lo que falta entregar o completar

- **Manual de usuario con capturas e informe ejecutivo de 2 páginas.** Los pide el criterio C5 (5 %). No los encontré en el repositorio ni en `Recursos`. Las capturas de `docs/demo/capturas` sirven de base para el manual.
- **Rama `main`.** Le faltan los últimos 32 commits: hay que integrar `chore/detalles-finales` antes de entregar el enlace del repositorio. El README nuevo indica instalar desde `main`, así que solo sirve después de esa integración.
- **Evidencia de pruebas.** Las carpetas de `R1` y `10-Sesion-usuarios` están vacías.
- **Datos institucionales reales.** El RUT del instituto, el timbre y la firma son de prueba, y el enlace a EVA está vacío.
- **Impacto en los tiempos.** No hay una medición de cuánto baja la demora de una a dos semanas. En las diapositivas no se promete una mejora.

## 5. Detalles que se notan en pantalla

- Las pantallas de ingreso y registro muestran el logo de Laravel, no el del IPSS.
- La página de acceso denegado aparece en inglés: «This action is unauthorized».
- La pantalla de ingreso pide su tipografía a un servidor externo (`resources/views/layouts/guest.blade.php:11`). Sin internet funciona igual, con otra letra.
- En pantallas bajas hay que bajar dentro del menú lateral para ver «Configuración institucional».

## 6. Qué se verificó

| Revisión | Resultado |
|---|---|
| Suite completa de pruebas | 865 aprobadas, 4.205 comprobaciones |
| Cobertura de la lógica (`app/Actions`, `app/Support` y `app/Rules`) | 1.362 de 1.363 líneas, según `clover.xml` |
| Recorrido de la demo, en el orden del guion y sin internet | Pasos 1 a 16 correctos, con SQLite y con MySQL 8.4, sin errores en el navegador |
| Instalación desde cero, siguiendo el README | Correcta, desde la descarga de GitHub hasta el ingreso |
| Accesos sin permiso: sin sesión, estudiante ajeno, otra carrera y archivo directo | Los cuatro casos de RNF_04, bloqueados |
| Archivos que no son PDF, incluso con extensión `.pdf` | Rechazados |
| Diagrama entidad-relación contra la base de datos | Coinciden las 28 tablas, todas sus columnas y las 40 relaciones |

**No se verificó:** el envío real por Microsoft Graph ni los tiempos con personas hablando.
