---
id: inventory.panel.overview
title: 'Inventario de bienes: cómo funciona'
summary: Para qué sirve el inventario, qué es cada ficha, quién puede hacer cada cosa y dónde están las categorías, las ubicaciones y los cierres.
category: association
audience: panel
order: 10
featured: true
keywords: [inventario, inventariar, bienes, patrimonio, material, mobiliario, juegos de la asociación, ley de asociaciones, ley orgánica 1/2002, artículo 14, obligación legal, junta directiva, ficha, fichas, permisos, quién puede, categorías, categoria, ubicaciones, ubicacion, almacén, dónde se guarda, catálogos, cómo funciona, introducción, empezar]
related: [inventory.panel.items, inventory.panel.closings, inventory.panel.import, inventory.panel.barcode, core.panel.roles-and-permissions]
conditions:
  permissions:
    any: ['inventory:inventory.view_any', 'inventory:inventory.manage', 'inventory:inventory.close']
---
La Ley Orgánica 1/2002, reguladora del Derecho de Asociación, obliga a toda asociación a efectuar un inventario de sus bienes (artículo 14.1). El inventario de {{site_name}} lleva ese registro: qué bienes tiene la asociación, dónde están, en qué estado, cuánto valen y qué ha pasado con cada uno. Al terminar cada ejercicio guarda una copia que aprueba la asamblea general.

Esta guía explica las piezas y quién puede hacer cada cosa. Las demás guías del inventario entran en el detalle de cada tarea.

## Las piezas

| Pieza | Qué es |
|---|---|
| **Bien** | Una ficha por adquisición: lo que se compró, se donó o se fabricó de una vez. Diez sillas iguales compradas juntas son una ficha con 10 unidades. Si un año después se compran cinco más, son otra ficha. |
| **Movimiento** | Todo lo que le pasa a un bien queda en su historial: el alta, las correcciones, los cambios de estado, las bajas, los traslados, los ajustes de recuento y la importación, con la fecha y quién lo anotó. El historial no se edita ni se borra. Solo desaparece si se borra una ficha creada por error. |
| **Categoría** | Agrupa los bienes: mobiliario, juegos de mesa, material informático… |
| **Ubicación** | Dónde se guarda cada bien: el local, un almacén, un trastero… |
| **Cierre** | La copia del inventario a una fecha, normalmente el último día del ejercicio, que se presenta a la asamblea y queda **Aprobado** cuando ella lo aprueba. |

## Quién hace qué

Ninguno de estos permisos se da solo a ningún rol, tampoco al de edición: la administración los da a cada rol en **Roles**, por ejemplo a los cargos de la junta directiva. La administración los tiene todos.

| Permiso | Qué permite |
|---|---|
| **Ver el inventario** | Ver los bienes, su historial, las categorías, las ubicaciones y los cierres, exportar los bienes y los cierres a una hoja de cálculo e imprimir los cierres |
| **Gestionar el inventario** | Dar de alta, editar, dar de baja, trasladar, ajustar, importar y borrar bienes, y gestionar las categorías y las ubicaciones. Deja ver la lista de bienes, pero no exportarla ni ver los cierres |
| **Cerrar y aprobar el inventario** | Cerrar el inventario de un ejercicio, reabrir un cierre sin aprobar y anotar su aprobación en asamblea. Deja ver los cierres, pero no exportarlos ni imprimirlos, ni la lista de bienes |

> [!TIP]
> Lo más sencillo es dar **Ver el inventario** a todos los roles que trabajen con él y añadir los otros dos solo a quien tenga que cambiar los bienes o cerrar el ejercicio.

## Dónde está cada cosa

- En el menú lateral, el grupo **Asociación** tiene **Inventario**, la lista de bienes, y debajo **Cierres del inventario**. Con solo **Cerrar y aprobar el inventario**, **Cierres del inventario** aparece sola en el grupo **Asociación**.
- Las categorías y las ubicaciones están en el grupo **Catálogos**, como **Categorías de inventario** y **Ubicaciones de inventario**.
- Las fotos de los bienes no aparecen en la **Biblioteca de medios**: se ven en la ficha de cada bien, y la foto que deja de usarse se borra sola.

## Categorías y ubicaciones

Cada bien tiene una categoría y una ubicación, así que conviene crear las dos listas antes de dar de alta el primero. Hace falta el permiso **Gestionar el inventario**.

1. En el menú lateral, abre **Catálogos** y elige **Categorías de inventario** o **Ubicaciones de inventario**.
2. Pulsa **Crear categoría de inventario** o **Crear ubicación de inventario**.
3. Escribe el **Nombre**. A una ubicación puedes añadirle una **Descripción** que ayude a encontrar lo que se guarda allí.
4. Pulsa **Crear**.

No puede haber dos categorías, ni dos ubicaciones, con el mismo nombre.

Para cambiar el orden en que salen en las listas y en los desplegables:

1. En la lista, pulsa **Reordenar registros**. El botón no aparece si hay una búsqueda escrita: bórrala antes.
2. Arrastra las filas al orden que quieras.
3. Pulsa **Terminar de reordenar registros**.

Cambiar el nombre de una categoría o una ubicación no cambia el historial: cada movimiento guarda los nombres que tenían cuando se anotó.

Una categoría o una ubicación solo se puede borrar si ningún bien la usa, tampoco uno dado de baja. Mientras alguno la use, **Borrar** no aparece. Al borrarla tienes que marcar la casilla **Entiendo que no se puede deshacer**.

> [!TIP]
> Si importas el inventario desde una hoja de cálculo, las categorías y las ubicaciones que falten se crean solas.

## Datos de personas

El inventario trata de bienes. No anotes nombres ni datos de contacto de personas en ningún texto: nombre y descripción de bienes y ubicaciones, categorías, justificante, cargas, notas, notas de un movimiento, etiqueta del cierre y acta. Si hace falta decir quién guarda algo, usa el cargo o el sitio, por ejemplo "Secretaría" o "Trastero de la junta".

Quien descarga sus datos ve lo que registró con su cuenta: altas, movimientos y cierres. No ve lo que otras personas hayan escrito de ella en un texto, y eso tampoco se borra al anonimizar su cuenta.

Si encuentras un nombre, corrígelo, pero no desaparece del todo:

- Al corregir un bien, el valor anterior se guarda en su historial.
- Los movimientos conservan el nombre que tenían la ubicación o la categoría cuando se anotaron, y su nota no se puede corregir.
- Un cierre aprobado no se puede cambiar.

Nada de eso se puede editar desde el panel.

## Si algo no sale bien

- **No ves Inventario en el menú**: te falta el permiso **Ver el inventario** o **Gestionar el inventario**. Pídeselo a la administración.
- **No ves Cierres del inventario**: te falta el permiso **Ver el inventario** o **Cerrar y aprobar el inventario**.
- **No aparece Borrar en una categoría o una ubicación**: algún bien la usa, aunque esté dado de baja, porque un bien dado de baja conserva su categoría y su ubicación.

[[action:filament.admin.resources.inventario.index|Ver el inventario|if=inventory:inventory.view_any]]
[[action:filament.admin.resources.categorias-de-inventario.index|Ver las categorías|if=inventory:inventory.manage]]
[[action:filament.admin.resources.ubicaciones-de-inventario.index|Ver las ubicaciones|if=inventory:inventory.manage]]
[[action:filament.admin.resources.cierres-del-inventario.index|Ver los cierres|if=inventory.can_view_closings]]
