# Inventario

Módulo para llevar el inventario de los bienes de la asociación: qué tiene, dónde está, en qué estado, cuánto vale y qué ha pasado con cada bien, con un cierre anual que aprueba la asamblea general.

Ayuda a cumplir el artículo 14.1 de la Ley Orgánica 1/2002, reguladora del Derecho de Asociación, que obliga a las asociaciones a efectuar un inventario de sus bienes.

## Requisitos

- GuildForge core `^3.132.0` (título de las hojas de cálculo escapado; antes, textos de los módulos en la política de privacidad; antes, protección de los textos exportados contra fórmulas; antes, contrato de datos personales y lector de códigos de barras cargado con los scripts del panel del core)
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

## Instalación

1. Descarga `inventory-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-inventory` en GitHub.
2. En el panel, activa el modo mantenimiento (**Sistema → Configuración → Configuración del sitio** → pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar**, sube el ZIP y pulsa **Instalar / actualizar**.
4. Pulsa **Habilitar** en el módulo: la primera vez ejecuta sus migraciones.
5. Desactiva el modo mantenimiento.
6. Da los permisos en el editor de roles (ver «Permisos»): ninguno tiene rol por defecto.

Las versiones nuevas se aplican desde **Actualizaciones de módulos** (también con el modo mantenimiento activo) o con `php artisan module:update inventory`.

### En desarrollo

Con el repositorio clonado en `src/modules/inventory`, desde `src/`:

```bash
php artisan module:discover
php artisan module:enable inventory
```

El script del lector de códigos de barras (`resources/js/panel/`) se compila con las herramientas del core; en las releases lo compila el CI y va dentro del ZIP.

## Qué hace

### Bienes

En *Asociación → Inventario*. Cada ficha es una adquisición: lo que se compró, se donó o se fabricó de una vez, con sus unidades, categoría, ubicación, estado, forma y fecha de adquisición, valor por unidad, justificante, valor contable, cargas, foto y notas.

- **Alta** con su movimiento, fechado el día de la adquisición o, si no se sabe, el día del alta.
- **Edición** que anota cada corrección en el historial, con el valor de antes y el de después.
- **Dar de baja**, **Trasladar** y **Ajustar recuento**, cada uno con su fecha, su motivo o su nota. Las unidades de alta nunca cambian.
- **Historial** de movimientos que no se edita ni se borra. Una ficha solo se puede borrar si no está en ningún cierre.
- Filtros por situación, categoría, ubicación, estado, forma de adquisición y datos por completar, y una línea de totales (bienes, unidades, valor y bienes sin valorar) de lo que muestra la lista. Un bien sin valorar nunca cuenta como 0 €.
- Categorías y ubicaciones en *Catálogos*, ordenables y sin nombres repetidos.

### Código de barras

En el alta y en la edición, el campo «Código de barras» acepta EAN-13, EAN-8, UPC-A e ISBN, con la cifra de control comprobada, y lo guarda normalizado (un ISBN-10 como ISBN-13). Se escribe, se pasa con un lector USB o Bluetooth o se lee con la cámara con «Escanear». La cámara solo se permite en esas dos páginas, y el navegador pide permiso.

Si otro bien tiene el mismo código, se ofrece copiar su nombre, categoría, descripción y foto (la foto se comparte). Si es un ISBN, se consulta Open Library para rellenar el título, la autoría y la editorial; la portada se descarga al guardar. Un fallo solo avisa: el bien se guarda igual.

### Cierres

En *Asociación → Inventario → Cierres del inventario*. Cerrar un ejercicio guarda una copia de cada bien, con una vista previa antes de cerrar: las unidades y la ubicación se reconstruyen como estaban al terminar el día elegido; el resto (estado, valor, categoría, descripción, fecha de adquisición, justificante…) se copia como está al cerrar. Solo puede haber un cierre sin aprobar a la vez; mientras lo esté, se puede reabrir para corregir y volver a cerrar. Aprobarlo anota la fecha de la asamblea y el acta, y es irreversible: pide doble confirmación.

Desde que se cierra, aprobado o no, los movimientos y las altas a mano tienen que llevar una fecha posterior a la del cierre, para que la copia y el inventario cuadren.

### Exportación e impresión

La lista de bienes (con sus filtros y su búsqueda) y la copia de cada cierre se exportan a `.xlsx` y `.csv` (UTF-8 con BOM y `;`, para las hojas de cálculo en español). Los textos que empiezan por `=`, `+`, `-` o `@` salen con una comilla delante, para que ninguna hoja los ejecute como fórmula. En el `.csv` también la lleva lo que sigue a una coma, un punto y coma, un tabulador o un salto de línea, por si alguien lo abre con otro separador. Cada cierre tiene una hoja imprimible con subtotales por categoría, total general y huecos para la firma de la secretaría y el «Vº Bº» de la presidencia. Las dos cosas funcionan también al impersonar en «Solo mirar».

### Importación

Desde una hoja `.xlsx` o `.csv`, con plantilla descargable y vista previa. Se importa todo o nada: si una fila tiene un error, no se guarda ninguna. Las categorías y ubicaciones que falten se crean, y cada bien entra con un movimiento de importación fechado el día en que se importa.

## Permisos

Ninguno se sugiere para ningún rol: la administración los da en el editor de roles a quien corresponda, por ejemplo a los cargos de la junta directiva.

| Permiso | Qué permite |
|---|---|
| `inventory.view_any` («Ver el inventario») | Ver los bienes, su historial, las categorías, las ubicaciones y los cierres; exportar los bienes y los cierres, e imprimir los cierres |
| `inventory.manage` («Gestionar el inventario») | Dar de alta, editar, dar de baja, trasladar, ajustar, importar y borrar bienes; gestionar categorías y ubicaciones. Deja ver la lista de bienes, pero no exportarla ni ver los cierres |
| `inventory.close` («Cerrar y aprobar el inventario») | Cerrar un ejercicio, reabrir un cierre sin aprobar y anotar su aprobación. Deja ver los cierres, pero no exportarlos ni imprimirlos, ni la lista de bienes |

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

## Fotos y biblioteca de medios

Las fotos de los bienes y las portadas descargadas se guardan bajo `inventory/`, en el disco `images`. La fuente de medios «Fotos del inventario» está oculta, como los avatares del core: la biblioteca de medios no lista esa carpeta, no ofrece sus fotos para reutilizarlas en otros formularios y nunca las borra. El campo «Foto» no tiene «Elegir de la biblioteca»: la foto se sube o se copia de otra ficha con el mismo código de barras, que la comparte.

El módulo borra él mismo la foto que deja de usarse: la sustituida al editar, la quitada de la ficha, la de un bien borrado, y la subida o la portada descargada para un guardado que el servicio rechaza (el campo vuelve a la foto que tenía el bien y un aviso pide subirla otra vez). Solo después de confirmarse el cambio y solo bajo `inventory/`. Una foto compartida se borra cuando la deja el último bien. Se conserva mientras cualquier parte del sitio la use, también un módulo deshabilitado: antes la carpeta se ofrecía para reutilizarla, así que un evento o un anuncio pueden tener una foto del inventario. Para saberlo se pregunta a todas las fuentes de medios activas y al índice de la biblioteca, que guarda también los usos de los módulos deshabilitados. Como el borrado del core, falla cerrado: sin prefijo de medios, o si una fuente no se puede construir o no responde, la foto se conserva. Un cambio deshecho no borra nada y mientras se impersona no se borra nada. Cada foto borrada se anota en el registro con su ruta, y un fallo al borrar se anota con la ruta y la clase del error, sin impedir el guardado. Una imagen de otra carpeta, elegida de la biblioteca con la versión 1.0.0, nunca se borra: la fuente la sigue contando como usada, así que la biblioteca la conserva mientras algún bien la use.

## Límites

- Una ficha tiene como mucho 100.000 unidades, y sus unidades por el valor por unidad no pueden pasar de 9.999.999.999,99 €.
- Una importación admite 2.000 filas y 2 MB como mucho.
- Cada archivo de exportación se genera entero antes de enviarse: con inventarios muy grandes, filtra la lista antes de exportar.
- Las consultas de códigos de barras, portadas incluidas, están limitadas a 20 por minuto y cuenta.

## Privacidad

La fuente `inventory.actions` entrega en la copia de los datos de una persona lo que hizo con su cuenta: los bienes que dio de alta, los movimientos que registró y los cierres que hizo o marcó como aprobados. No entrega notas ni cambios, que son texto sobre los bienes y pueden hablar de otras personas. Al anonimizar no cambia nada: solo queda el identificador de una cuenta que el core anonimiza.

Los textos libres no se buscan. Todos los campos donde se escriben, y el diálogo de importación, piden que no se anoten datos de personas, y los que salen en la copia de otra persona o ya no se pueden cambiar lo dicen. Corregir un nombre ya escrito no lo quita del historial de movimientos ni de un cierre aprobado.

Solo se consulta fuera un ISBN que ninguna ficha tiene ya, en Open Library: los datos del libro en `openlibrary.org` y la portada en `covers.openlibrary.org`, que la sirve desde el Internet Archive (`archive.org` y sus servidores `ia<n>.us.archive.org`). Se envía únicamente el número, desde el servidor, por https, sin cookies ni datos de la cuenta ni de la asociación, y solo a esos hosts: cada redirección se comprueba antes de seguirla. Las respuestas no se guardan en los registros. Los demás códigos no salen del sitio.

La imagen de la cámara se procesa en el navegador y no se envía: al servidor solo llega el código leído.

### Política de privacidad

Lo que la política de privacidad del sitio dice de el inventario está en `src/Infrastructure/Legal/InventoryPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Guías de ayuda

El módulo trae cinco guías para el panel, en la categoría «Inventario», cada una visible solo para quien tiene los permisos que hacen falta:

- `inventory.panel.overview`: cómo funciona, permisos, categorías y ubicaciones.
- `inventory.panel.items`: alta, correcciones, bajas, traslados, ajustes, totales y topes.
- `inventory.panel.barcode`: códigos de barras, lector, cámara y Open Library.
- `inventory.panel.closings`: cerrar, reabrir, aprobar, exportar e imprimir.
- `inventory.panel.import`: importar desde una hoja de cálculo.

Las páginas de bienes, cierres, categorías y ubicaciones tienen en la cabecera el botón de ayuda que abre su guía. Comprueba las guías con `php artisan knowledge:lint --module=inventory`.
