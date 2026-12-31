# Cambios por versión

## 0.5.0

Basada en **Snipe-IT v8.8.6**.

### Seguridad

- Las personas limitadas a una ubicación podían abrir y cambiar devoluciones de personas de otras ubicaciones. Ahora solo ven las devoluciones de sus ubicaciones.
- Livewire 4.4.14 corrige un problema crítico que permitía ejecutar código en el servidor a una persona con sesión iniciada y permiso para importar o para editar campos personalizados.
- Actualizamos las librerías del inicio de sesión con SAML. En las instalaciones con SAML activado, alguien sin cuenta podía enviar una respuesta preparada que dejaba el servidor ocupado.
- Actualizamos los paquetes que manejan correos, imágenes SVG, textos con formato y hojas de cálculo con sus últimas correcciones de seguridad.
- Las contraseñas generadas usan los números aleatorios seguros del navegador.
- La confirmación para eliminar solo acepta direcciones de esta aplicación.
- El comando que elimina firmas y PDF de políticas antiguos se detiene al responder que no. Antes los eliminaba igual.
- La caché ya no reconstruye objetos de PHP, lo que cierra una forma de ejecutar código con una entrada falsificada.
- Las personas limitadas a una ubicación podían asignar componentes a activos de otras ubicaciones por la API. Ya no pueden.
- Entregar una segunda unidad de una categoría pide ahora motivo y ticket en todas partes: la asignación en bloque de accesorios, la atención de solicitudes y las herramientas de IA lo omitían.

### Más rápida y liviana

- Las páginas con tablas descargan 0,5 MB de código en vez de 3,3 MB. Las herramientas para exportar a Excel o PDF se descargan la primera vez que se usan.
- Quitamos lo que ya no se usaba: paquetes sin uso, instaladores del Snipe-IT original, imágenes de Docker alternativas, soporte para Internet Explorer 8 y textos sin uso.

### Correcciones

- En las instalaciones con `DB_CONNECTION=mariadb` no se podían crear clientes de la API ni se guardaba quién los aprobaba. Al actualizar se reparan ambas cosas.
- En los servidores instalados desde cero, Configuración → OAuth fallaba con un error y las claves de API de cada persona no aparecían en la lista. Al actualizar se repara y las claves que ya existen siguen funcionando.
- `snipe-it-workspace update` sigue la versión publicada aunque se haya reemplazado su historial en GitHub. Si el servidor tiene cambios propios, se detiene antes de tocar nada y dice qué hacer.
- Cuando varias personas registraban elementos al mismo tiempo, algunas recibían un error y un aviso falso de que el elemento se había guardado con otra placa. Ahora los registros toman el número por turnos, y el aviso solo aparece si el elemento se guardó.
- Dos personas que registraban la devolución del mismo elemento a la vez podían dejarlo en dos devoluciones abiertas.
- Guardar justo después de vaciar la caché podía fallar con un error 500 si entraban varias personas a la vez.
- `snipe-it-workspace logs` muestra también los errores de la aplicación, y los registros ya no crecen sin límite.

#### Copias de seguridad y restauración

- Restaurar una copia con la opción de vaciar primero la base de datos podía destruirla. Ahora la aplicación queda en mantenimiento mientras restaura, y una restauración que falla vuelve a poner los datos anteriores.

#### Importación

- Una importación cambia solo lo que dice el archivo: actualizar por ID ya no cambia las placas, las celdas vacías conservan los campos personalizados y las filas que no se pudieron guardar se informan como fallidas.
- El CSV de activos nuevos rechaza precios ilegibles y archivos con una comilla sin cerrar, y ya no numera más allá del límite.

#### Activos y placas

- Guardar varios elementos a la vez, por la API o con una placa escrita a mano, podía crear dos veces la misma placa.
- Editar un activo e ingresarlo al mismo tiempo dejaba en el historial solo una parte de los cambios.
- Un activo con un envío abierto, o con otros activos asignados, ya no se puede eliminar. Dos activos ya no se pueden asignar el uno al otro.
- La asignación en bloque y el cambio de ubicaciones en bloque se aplican a todo o a nada, y dicen por qué.
- Clonar un elemento que está por completar ya no falla.

#### Devoluciones, envíos y personas

