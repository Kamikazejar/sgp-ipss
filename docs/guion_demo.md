# Guion de la demo del SGP (12 minutos)

La presentación ocupa los primeros 8 minutos (`presentacion/SGP_presentacion.pptx`, con el texto de cada persona en las notas del orador). La demo sigue de inmediato, del minuto 8:00 al 20:00.

Todos los pasos se ejecutaron en este mismo orden el 25-12-2026, en una copia aislada del proyecto con MySQL 8.4, y todos dieron el resultado esperado. Antes de grabar, hagan igual un ensayo completo en el computador de la demo.

## Reparto

| Minuto | Parte | Habla | Tiempo |
|---|---|---|---|
| 0:00 a 2:40 | Diapositivas 1 a 3 | Integrante 1 | 2:40 |
| 2:40 a 5:20 | Diapositivas 4 a 6 | Integrante 2 | 2:40 |
| 5:20 a 8:00 | Diapositivas 7 y 8 | Integrante 3 | 2:40 |
| 8:00 a 12:00 | Pasos 1 a 6: estudiante | Integrante 1 | 4:00 |
| 12:00 a 16:00 | Pasos 7 a 11: Coordinación y Dirección | Integrante 2 | 4:00 |
| 16:00 a 20:00 | Pasos 12 a 17: estudiante y Administración | Integrante 3 | 4:00 |

Cada persona habla 6:40. Los tiempos por paso son una propuesta: ajústenlos ensayando con cronómetro.

## Qué problema resuelve cada parte

| Problema del IPSS | Dónde se ve resuelto |
|---|---|
| Cuesta seguir los documentos y los cambios | Pasos 7, 12 y 13 |
| El estudiante no sabe en qué va su solicitud | Pasos 6, 12 y 13 |
| Los documentos están dispersos | Pasos 5 y 7 |
| La revisión es lenta y desordenada | Pasos 7, 8, 10 y 11 |
| Hay que armar los equipos del Taller | Paso 9 |
| Hay que emitir la carta con el seguro escolar | Pasos 10 y 16 |
| Cada persona debe ver solo lo suyo | Pasos 7, 14 y 15 |

## Preparación

**El día anterior**

1. Elijan **un solo computador** para toda la demo. La solicitud que se crea en el paso 5 existe solo en la base de datos de ese equipo. Quien lo tiene comparte pantalla y maneja el mouse; los demás hablan.
2. Creen cinco perfiles en Chrome, sin cuenta de Google, para no cerrar sesión durante la demo. En cada uno, desactiven el autocompletado y el aviso de guardar contraseñas: podrían mostrar datos personales reales.
3. Hagan un ensayo completo y grábenlo. Esa grabación es el mejor plan B.

| Ventana | Cuenta | Para qué |
|---|---|---|
| A. Elisa | Se crea en el paso 1: `est57@estudiante.ipss.cl` | Estudiante nueva |
| B. Coordinación | `coordinacion.prueba@ipss.cl` | Revisar y armar equipos |
| C. Dirección | `direccion.prueba@ipss.cl` | Aprobar y rechazar |
| D. Benjamín | `est08@estudiante.ipss.cl` | Responder una corrección |
| E. Administración | `administracion.prueba@ipss.cl` | Funcionarios, roles y configuración |

La contraseña de prueba está en el README, sección 12.1. No la lean en voz alta ni la muestren.

**El mismo día, antes de grabar**

1. Carguen los datos de prueba:

   ```powershell
   php artisan sgp:datos-prueba
   ```

   **Este comando borra la base de datos y los archivos subidos de ese computador.** También muestra la contraseña de prueba, así que cierren esa terminal antes de compartir pantalla. Repítanlo después de cada ensayo: la demo consume los datos.
2. Inicien la aplicación con `php artisan serve` y abran la dirección local que muestra la terminal.
3. Ingresen en las ventanas B, C, D y E pocos minutos antes de empezar. La sesión se cierra tras 30 minutos sin uso.
4. En la ventana B, dejen una segunda pestaña abierta en la solicitud **2027-T1-00022**. Se usa en el paso 15.
5. Tengan a mano la carpeta `docs/demo/archivos` y el bloque de datos que sigue.

