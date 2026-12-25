---
id: inventory.panel.import
title: Importar el inventario desde una hoja de cálculo
summary: Da de alta de una vez los bienes que ya tienes en un .xlsx o un .csv, con la plantilla y una vista previa antes de guardar nada.
category: association
audience: panel
order: 50
keywords: [importar, importación, carga masiva, subir, hoja de cálculo, excel, xlsx, csv, plantilla, columnas, vista previa, inventario antiguo, pasar el inventario, cargar bienes, errores, filas]
related: [inventory.panel.items, inventory.panel.overview, inventory.panel.closings]
conditions:
  permissions:
    all: ['inventory:inventory.manage']
---
Si ya llevabas el inventario en una hoja de cálculo, puedes darlo de alta de una vez. Hace falta el permiso **Gestionar el inventario**.

## Importar

1. En el menú lateral, abre **Asociación** y elige **Inventario**.
2. Pulsa **Importar**.
3. Si no tienes un archivo preparado, pulsa **Descargar la plantilla**: trae todas las columnas y una fila de ejemplo. Bórrala antes de importar, o se importaría como un bien más.
4. Sube en **Hoja de cálculo** un archivo `.xlsx` o `.csv` de 2 MB y 2.000 filas como mucho.
5. Pulsa **Siguiente** para ver la **Vista previa**: qué categorías y ubicaciones se crearán, qué columnas no se reconocen y los errores fila a fila.
6. Pulsa **Importar**.

## Todo o nada

Si alguna fila tiene un error, no se guarda ninguna: corrige el archivo y vuelve a subirlo. Al importar se comprueba todo otra vez.

Cada bien entra con todas sus unidades en vigor y un movimiento de **Importación** fechado hoy, el día en que se registra, sea cual sea su fecha de adquisición. Por eso no se puede importar mientras el último cierre del inventario tenga la fecha de hoy.

## Columnas

No anotes nombres ni datos de contacto de personas en ninguna columna: nada los busca, así que no salen en la copia de sus datos ni se borran al anonimizar su cuenta.

- Obligatorias: **Nombre**, **Categoría**, **Ubicación**, **Cantidad**, **Estado** y **Forma de adquisición**.
- Opcionales: **Descripción**, **Fecha de adquisición**, **Valor por unidad**, **Justificante**, **Valor contable**, **Cargas**, **Notas** y **Código de barras** (EAN-13, EAN-8, UPC-A o ISBN).
- El orden da igual. Una columna que no es de la plantilla se ignora y la vista previa la nombra.
- **Estado** y **Forma de adquisición** se escriben con su nombre: "Bueno", "Deteriorado", "Inservible", "Compra", "Donación", "Fabricación propia".
- Fechas como `2025-12-31` o `31/12/2025`, nunca posteriores a hoy. Pueden ser de cualquier día pasado, también anteriores a un cierre aprobado.
- Importes con coma o punto decimal y sin separador de miles, por ejemplo `12,50`. La cantidad por el valor por unidad no puede pasar de 9.999.999.999,99 €.
- Las categorías y ubicaciones que no existan se crean, comparando los nombres sin mayúsculas ni espacios de más.

De una celda con fórmula se lee el resultado que guardó la hoja. Y al exportar, un texto que empiece por `=`, `+`, `-` o `@` sale con una comilla delante, para que ninguna hoja de cálculo lo ejecute. En el `.csv` puede salir también dentro del texto.

## Si algo no sale bien

- **"Faltan columnas obligatorias" o "Hay columnas repetidas"**: compara las cabeceras con la plantilla.
- **"Hoy no se puede importar"**: el último cierre tiene la fecha de hoy. Reabre el cierre si no está aprobado, o importa mañana.
- **"No se ha podido guardar la importación"**: no se ha guardado nada. Vuelve a intentarlo dentro de un rato.

[[action:filament.admin.resources.inventario.index|Ver el inventario|if=inventory:inventory.manage]]
