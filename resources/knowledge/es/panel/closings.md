---
id: inventory.panel.closings
title: Cerrar, aprobar, exportar e imprimir el inventario
summary: Guarda la copia del inventario de un ejercicio, reábrela si hay que corregir algo, anota su aprobación en asamblea y sácala a una hoja de cálculo o en papel para firmarla.
category: association
audience: panel
order: 40
keywords: [cierre, cierres, cerrar, cerrar el ejercicio, cierre anual, fin de año, ejercicio, copia, reabrir, deshacer cierre, aprobar, aprobación, asamblea, asamblea general, acta, junta, exportar, descargar, excel, xlsx, csv, hoja de cálculo, imprimir, pdf, firmar, firma, secretaría, presidencia, visto bueno, vº bº, fecha cerrada]
related: [inventory.panel.overview, inventory.panel.items, inventory.panel.import]
conditions:
  permissions:
    any: ['inventory:inventory.view_any', 'inventory:inventory.close']
---
Al terminar cada ejercicio, el inventario se cierra: se guarda una copia de los bienes tal como estaban un día concreto, para presentarla a la asamblea general. Cuando la asamblea la aprueba, se anota y la copia queda fija.

Cerrar, reabrir y aprobar necesitan el permiso **Cerrar y aprobar el inventario**. Exportar e imprimir necesitan **Ver el inventario**.

## Cerrar un ejercicio

1. En el menú lateral, abre **Asociación** y elige **Cierres del inventario**. Si ves los bienes, está debajo de **Inventario**.
2. Pulsa **Cerrar inventario**.
3. Escribe una **Etiqueta** que no se repita, por ejemplo "Ejercicio 2026".
4. Elige la **Fecha del inventario**: el día al que se refiere, normalmente el último del ejercicio. No puede ser posterior a hoy.
5. Pulsa **Siguiente** para ver el **Resumen**: cuántos bienes y unidades tendrá la copia, su valor y cuántos están sin valorar. También avisa de los bienes que tienen bajas, ajustes o traslados posteriores a esa fecha, que se copian como estaban entonces, y de los adquiridos después, que quedan fuera.
6. Pulsa **Cerrar inventario**.

La copia se hace bien a bien. De cada ficha se reconstruyen las unidades y la ubicación que tenía al terminar ese día. El resto (estado, valor, categoría, descripción, fecha de adquisición, justificante…) se copia tal como está en el momento de cerrar. Los bienes sin fecha de adquisición entran en todos los cierres. El cierre queda **Sin aprobar**.

> [!TIP]
> Si vas a corregir valores o estados de ese ejercicio, hazlo antes de cerrarlo.

> [!IMPORTANT]
> Solo puede haber un cierre sin aprobar a la vez: para cerrar otro, aprueba o reabre el anterior. Y la fecha de un cierre nuevo tiene que ser posterior a la del último aprobado.

## Lo que cambia al cerrar

Desde que se cierra, esté aprobado o no, lo copiado y lo que dice el inventario tienen que cuadrar:

- Las bajas, los traslados y los ajustes de recuento tienen que llevar una fecha posterior a la del cierre.
- Un bien dado de alta a mano no puede llevar una fecha de adquisición igual o anterior a la del cierre.
- Mientras el último cierre tenga la fecha de hoy, no se puede importar, porque los movimientos de importación llevan la fecha de hoy.

Lo que se descubra tarde se anota con el día en que se descubre, explicándolo en la nota. Corregir los datos de una ficha, su fecha de adquisición incluida, sigue estando permitido: el cierre guarda su propia copia.

## Reabrir un cierre

Si al revisar la copia ves un error, reabre el cierre, corrige los bienes y vuelve a cerrar.

1. Abre el cierre, o el menú **⋯** de su fila en la lista, y pulsa **Reabrir**.
2. Marca **Entiendo que el cierre se borra y no se puede deshacer**.
3. Pulsa **Reabrir**.

El cierre y su copia se borran. Los bienes no cambian. Al reabrirlo dejan de valer las fechas que bloqueaba, así que puedes anotar bajas, traslados o ajustes con fecha de ese ejercicio. Un cierre aprobado no se puede reabrir.

## Aprobar un cierre en asamblea

Cuando la asamblea general ha aprobado el inventario:

1. Abre el cierre y pulsa **Aprobar**.
2. Elige la **Fecha de la asamblea**. No puede ser anterior a la fecha del inventario ni posterior a hoy.
3. En **Acta**, escribe dónde consta la aprobación, por ejemplo "Acta de la asamblea ordinaria de 2027".
4. Marca **Entiendo que una vez aprobado no se puede reabrir ni cambiar**.
5. Pulsa **Aprobar**.

> [!WARNING]
> Aprobar no tiene vuelta atrás: el cierre queda **Aprobado** para siempre y ya no se puede reabrir ni cambiar. Hazlo solo después de la asamblea, con el acta delante.

La ficha del cierre muestra entonces la **Aprobación en asamblea**, con la fecha, el acta y quién lo anotó.

## Exportar a una hoja de cálculo

Puedes descargar en `.xlsx` (Excel) o `.csv`:

- **El inventario de ahora**: en la lista de bienes, abre **Exportar**. Se descarga lo que muestra la lista, con sus filtros y su búsqueda.
- **La copia de un cierre**: en la ficha del cierre, abre **Exportar**, o elige el formato en el menú **⋯** de su fila.

El `.csv` está pensado para las hojas de cálculo en español: separa las columnas con punto y coma y respeta las tildes. Los importes llevan coma decimal y las fechas, día, mes y año.

Los nombres, las descripciones, los justificantes y las cargas los escriben personas, así que se protegen: un texto que empiece por `=`, `+`, `-`, `@` o un carácter de control (un tabulador o un retorno de carro) sale con una comilla delante, para que ninguna hoja de cálculo lo ejecute como una fórmula. En el `.csv` la comilla aparece también dentro del texto, si uno de esos signos va detrás de una coma, un punto y coma o un salto de línea: `Mesa, -2 sillas` sale como `Mesa, '-2 sillas`. Las notas de las fichas no se exportan.

## Imprimir para firmar

1. Abre el cierre, o el menú **⋯** de su fila, y pulsa **Imprimir**. La hoja se abre en una pestaña nueva.
2. Pulsa **Imprimir** en la hoja, o guárdala como PDF desde el diálogo de impresión del navegador.

La hoja lista los bienes por categoría, con el total de cada categoría y el total general, dice cuántos bienes no tienen valor y deja hueco para la **Firma de la secretaría** y el **Vº Bº de la presidencia**, cada uno con nombre, firma y fecha. **Volver al cierre** te devuelve a su ficha.

## Si algo no sale bien

- **"Ya hay un cierre sin aprobar"**: apruébalo o reábrelo antes de cerrar otro.
- **"La fecha tiene que ser posterior a la del último cierre aprobado"**: el ejercicio que intentas cerrar ya está dentro de un cierre aprobado.
- **"Entre todos los bienes, el valor es demasiado grande para guardarlo"**: algún valor por unidad está mal escrito. Búscalo en la lista de bienes, corrígelo y vuelve a cerrar.
- **"Este cierre ya no existe"**: otra persona lo ha reabierto mientras lo mirabas.
- **No ves Exportar ni Imprimir**: te falta el permiso **Ver el inventario**.

[[action:filament.admin.resources.cierres-del-inventario.index|Ver los cierres|if=inventory.can_view_closings]]
