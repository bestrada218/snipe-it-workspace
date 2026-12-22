# Ubicaciones e inventario

Cómo se organizan las ubicaciones, qué es una bodega, cómo se activan y renombran los módulos de inventario y cómo se limita un grupo a una ubicación.

## Ubicaciones en jerarquía

Las ubicaciones se pueden organizar en una jerarquía, por ejemplo **región → sede → bodega**. Cada ubicación puede tener una **ubicación padre**. [Configuraciones → Ubicaciones](route:locations.index)

Esta jerarquía se usa en varios lugares:

- Las [placas](help:asset-tags) empiezan por el código de un estado y el de una ubicación dentro de él. Cada ubicación tiene un campo para su código, aparte de su nombre.
- Si guardas una [devolución](help:returns) en una bodega propia, elige una ubicación habilitada del nivel más bajo.
- Un grupo limitado a una ubicación también ve las ubicaciones que dependen de ella.

## Bodegas

Al editar una ubicación, la casilla **Bodega / almacenamiento** la marca como bodega o cuarto de almacenamiento. Lo que esté en una bodega se considera **guardado**, no **instalado en uso**.

Un activo fijo puede estar instalado en una sede o guardado en una bodega. Los módulos por ubicación muestran los activos instalados por separado del inventario en bodega.

La ubicación de la bodega del proveedor externo, para las devoluciones, debe estar marcada como bodega.

## Agregar activos fijos en bloque

[Agregar en bloque](route:hardware.batch.create) registra lo que hay instalado en una ubicación sin conocer todavía todos los detalles, por ejemplo 5 cámaras, 3 parlantes y 10 access points:

1. Elige el **estado** y la **ubicación**.
2. Escribe la **cantidad** y elige el **tipo**. Usa **Agregar otro tipo de elemento** para cada clase.
3. Revisa las placas que se crearán y guarda. Se agregan todos los elementos o ninguno.

Aparecen de inmediato en la ubicación y esperan en **Por completar**, que se puede filtrar por ubicación. Lo que se asigna a personas se agrega con **Nuevo activo**.

### Completarlos

Abre un elemento desde **Por completar**. Arriba del formulario aparece lo que falta, y esos campos están marcados con **Falta**:

- El **modelo**, siempre.
- El **número de serie** y los campos personalizados, solo cuando el modelo elegido los exige.

Puedes guardar aunque todavía falten algunos: lo que escribiste se conserva y el elemento sigue en la lista. Sale de ella cuando no falta nada.

## Importar activos desde un CSV

[Importar desde CSV](route:hardware.csv.create) agrega muchos activos a la vez:

1. Descarga la plantilla. Los títulos indican qué columnas son **obligatorias** y cuáles **opcionales**.
2. Escribe un activo por fila y guarda el archivo como CSV.
3. Súbelo y revisa el resultado: qué se agregará, qué está repetido y qué tiene errores.
4. Confirma.

**Solo agrega.** Si tienes 10 activos, un archivo con 10 nuevos te deja con 20. Las filas cuya placa o número de serie ya existe se omiten, y los activos existentes nunca cambian. Si algo falla, no se guarda nada. Puedes descargar las filas que no se agregaron, con el motivo, para corregirlas.

## Encontrar activos

- La lista general no muestra los **activos fijos**, que tienen su propia página. Activa **Incluir activos fijos** para ver todo junto.
- **Filtros** permite elegir varios estados y varias ubicaciones. Una ubicación incluye las que están dentro de ella.
- Haz clic en la persona o la ubicación que tiene un elemento para ver todo lo que tiene asignado.

<!-- admin-only -->

## Módulos de inventario

En **Configuraciones → General → Módulos de inventario** un superadministrador puede:

- **Activar o desactivar** cada tipo de inventario (accesorios, consumibles, componentes, licencias…). Al desactivar un módulo se ocultan del menú, pero sus registros se conservan.
- **Renombrar** un módulo con el nombre que use el equipo.

### Módulos por ubicación

En la misma pantalla, **Módulos por ubicación → Añadir un módulo** crea un listado propio en el menú de Inventario, por ejemplo **Activos fijos**:

| Campo | Qué hace |
| --- | --- |
| **Nombre** | Cómo aparece en el menú. |
| **Ubicación** | Limita el listado a esa ubicación (y las que dependen de ella). Vacío: todas. |
| **Categorías** | Solo entran activos de esas categorías (por ejemplo televisores y proyectores). Vacío: todos. |

El módulo muestra los activos **asignados a una ubicación** que cumplen esas condiciones, sin contar los que están en bodegas.

## Grupos limitados a una ubicación

En la página de administración (el engranaje de arriba a la derecha) → **Grupos**, al editar un grupo, el campo **Alcance por ubicación** limita lo que sus miembros pueden ver y hacer a una ubicación y las que dependen de ella.

- Déjalo vacío para no limitar por ubicación.
- Los permisos del grupo (ver, crear, asignar…) se definen abajo, como siempre.
- Si alguien intenta elegir una ubicación fuera de su alcance, el sistema lo rechaza.

<!-- end-admin-only -->
