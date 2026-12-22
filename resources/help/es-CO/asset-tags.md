# Placas

Cómo se forma cada placa, cómo se arma al crear un elemento y cómo se administran sus códigos.

## Placas por ubicación: XX-LL-PP-KKK

Cada tipo tiene su propio consecutivo en cada ubicación, así que varias personas pueden registrar elementos al mismo tiempo:

| Parte | Qué es | Ejemplo |
| --- | --- | --- |
| **XX** | Estado, con dos letras. | CA |
| **LL** | Ubicación dentro de ese estado, solo con letras. | NC |
| **PP** | Tipo de elemento. | LP (portátil), AP (access point) |
| **KKK** | Número del elemento entre los de su tipo en esa ubicación. | 001 |

`CA-NC-LP-001` es el portátil 001 de la ubicación NC. `CA-NC-AP-001` (access point 001 de la misma ubicación) y `CA-SJ-LP-001` (portátil 001 de otra ubicación) pueden existir a la vez. La placa completa nunca se repite, sin importar el módulo.

- Al crear un elemento, elige el **estado**, la **ubicación** y el **tipo**. El número se llena solo.
- Si dos personas guardan el mismo número a la vez, quien guarda segundo recibe el siguiente y ve un aviso.
- **Un elemento conserva su placa al cambiar de ubicación.** LL dice dónde se registró; la ficha dice dónde está ahora.
- En los computadores, el sistema operativo tiene su propio campo en la ficha.

Es posible que tu instalación todavía use el formato anterior, descrito abajo. La [guía de placas](route:guide.asset-tags) muestra los códigos en uso y, a los administradores, los pasos para pasar al formato nuevo.

## Formato anterior: XX-KKK-PP-TTT

Cada elemento del inventario lleva una placa única con cuatro partes:

| Parte | Qué es | Ejemplo |
| --- | --- | --- |
| **XX** | Código de dos caracteres de la ubicación. | HQ, BR |
| **KKK** | Consecutivo global de tres dígitos. | 042 |
| **PP** | Tipo de elemento. | LP (portátil), HS (diadema) |
| **TTT** | Sufijo opcional, solo en computadores: el sistema operativo. | W11, MAC, LNX |

Ejemplos: `HQ-042-LP-W11` (portátil con Windows 11 en la sede principal), `BR-105-HS` (diadema en una sucursal, sin sufijo).

La [guía de placas](route:guide.asset-tags) tiene la lista completa de tipos.

## El consecutivo global

- **Un número identifica una sola pieza en todo el inventario**: activos, accesorios, consumibles, componentes y licencias comparten la misma serie. Si existe `HQ-042-LP-W11`, no puede existir `BR-042-HS`.
- El número no se reutiliza, aunque el elemento se borre o cambie de tipo, ubicación o sufijo.
- Si dos personas guardan al mismo tiempo, **nunca reciben el mismo número**: quien guarda segundo recibe el siguiente libre automáticamente y ve un aviso con la placa final.
- La serie llega hasta 999.

## Armar la placa al crear un elemento

En el formulario de creación de cualquier módulo aparece el bloque **Armar la placa**:

1. Elige la **Ubicación (XX)**.
2. Elige el **Tipo (PP)**.
3. Si es un portátil o un escritorio, elige el **Sufijo (TTT)**; en los demás tipos el sufijo está desactivado.
4. El **Consecutivo (KKK)** se llena solo con el siguiente número libre.

La placa se arma arriba sola. **El campo de la placa no se escribe a mano**: así se evitan errores y números repetidos.

### Crear varios activos a la vez

Al crear activos puedes agregar filas para registrar varias unidades del mismo modelo en un solo paso. Cada fila recibe su propio consecutivo (el siguiente libre, y así sucesivamente).

<!-- admin-only -->

## Estados y ubicaciones (XX y LL)

Son las ubicaciones del sistema: hay un solo árbol, en [Ubicaciones](route:locations.index). El nombre de una ubicación y su código para placas son dos campos distintos, y cambiar uno no afecta al otro. Los superadministradores ponen el código en el formulario de cada ubicación:

- **Estado (XX)**: la ubicación más externa que tiene código. Dos letras, por ejemplo CA.
- **Ubicación (LL)**: una ubicación con código dentro de ese estado. Sugerimos dos letras, pero puedes usar las que necesites.
- **Sin código**, una ubicación es solo un lugar, como un país, un piso o una sala.
- **Cambiar un código**, o pasar la ubicación a otro estado: se actualizan todas las placas que lo usan. Vuelve a imprimir esas etiquetas.
- **Dejar de ofrecer** un código lo deja fuera de los elementos nuevos. Un código que usan algunas placas no se puede quitar.

Después elige **XX-LL-PP-KKK** como formato para los elementos nuevos en **Configuraciones → Placas de activos** ([abrir](route:settings.asset_tags.index)). Las placas existentes no cambian, pero la elección es definitiva: después ningún elemento puede recibir una placa en el formato anterior.

## Actualizar las placas existentes

**Configuraciones → Placas de activos → Pasar a placas por ubicación** ([abrir](route:settings.asset_tag_migration.index)) actualiza todas las placas a la vez:

1. Revisa el código sugerido para cada grupo de elementos.
2. Conserva los números actuales o empieza de nuevo en 001 con cada tipo en cada ubicación.
3. Revisa la lista de placas actuales y nuevas.
4. Confirma que el cambio es definitivo. Antes se hace una copia de seguridad, y si falla no cambia nada.
5. Imprime las etiquetas nuevas desde la misma página.

> **Esto no se puede deshacer.** La única forma de volver es restaurar una [copia de seguridad](help:backups) anterior al cambio, y se pierde todo lo registrado después. Las copias viejas se borran con el tiempo: descarga la que se hace en este momento si quieres conservarla.

La sugerencia de pasar al formato nuevo desaparece cuando ya está en uso. Si prefieres seguir con el anterior, elige **Ocultar esta sugerencia**. Puedes volver a mostrarla en **Configuraciones → Placas de activos**.

Las asignaciones, el historial, las notas y los archivos no cambian. La placa anterior de cada elemento se puede seguir buscando y escaneando.

## Tipos de placa (PP)

Los tipos se administran en **Configuraciones → Placas de activos → Tipos de placa (PP)** ([abrir](route:settings.asset_tag_types.index)). También hay un enlace **Administrar tipos** junto al constructor de la placa.

- **Agregar** un tipo nuevo: código de dos letras y nombre. Las filas que dejes vacías se ignoran al guardar.
- **Marcar qué tipos son computadores** (normalmente portátiles y escritorios). Son los que piden el sistema operativo.
- **Renombrar un código**, por ejemplo LP → LT: todas las placas que lo usan se actualizan en todos los módulos y cada elemento guarda el cambio en su historial.

> Un tipo que ya usan algunas placas no se puede quitar. En su lugar, cámbiale el código o el nombre.

## Placas repetidas de datos antiguos

Si se importaron datos con números repetidos, un administrador puede listarlos con el comando `php artisan snipeit:asset-tag-duplicates`. El primer registro de cada número lo conserva y los demás deben corregirse.

<!-- end-admin-only -->