**Datos para copiar** (todos ficticios)

```text
PASO 1
Nombres:            Elisa Belén
Apellido paterno:   Prado
Apellido materno:   Demo
Correo:             est57@estudiante.ipss.cl

PASO 2
RUT:                97.000.057-7
Carrera:            Ingeniería en Informática
Año de ingreso:     2023
Teléfono:           +56 9 7000 0057
Dirección:          Av. Demostración 157
Comuna:             Santiago

PASO 4
RUT empresa:        76.900.001-1
RUT supervisora:    15.900.001-K
Cargo:              Practicante de desarrollo
Inicio y término:   25-01-2027 y 09-04-2027
Funciones:          Desarrollo de módulos web, consultas a bases de datos y pruebas de software.

PASO 8
Corrección:         El certificado de antigüedad no se lee completo. Súbelo de nuevo en una sola página.

PASO 11
Motivo:             Las boletas adjuntas no acreditan ventas relacionadas con la carrera.

PASO 14
Correo:             coordinacion.demo@ipss.cl
Nombre:             Lorena Campos Demo

PASO 16
Segunda firma:      Paula Contreras Vidal, Coordinadora Académica
```

Las fechas del paso 4 calzan con el periodo si cargan los datos hasta el 28-12-2026. Por cada semana posterior (desde el 29-12, desde el 05-01), sumen 7 días a ambas.

---

## Integrante 1: la estudiante (8:00 a 12:00)

### Paso 1. Crear la cuenta (0:35)

- **Ventana:** A, en la pantalla de ingreso.
- **Hacer:** presionar **Regístrate**, llenar los datos y presionar **Crear cuenta**.
- **Resultado esperado:** se abre «Completa tu perfil de estudiante».

> Empezamos como una estudiante que entra por primera vez. Presiono «Regístrate» y escribo sus datos. El correo debe ser el institucional de estudiante; con otro dominio, el sistema no crea la cuenta. La contraseña se guarda con hash, así que nadie puede leerla. Este registro reemplaza, en local, al ingreso con Microsoft.

### Paso 2. Completar el perfil (0:40)

- **Ventana:** A.
- **Hacer:** llenar los datos, presionar **Guardar y continuar** y confirmar con **Sí, es mi carrera**.
- **Resultado esperado:** aparece el panel con «Hola, Elisa Belén».

> Antes de inscribir una práctica hay que completar el perfil. El RUT se revisa con su dígito verificador. La carrera es clave, porque decide quién revisará la solicitud; por eso el sistema pide confirmarla. Si alguien intenta saltarse este paso escribiendo otra dirección, vuelve a esta pantalla.

### Paso 3. Elegir la modalidad (0:25)

- **Ventana:** A.
- **Hacer:** abrir **Nueva inscripción de práctica** y mostrar las cuatro tarjetas. Elegir **Taller de Integración + Práctica Convencional**.
- **Resultado esperado:** se abre el formulario de esa modalidad.

> Este es su panel, con sus solicitudes, su equipo y las plantillas oficiales. Al inscribir aparecen las cuatro modalidades, cada una con sus propios requisitos. Elijo la práctica convencional.

### Paso 4. Llenar el formulario (1:25)

- **Ventana:** A.
- **Hacer:** escribir el RUT de la empresa y esperar a que cargue su nombre. Hacer lo mismo con el RUT de la supervisora. Completar cargo, fechas y funciones.
- **Resultado esperado:** se cargan solos «Soluciones Tecnológicas Demo SpA» y los datos de Carolina Méndez Ruiz.

> Los datos personales ya vienen del perfil. Escribo el RUT de la empresa y, como ya está registrada, se carga su razón social. Con la supervisora pasa lo mismo. Así no se repiten empresas ni personas en la base de datos.
>
> Completo el cargo, las fechas y las funciones, que deben relacionarse con la carrera. Esta modalidad exige 360 horas. La información se revisa dos veces: en el navegador, para ayudar a quien escribe, y en el servidor, que es la revisión que realmente vale.