- Corregimos devoluciones que podían quedar abiertas para siempre, quedar canceladas y recibidas a la vez, o no llegar nunca a la bodega del proveedor.
- Fusionar, eliminar y editar personas en bloque conserva el historial, los jefes y los elementos que tienen.
- No se puede eliminar una persona con un envío abierto, ni sacarla de una compañía mientras tenga activos de ella.
- Un código de idioma desconocido ya no deja una cuenta sin poder abrir ninguna página.

#### Otros elementos y ajustes

- Una cantidad vacía ya no puede dejar el inventario en cero, y no se puede eliminar una bodega con existencias.
- Las licencias rechazan fechas imposibles, las vencidas no se pueden asignar por la API y los puestos gastados siguen gastados.
- Un campo personalizado cifrado vacío ya no impide que otras personas guarden el activo.
- Valores enormes en los ajustes ya no pueden impedir crear activos.
- Muchas correcciones menores: mensajes claros en lugar de errores del servidor o claves de texto sin traducir.

### Por dentro

- Pasamos a Laravel 13, que recibe correcciones de seguridad hasta marzo de 2028.

## 0.4.0

Basada en **Snipe-IT v8.8.6**.

### Placas por ubicación

- Las placas nuevas pueden ser `XX-LL-PP-KKK`, por ejemplo `CA-NC-LP-001`: estado, ubicación, tipo y número. Cada tipo tiene sus propios números en cada ubicación, así que varias personas pueden registrar elementos al mismo tiempo.
- Los códigos son parte de las ubicaciones que ya tienes: cada una puede llevar un código para sus placas, aparte de su nombre. Actualizar no cambia ninguna ubicación.
- Las placas existentes no cambian al actualizar. *Pasar a placas por ubicación* las actualiza todas a la vez, conservando los números o empezando de nuevo en 001, después de una vista previa y una copia de seguridad.
- Cada elemento conserva su placa anterior, que se puede seguir buscando y escaneando.
- La guía de placas explica el formato nuevo, muestra los códigos en uso y enseña a los administradores los pasos para pasar a él. La sugerencia desaparece cuando el formato nuevo está en uso, y antes de eso se puede ocultar.
- Pasar a placas por ubicación es definitivo y pide confirmación. Desde ese momento ningún elemento puede recibir una placa en el formato anterior; la única forma de volver es restaurar una copia de seguridad anterior.
- El sistema operativo de un computador ahora es un campo propio.

### Agregar elementos

- El formulario de un activo nuevo muestra solo los campos básicos. La asignación, la compra, el envío, el reemplazo, la foto y los demás detalles se agregan en cada elemento cuando hacen falta.
- *Agregar en bloque* registra activos fijos en una ubicación solo con su tipo y cantidad. Reciben su placa de inmediato y esperan en *Por completar*. La lista y el formulario dicen qué falta, y un elemento se puede guardar con una parte hasta que esté completo.
- *Importar desde CSV* agrega activos con una plantilla que indica las columnas obligatorias y opcionales. Nunca cambia lo que ya existe: las filas repetidas se omiten, y no se guarda nada si algo falla.
- Las notas tienen su propio lugar en el formulario y en la página del elemento.

### Nueva imagen

- Rediseñamos la lista de activos, la página de cada elemento y su historial, en modo claro y oscuro.
- La lista se puede filtrar por varios estados y varias ubicaciones.
- Los activos fijos tienen su propia página y no aparecen en la lista general, con un interruptor para incluirlos.
- La persona o la ubicación que tiene un elemento enlaza a todo lo que tiene asignado.

### Configuración

- Las solicitudes de elementos se pueden desactivar cuando se manejan en otra plataforma.

### Correcciones

- Actualizamos league/commonmark a 2.11.1 para corregir un problema de seguridad en el formato de textos.
- Se pueden cargar archivos de hasta 100 MB en vez de 2 MB, para poder restaurar una copia de seguridad descargada. `PHP_UPLOAD_LIMIT` lo cambia.
- La copia que se hace antes de actualizar llega de inmediato a la carpeta Documentos.
- El reemplazo obligatorio se puede desactivar al editar un activo, sin pedir una fecha.
- Al editar un activo cuyo modelo exige número de serie, dejarlo vacío ya no descarta los demás cambios.

## 0.3.4

Basada en **Snipe-IT v8.8.6**.

- Actualizamos phpseclib a 3.0.60, jmespath a 2.9.4, sodium_compat a 1.25.6 y PapaParse a 5.7.2 para corregir problemas de seguridad en la verificación de certificados, el cifrado, los archivos temporales y la lectura de CSV.
- Corregimos el número de la placa que no avanzaba cuando dos personas armaban la misma: el segundo elemento toma ahora el siguiente número libre en vez de ser rechazado.
- Al agregar varios elementos a la vez, sus placas siguen a la primera, también en las filas agregadas antes de armarla y al quitar una fila intermedia.

