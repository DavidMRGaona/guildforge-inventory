---
id: inventory.panel.items
title: Dar de alta y mantener los bienes
summary: Crea la ficha de un bien, corrige sus datos, dalo de baja, trasládalo o ajusta su recuento, y lee los totales de la lista.
category: association
audience: panel
order: 20
keywords: [alta, dar de alta, nuevo bien, añadir bien, crear bien, registrar, ficha, editar bien, corregir, corrección, cambiar estado, deteriorado, inservible, baja, dar de baja, rotura, roto, pérdida, perdido, venta, vender, donación, donar, regalar, traslado, trasladar, mover, cambiar de sitio, ubicación, ajustar recuento, recuento, contar, unidades, cantidad, historial, foto, imagen, valor, precio, sin valorar, sin fecha, totales, filtros, buscar, borrar bien, eliminar bien, tope, límite, fecha cerrada]
related: [inventory.panel.overview, inventory.panel.barcode, inventory.panel.import, inventory.panel.closings]
conditions:
  permissions:
    any: ['inventory:inventory.view_any', 'inventory:inventory.manage']
---
Cada bien tiene su ficha, con todo lo que le ha pasado en su historial. Esta guía explica cómo leer la lista y cómo mantener las fichas al día. Para todo lo que no es mirar la lista hace falta el permiso **Gestionar el inventario**.

## La lista y sus totales

En el menú lateral, abre **Asociación** y elige **Inventario**. La lista empieza mostrando los bienes **En vigor**, los que tienen alguna unidad. Puedes buscar por nombre y filtrar por:

- **Situación**: **En vigor**, **Dados de baja** o **Todos**.
- **Categoría**, **Ubicación**, **Estado** y **Forma de adquisición**.
- **Datos por completar**: **Sin valorar** (sin valor por unidad) o **Sin fecha** (sin fecha de adquisición).

Debajo del título, una línea resume lo que muestra la lista con sus filtros y su búsqueda: cuántos bienes y unidades hay, su valor y cuántos están sin valorar. El valor suma las unidades en vigor por su valor por unidad.

> [!IMPORTANT]
> Un bien sin valorar nunca cuenta como 0 €: no entra en el valor y se cuenta aparte, como "3 sin valorar". Así se sabe que el total está incompleto. Usa el filtro **Sin valorar** para encontrarlos y completa el valor en cuanto lo sepas.

En pantallas estrechas algunas columnas se ocultan: **Ver detalles**, en el menú **⋯** de cada fila, las muestra todas.

## Importar y exportar la lista

- **Importar** (con **Gestionar el inventario**) da de alta de una vez los bienes de una hoja de cálculo. Lo explica la guía "Importar el inventario desde una hoja de cálculo".
- **Exportar** (con **Ver el inventario**, pero con solo **Gestionar el inventario** no aparece) descarga en `.xlsx` o `.csv` lo que muestra la lista, con sus filtros y su búsqueda. Lo explica la guía "Cerrar, aprobar, exportar e imprimir el inventario".

## Dar de alta un bien

1. En la lista, pulsa **Crear bien**.
2. En **Bien**, escribe el **Nombre** y, si quieres, la **Descripción**. Si tiene **Código de barras**, puedes leerlo para rellenar el resto: lo explica la guía "Leer códigos de barras".
3. Elige la **Categoría** y la **Ubicación** donde se guarda.
4. En **Unidades**, pon cuántas unidades iguales se adquirieron a la vez, y elige su **Estado**: **Bueno**, **Deteriorado** o **Inservible**.
5. En **Adquisición y valor**, elige la **Forma de adquisición** (**Compra**, **Donación** o **Fabricación propia**) y rellena lo que sepas: **Fecha de adquisición**, **Valor por unidad**, **Justificante** (el número de factura o del acta de donación), **Valor contable** si la asociación lleva contabilidad, y **Cargas** si pesa alguna sobre el bien.
6. En **Foto y notas**, añade una **Foto** si quieres y las **Notas** que hagan falta.
7. Pulsa **Crear**.

El bien queda con todas sus unidades en vigor y su historial empieza con un movimiento de **Alta**, fechado el día de la adquisición o, si no se sabe, el día de hoy.

> [!TIP]
> Si no sabes la fecha o el valor, déjalos vacíos y complétalos cuando los sepas. Un valor inventado se confunde con uno real. Un hueco se ve en los filtros.

Para la **Foto** puedes subir una imagen JPEG, PNG o WebP, o hacerla con la cámara del móvil. El navegador la reduce solo antes de subirla (2000 píxeles por el lado mayor, sin recortarla), así que una foto del móvil no suele pasar de los 5 MB que admite el campo. La foto se sube en cada ficha, o se copia de otra con el mismo código de barras y no se elige de la biblioteca de medios, y las fotos del inventario tampoco aparecen allí.

Una foto que deja de usarse se borra para que no ocupe espacio: la que sustituyes por otra, la que quitas de la ficha, la de un bien que se borra y la que subes para un bien que al final no se guarda (entonces el aviso te pide que la vuelvas a subir). Si dos fichas comparten la foto, se borra cuando la deja la última. Se conserva mientras cualquier parte del sitio la use, también un módulo deshabilitado.

## Corregir los datos de un bien