### Paso 5. Subir el documento y enviar (0:30)

- **Ventana:** A.
- **Hacer:** marcar **No** en título intermedio, subir `ficha-inscripcion-demo.pdf`, marcar la declaración de las 360 horas y presionar **Enviar solicitud**.
- **Resultado esperado:** «Solicitud N.º 2027-T1-00050 enviada correctamente. Estado: Recepcionado».

> Subo la ficha en PDF y declaro que conozco las 360 horas. El servidor comprueba el contenido del archivo, no solo su nombre: un archivo disfrazado de PDF se rechaza. El máximo es de diez megas. Envío la solicitud.

### Paso 6. Estado inicial y comprobante (0:25)

- **Ventana:** A.
- **Hacer:** mostrar el número y el estado. Abrir **Ver e imprimir el comprobante de inscripción**.
- **Resultado esperado:** comprobante con el número, los datos y el requisito de 360 horas.

> La solicitud quedó registrada, con su número y en estado «Recepcionado». Este comprobante se puede imprimir y deja constancia de las 360 horas. Mientras esta solicitud siga en proceso, no se puede enviar otra.

---

## Integrante 2: Coordinación y Dirección (12:00 a 16:00)

### Paso 7. Coordinación toma la solicitud (0:40)

- **Ventana:** B, en **Solicitudes**.
- **Hacer:** buscar `00050` y presionar **Revisar solicitud**. Mostrar los datos y el documento. En el recuadro **Estado**, elegir **En revisión**.
- **Resultado esperado:** «La solicitud quedó «En revisión». Se avisó al estudiante en la plataforma y por correo».

> Ahora estoy en la cuenta de Coordinación académica. Solo veo solicitudes de las carreras que tengo a cargo. Busco la de Elisa por su número: aquí están sus datos, su documento y el historial. La tomo en revisión. Desde «Recepcionado» no se puede aprobar directamente; este paso es obligatorio y le avisa a la estudiante.

### Paso 8. Coordinación pide una corrección (0:40)

- **Ventana:** B.
- **Hacer:** volver a **Solicitudes**, buscar `00028` y abrirla. En **Estado**, elegir **Solicitar corrección**, escribir el comentario y presionar **Enviar**. Cerrar con **Aceptar**.
- **Resultado esperado:** la solicitud queda «Pendiente de estudiante».

> En esta otra solicitud, de convalidación por experiencia, el certificado no se lee bien. No la rechazo: pido una corrección. El comentario es obligatorio y puedo adjuntar una imagen como evidencia. La solicitud pasa a «Pendiente de estudiante». Es distinto de un rechazo, que es definitivo.

### Paso 9. Coordinación arma los equipos (0:40)

- **Ventana:** B, en **Equipos** (periodo T3-2026).
- **Hacer:** mostrar que hay 6 estudiantes sin equipo y presionar **Repartir automáticamente**.
- **Resultado esperado:** «Se ubicó a 6 estudiantes: 3 en equipos que ya existían y 3 en el equipo nuevo Grupo 4».

> Coordinación también arma los equipos de la Clínica Tecnológica. Hay seis estudiantes sin equipo. Presiono «Repartir automáticamente»: el sistema completa los grupos con cupo y crea uno nuevo, de dos a tres integrantes. La única excepción es un cuarto integrante, cuando alguien quedaría solo, y la autoriza Coordinación. Las otras modalidades cursan el Taller en forma individual.

### Paso 10. Dirección aprueba y emite la carta (1:10)

- **Ventana:** C, en **Solicitudes**.
- **Hacer:** buscar `00050` y abrirla. En **Estado**, elegir **Aprobar**. Mostrar que el botón está desactivado, marcar «He revisado todos los datos del estudiante…» y presionar **Aprobar**. Cerrar con **Aceptar** y abrir **Ver e imprimir**.
- **Resultado esperado:** «Aprobación exitosa» y una carta con número correlativo. En la prueba salió la 004/2026; el número depende del año en que graben.