## 0.3.3

Basada en **Snipe-IT v8.8.6**.

- Actualizamos nueve componentes de Symfony a 7.4.27 para corregir problemas de seguridad en el manejo de solicitudes, la caché y el procesamiento de correos.
- Actualizamos Guzzle a 7.19.1 y PSR-7 a 2.13.8 para impedir que una solicitud entrante desvíe conexiones HTTP a través de un servidor ajeno en las configuraciones de PHP afectadas.

## 0.3.2

Basada en **Snipe-IT v8.8.6**. Esto es todo lo que Snipe-IT Workspace le agrega:

### Placas de activos

- Placas `XX-KKK-PP[-TTT]` formadas por la ubicación, el tipo y, en los computadores, el sistema operativo. El armador sugiere los códigos de ubicación que ya se usan.
- Un único consecutivo `KKK` en todo el inventario, que nunca se repite aunque dos personas guarden al mismo tiempo.
- Los tipos de placa se administran desde Configuraciones. Al renombrar un código se actualizan todas las placas que lo usan y el cambio queda en el historial de cada elemento.
- La placa aparece primero en títulos, listados, asignaciones, búsquedas y etiquetas.

### Asignaciones

- Se asigna una unidad con placa a la vez.
- Las asignaciones duplicadas requieren un motivo y un ticket y, en las categorías elegidas, aprobación y evidencia. Tienen su propia página.

### Bodegas e inventario

- La vista Bodegas incluye gráficos de existencias, búsqueda, exportación a CSV y filtros para bodegas propias y externas.
- Los accesorios devueltos conservan su bodega, y al asignarlos se elige de cuál salen. Al ingresar un activo se pregunta dónde se guardará.
- Los estados distinguen entre equipos listos, en revisión, pendientes de configuración, en reparación, dañados o retirados.

### Envíos y devoluciones

- Envíos a personal remoto con transportadora, guía, entrega estimada, aprobación de compra, barra de avance y seguimiento de atrasos.
- Las devoluciones por terminación o cambio cargan solas los artículos de la persona. Cada uno va a una bodega propia o a un proveedor externo.
- Cada paso se registra con su fecha y se puede deshacer cuando está permitido. Las devoluciones sin avance generan una alerta.

### Etiquetas y PDF

- Etiquetas con placa, modelo, empresa y número de serie, y códigos dibujados con su tamaño exacto. Las etiquetas y las actas de aceptación usan TCPDF 7.

### Alertas, navegación y otras funciones

- Interfaz rediseñada en español e inglés, con la lista *Requiere atención*, búsqueda global y *Centro de ayuda*.
- Correo diario con el resumen de pendientes, y correo de salida configurable desde Configuraciones con guías para los principales proveedores.
- Fechas obligatorias de reemplazo, informes de daños, informe de actividad configurable, módulos que se pueden desactivar o renombrar y grupos de permisos limitados a una ubicación.

### Copias de seguridad y recuperación

- Copias cada 6 horas, también en una carpeta de Documentos.
- Copias cifradas opcionales en Amazon S3, almacenamiento compatible con S3 o Google Drive, verificadas después de subirlas.
- Las restauraciones comprueban la copia completa antes de modificar los datos y no pueden coincidir con otra copia en curso.

### Seguridad

- Solo los superadministradores pueden abrir *Copias en la nube* y *Correo*, con contraseña y código de doble factor en cada visita.
- Las instalaciones nuevas exigen doble factor a los superadministradores, cifran los datos de sesión y escuchan solo en la interfaz local.
- Las librerías de PHP y JavaScript incluyen las correcciones de seguridad publicadas hasta esta fecha. El inicio de sesión con SAML rechaza las respuestas cifradas con llaves RSA-1.5; si un proveedor de identidad antiguo todavía las necesita, agregue `security.allowRSA15KeyTransport=1` en la configuración personalizada de SAML.

### Instalación y actualizaciones

- Instalación en Ubuntu con un solo comando y administración con `snipe-it-workspace`.
- Ubuntu 24.04, PHP 8.3 y MariaDB 11.4.14. Las actualizaciones guardan antes una copia de los datos y comprueban que la aplicación responda.