1. En la lista, pulsa en el bien o abre el menú **⋯** de su fila y elige **Editar**.
2. Cambia lo que necesites.
3. Pulsa **Guardar cambios**.

Cada vez que guardas, el historial anota qué cambió, con el valor de antes y el de después: un **Cambio de estado** si solo cambió el **Estado**, o una **Corrección** en los demás casos. Si no cambió nada, no se anota nada. Para ver el historial, pulsa **Ver historial** en la ficha o en el menú **⋯** de la fila.

La ubicación y las unidades no se cambian aquí: la ficha las muestra, pero solo cambian con **Dar de baja**, **Trasladar** o **Ajustar recuento**.

## Dar de baja unidades

Cuando un bien se rompe, se pierde, se vende o se dona a otra entidad, se da de baja. Las unidades dadas de baja dejan de contar en el inventario, pero quedan en el historial.

1. En la ficha del bien, abre el menú **Movimientos** y pulsa **Dar de baja**. También está en el menú **⋯** de su fila.
2. En **Unidades**, pon cuántas se dan de baja. Empieza con todas las que están en vigor.
3. Elige el **Motivo**: **Rotura**, **Pérdida**, **Venta**, **Donación a otra entidad** u **Otro**. Con **Otro**, la **Nota** es obligatoria.
4. Revisa la **Fecha**: empieza en hoy, pero puedes poner el día en que pasó.
5. Si das de baja todas las unidades, marca **Entiendo que se dan de baja todas las unidades y el bien solo queda en el historial**.
6. Pulsa **Dar de baja**.

Un bien sin unidades en vigor sale de la lista **En vigor** y aparece en **Dados de baja**.

## Trasladar un bien

1. En la ficha del bien, abre **Movimientos** y pulsa **Trasladar**.
2. Elige la **Nueva ubicación**, revisa la **Fecha** y añade una **Nota** si quieres.
3. Pulsa **Trasladar**.

Se trasladan todas las unidades. Para llevar solo algunas a otro sitio, da de baja las que se van y da de alta otra ficha con ellas en la nueva ubicación.

## Ajustar el recuento

Si al contar no salen las unidades que constan, o se escribió mal la cantidad, ajústala:

1. En la ficha del bien, abre **Movimientos** y pulsa **Ajustar recuento**.
2. En **Unidades que hay**, pon las que hay de verdad, más o menos que las que constan.
3. Revisa la **Fecha** y explica en la **Nota**, que es obligatoria, por qué no cuadraba.
4. Pulsa **Ajustar**.

Las unidades con que se dio de alta no cambian: el historial guarda la diferencia. Si no queda ninguna unidad, no ajustes a 0: da el bien de baja.

**Dar de baja**, **Trasladar** y **Ajustar recuento** solo aparecen mientras el bien tiene alguna unidad en vigor.

## Borrar una ficha

**Borrar** es solo para una ficha creada por error: borra el bien, su foto y todo su historial para siempre, y hay que marcar **Entiendo que no se puede deshacer**. Un bien que estuvo en algún cierre del inventario no se puede borrar y no muestra el botón: si ya no se tiene, dalo de baja.

## Topes de una ficha

- Una ficha tiene como mucho 100.000 unidades.
- Las unidades por el **Valor por unidad** no pueden pasar de 9.999.999.999,99 €. Si las pasan, el campo dice cuál es el valor por unidad más alto para esas unidades, o el recuento cuántas unidades caben con ese valor.

## Fechas después de un cierre

Cuando el inventario se cierra a una fecha, lo copiado y lo que dice el inventario tienen que cuadrar. Desde ese momento, esté o no aprobado el cierre:

- Las bajas, los traslados y los ajustes de recuento tienen que llevar una fecha posterior a la del cierre.
- Un bien dado de alta a mano no puede llevar una **Fecha de adquisición** igual o anterior a la del cierre. La importación sí admite fechas anteriores.

Si descubres tarde algo que pasó antes del cierre, anótalo con el día en que lo descubres y cuéntalo en la nota. Para un bien olvidado, deja la fecha de adquisición vacía o pon una posterior, y cuéntalo en las **Notas**. Si el cierre aún no está aprobado, también puedes reabrirlo, corregir y volver a cerrar: lo explica la guía de los cierres.

Corregir la fecha de adquisición de un bien que ya existe sí está permitido, con cualquier día que no sea posterior a hoy: los cierres guardan la copia que hicieron.

## Si algo no sale bien

- **"No hay tantas unidades en vigor"**: otra persona acaba de cambiar las unidades. Cierra el diálogo y vuelve a abrirlo.
- **"El inventario está cerrado a…"**: la fecha es igual o anterior al último cierre. Mira el apartado "Fechas después de un cierre".
- **"No se ha guardado: revisa los datos"**: puede que la categoría o la ubicación elegida se haya borrado mientras tanto. Elige otra y vuelve a guardar.
- **No encuentras un bien**: comprueba el filtro **Situación**. Empieza en **En vigor**, así que los dados de baja no salen.

[[action:filament.admin.resources.inventario.create|Dar de alta un bien|if=inventory:inventory.manage]]
[[action:filament.admin.resources.inventario.index|Ver el inventario|if=inventory:inventory.view_any]]