> Ahora estoy en la cuenta de Dirección de carrera. Abro la solicitud de Elisa y elijo «Aprobar». Antes de confirmar debo declarar que revisé los datos, porque se emitirá un documento oficial.
>
> Al aprobar ocurren varias cosas juntas: cambia el estado, queda en el historial quién lo hizo y se emite la carta. Todo va en una misma transacción: si algo falla, no queda una aprobación sin su carta. Después se avisa a la estudiante.
>
> Esta es la carta, con su número, los datos de la estudiante y la constancia del seguro escolar. Una vez emitida, ya no cambia.

### Paso 11. Dirección rechaza con un motivo (0:50)

- **Ventana:** C.
- **Hacer:** buscar `00033` y abrirla. En **Estado**, elegir **Rechazar** y presionar **Rechazar** sin escribir nada. Mostrar el aviso. Escribir el motivo y presionar **Rechazar** otra vez.
- **Resultado esperado:** primero, «Escribe el comentario antes de enviarlo»; después, la solicitud queda «Rechazada».

> Esta solicitud, de convalidación por emprendimiento, no cumple los requisitos. Intento rechazarla sin explicar por qué y el sistema no lo permite: el motivo es obligatorio. Lo escribo y ahora sí queda «Rechazada». El rechazo es definitivo para esta solicitud, pero el estudiante puede presentar una nueva mientras la inscripción siga abierta.

---

## Integrante 3: el estudiante y Administración (16:00 a 20:00)

### Paso 12. La estudiante ve el resultado (0:30)

- **Ventana:** A, en **Inicio**.
- **Hacer:** mostrar el aviso, abrirlo, señalar la carta y bajar hasta **Historial de estados**.
- **Resultado esperado:** aviso «ha cambiado de estado: Aprobada» e historial con tres estados.

> Vuelvo a la cuenta de Elisa. En su inicio tiene un aviso: su solicitud cambió a «Aprobada». La abro y ya puede imprimir su carta. Más abajo está el historial completo, con cada estado, quién lo registró y cuándo. Se entera aquí mismo, sin tener que preguntar.

### Paso 13. El estudiante responde la corrección (0:40)

- **Ventana:** D, en **Inicio**.
- **Hacer:** abrir el aviso, mostrar la observación, subir `certificado-antiguedad-demo.pdf` en **Certificado de antigüedad laboral** y presionar **Enviar respuesta**.
- **Resultado esperado:** «Respuesta enviada con éxito. Tu solicitud volvió a «En revisión»».

> Este es Benjamín, a quien le pidieron la corrección. Ve el comentario completo, sube solo ese documento y responde. La solicitud vuelve a «En revisión» y Coordinación recibe el aviso. El sistema también prepara un correo, que hoy queda en un registro local porque el envío con Microsoft está apagado.

### Paso 14. Administración registra a un funcionario (0:50)

- **Ventana:** E, en **Funcionarios**.
- **Hacer:** presionar **Registrar funcionario**. Llenar correo y nombre, marcar **Coordinación académica** e **Ingeniería en Informática**, escribir la contraseña inicial y presionar **Registrar funcionario**.
- **Resultado esperado:** «Se registró a Lorena Campos Demo».

> Paso a la cuenta de Administración. Aquí se registran los funcionarios. Escribo su correo institucional, su nombre, su rol y las carreras que tendrá a cargo: el rol define lo que puede hacer y la carrera, lo que puede ver. Las cuentas no se borran, se desactivan, para no perder el registro de lo que hicieron.

### Paso 15. Administración cambia un permiso (1:05)

- **Ventanas:** E, en **Roles y permisos**, y B, en la pestaña de la solicitud 00022.
- **Hacer:** en E, desmarcar **Aprobar o rechazar solicitudes** en la columna de Coordinación y presionar **Guardar cambios**. En B, actualizar la página y abrir el recuadro **Estado**. Volver a E, marcar la casilla y guardar.
- **Resultado esperado:** Coordinación solo ve «Solicitar corrección». Al final, el permiso queda como estaba.

