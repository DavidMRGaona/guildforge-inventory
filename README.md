# Inventario

Módulo para llevar el inventario de los bienes de la asociación: qué tiene, dónde está, en qué estado, cuánto vale y qué ha pasado con cada bien, con un cierre anual que aprueba la asamblea general.

Ayuda a cumplir el artículo 14.1 de la Ley Orgánica 1/2002, reguladora del Derecho de Asociación, que obliga a las asociaciones a efectuar un inventario de sus bienes.

## Requisitos

- El core 3.103.0 o posterior (`^3.103.0`).
- PHP 8.5 o posterior y Laravel 13.
- Filament 5.

## Qué hace

### Bienes

En *Asociación → Inventario*. Cada ficha es una adquisición: lo que se compró, se donó o se fabricó de una vez, con sus unidades, categoría, ubicación, estado, forma y fecha de adquisición, valor por unidad, justificante, valor contable, cargas, foto y notas.

- **Alta** con su movimiento, fechado el día de la adquisición o, si no se sabe, el día del alta.
- **Edición** que anota cada corrección en el historial, con el valor de antes y el de después.
- **Dar de baja**, **Trasladar** y **Ajustar recuento**, cada uno con su fecha, su motivo o su nota. Las unidades de alta nunca cambian.
- **Historial** de movimientos que no se edita ni se borra. Una ficha solo se puede borrar si nunca estuvo en un cierre.
- Filtros por situación, categoría, ubicación, estado, forma de adquisición y datos por completar, y una línea de totales (bienes, unidades, valor y bienes sin valorar) de lo que muestra la lista. Un bien sin valorar nunca cuenta como 0 €.
- Categorías y ubicaciones en *Catálogos*, ordenables y sin nombres repetidos.

### Código de barras

En el alta y en la edición, el campo «Código de barras» acepta EAN-13, EAN-8, UPC-A e ISBN, con la cifra de control comprobada, y lo guarda normalizado (un ISBN-10 como ISBN-13). Se escribe, se pasa con un lector USB o Bluetooth o se lee con la cámara con «Escanear». La cámara solo se permite en esas dos páginas, y el navegador pide permiso.

Si otro bien tiene el mismo código, se ofrece copiar su nombre, categoría, descripción y foto (la foto se comparte). Si es un ISBN, se consulta Open Library para rellenar el título, la autoría y la editorial; la portada se descarga al guardar. Un fallo solo avisa: el bien se guarda igual.

### Cierres

En *Asociación → Inventario → Cierres del inventario*. Cerrar un ejercicio guarda una copia de cada bien tal como estaba al terminar el día elegido, con una vista previa antes de cerrar. Solo puede haber un cierre sin aprobar a la vez; mientras lo esté, se puede reabrir para corregir y volver a cerrar. Aprobarlo anota la fecha de la asamblea y el acta, y es irreversible: pide doble confirmación.

Desde que se cierra, aprobado o no, los movimientos y las altas a mano tienen que llevar una fecha posterior a la del cierre, para que la copia y el inventario cuadren.

### Exportación e impresión

La lista de bienes (con sus filtros y su búsqueda) y la copia de cada cierre se exportan a `.xlsx` y `.csv` (UTF-8 con BOM y `;`, para las hojas de cálculo en español). Los textos que empiezan por `=`, `+`, `-` o `@` salen con una comilla delante, para que ninguna hoja los ejecute como fórmula. Cada cierre tiene una hoja imprimible con subtotales por categoría, total general y huecos para la firma de la secretaría y el «Vº Bº» de la presidencia. Las dos cosas funcionan también al impersonar en «Solo mirar».

### Importación

Desde una hoja `.xlsx` o `.csv`, con plantilla descargable y vista previa. Se importa todo o nada: si una fila tiene un error, no se guarda ninguna. Las categorías y ubicaciones que falten se crean, y cada bien entra con un movimiento de importación fechado el día en que se importa.

## Permisos

Ninguno se sugiere para ningún rol: la administración los da en el editor de roles a quien corresponda, por ejemplo a los cargos de la junta directiva.

| Permiso | Qué permite |
|---|---|
| `inventory.view_any` («Ver el inventario») | Ver los bienes, su historial y los cierres; exportarlos e imprimirlos |
| `inventory.manage` («Gestionar el inventario») | Dar de alta, editar, dar de baja, trasladar, ajustar e importar bienes; gestionar categorías y ubicaciones |
| `inventory.close` («Cerrar y aprobar el inventario») | Cerrar un ejercicio, reabrir un cierre sin aprobar y anotar su aprobación |

## Tablas

| Tabla | Qué guarda |
|---|---|
| `inventory_categories` | Categorías |
| `inventory_locations` | Ubicaciones |
| `inventory_items` | Fichas de bienes |
| `inventory_movements` | Historial de cada bien |
| `inventory_closings` | Cierres y su aprobación |
| `inventory_closing_items` | La copia de los bienes de cada cierre |
| `inventory_locks` | Filas que se bloquean para que un cierre y una escritura con fecha nunca se crucen |

## Biblioteca de medios

Las fotos de los bienes y las portadas descargadas se guardan bajo `inventory/` y aparecen en la biblioteca de medios con el origen «Fotos del inventario». Una foto copiada de otra ficha se comparte, y se conserva mientras algún bien la use.

## Límites

- Una ficha tiene como mucho 100.000 unidades, y sus unidades por el valor por unidad no pueden pasar de 9.999.999.999,99 €.
- Una importación admite 2.000 filas y 2 MB como mucho.
- Cada archivo de exportación se genera entero antes de enviarse: con inventarios muy grandes, filtra la lista antes de exportar.
- Las consultas de códigos de barras, portadas incluidas, están limitadas a 20 por minuto y cuenta.

## Privacidad

Solo los ISBN se consultan fuera, en Open Library (`openlibrary.org`, y `covers.openlibrary.org` para las portadas). Se envía únicamente el número, desde el servidor, por https, sin cookies ni datos de la cuenta ni de la asociación. Las respuestas no se guardan en los registros. Los demás códigos no salen del sitio.

## Guías de ayuda

El módulo trae cinco guías para el panel, en la categoría «Inventario», cada una visible solo para quien tiene los permisos que hacen falta:

- `inventory.panel.overview`: cómo funciona, permisos, categorías y ubicaciones.
- `inventory.panel.items`: alta, correcciones, bajas, traslados, ajustes, totales y topes.
- `inventory.panel.barcode`: códigos de barras, lector, cámara y Open Library.
- `inventory.panel.closings`: cerrar, reabrir, aprobar, exportar e imprimir.
- `inventory.panel.import`: importar desde una hoja de cálculo.

Las páginas de bienes, cierres, categorías y ubicaciones tienen en la cabecera el botón de ayuda que abre su guía. Comprueba las guías con `php artisan knowledge:lint --module=inventory`.