> Esta es la tabla de permisos: cada fila es una acción y cada columna, un rol. Le quito a Coordinación el permiso de aprobar o rechazar, y guardo.
>
> En la ventana de Coordinación, la misma solicitud ahora solo permite pedir una corrección. El cambio rige de inmediato, y no es solo el botón: el servidor revisa el permiso en cada petición. Así, el IPSS puede definir quién resuelve sin modificar el código.
>
> Los permisos de Administración son fijos, para que nunca se quede sin acceso. Vuelvo a marcar la casilla y lo dejo como estaba.

### Paso 16. Administración configura la carta (0:40)

- **Ventana:** E, en **Configuración institucional**. Está al final del menú lateral; si no se ve, hay que bajar dentro del menú.
- **Hacer:** mostrar nombre, logo, timbre y firma. Agregar la segunda firma y presionar **Guardar configuración**.
- **Resultado esperado:** «Configuración guardada».

> Estos son los datos de la institución que salen en la carta con el seguro escolar: nombre, ciudad, logo, timbre y firmas. Agrego una segunda firma y guardo. Las próximas cartas saldrán con ella, y las que ya se emitieron no cambian. Cada cambio de Administración queda en una bitácora, con la persona y la fecha.

### Paso 17. Cierre (0:15)

- **Ventana:** cualquiera, o la diapositiva 8.

> Eso es el SGP: una solicitud que empezó con un registro y terminó con su carta, con cada paso guardado. Muchas gracias.

---

## Plan B

La demo **no necesita internet**: se probó con la red externa bloqueada y solo cambia el tipo de letra de la pantalla de ingreso.

| Si falla | Qué hacer |
|---|---|
| El registro (paso 1) | Entrar con `est50@estudiante.ipss.cl`, que ya tiene cuenta pero no perfil. Seguir en el paso 2 con el RUT 97.000.050-K. |
| La cuenta `est57` ya existe | Usar `est58@estudiante.ipss.cl` con el RUT 97.000.058-5, o `est59@estudiante.ipss.cl` con el 97.000.059-3. |
| El envío de la solicitud (paso 5) | En los pasos 7 y 10, usar la solicitud `00021`, que ya está en «Recepcionado». En el paso 12, entrar con `est01@estudiante.ipss.cl`. |
| El correo | Mostrar la captura `13-correo-registro-local.png`. No abran el archivo de registro en pantalla: contiene direcciones internas. |
| La aplicación o el computador | Mostrar las capturas de `docs/demo/capturas` con el mismo texto, o la grabación del ensayo. |

El número de cada captura es el de su paso (`10-carta.png` es del paso 10). El paso 17 no tiene captura.

## Si el docente exige 15 minutos

La rúbrica pide 15 minutos. Estos recortes quitan 1:40 a cada persona y mantienen las partes iguales, de 5:00:

| Persona | Qué se quita | Tiempo |
|---|---|---|
| Integrante 1 | Paso 1 (partir con `est50`) | 0:35 |
| Integrante 1 | Diapositiva 2: mostrar las filas sin leer el segundo párrafo | 0:30 |
| Integrante 1 | Diapositiva 3: resumir el segundo párrafo | 0:20 |
| Integrante 1 | Paso 6: no abrir el comprobante | 0:15 |
| Integrante 2 | Diapositiva 5 | 0:40 |
| Integrante 2 | Paso 9 | 0:40 |
| Integrante 2 | Diapositiva 4: omitir la tarea programada y el permiso de Entra ID | 0:20 |
| Integrante 3 | Paso 14 | 0:50 |
| Integrante 3 | Diapositiva 8: omitir el detalle de las pruebas y los próximos pasos | 0:30 |
| Integrante 3 | Paso 16: mostrar la pantalla sin editarla | 0:20 |
