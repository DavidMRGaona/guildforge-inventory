---
id: inventory.panel.barcode
title: Leer códigos de barras
summary: Escribe o lee con un lector o la cámara el código de barras de un bien para copiar los datos de otra ficha o, si es un libro, traerlos de Open Library.
category: association
audience: panel
order: 30
keywords: [código de barras, codigo de barras, escanear, escáner, escaner, lector, pistola, lector usb, bluetooth, cámara, camara, móvil, movil, foto del código, ean, ean-13, ean-8, upc, isbn, libro, libros, juego de mesa, open library, portada, rellenar, copiar datos, mismo código, permiso de cámara]
related: [inventory.panel.items, inventory.panel.import, inventory.panel.overview]
conditions:
  permissions:
    all: ['inventory:inventory.manage']
---
El campo **Código de barras**, en el alta y en la edición de un bien, ahorra escribir: si otra ficha ya tiene ese código, ofrece copiar sus datos, y si es el ISBN de un libro, los busca en Open Library. Hace falta el permiso **Gestionar el inventario**.

## Códigos admitidos

EAN-13, EAN-8, UPC-A e ISBN, el de diez cifras o el de trece. Los espacios y los guiones dan igual, y se comprueba la cifra de control: un código mal copiado se rechaza con «No es un código de barras válido». Se guarda siempre de la misma forma, así que un mismo producto tiene siempre el mismo código: un ISBN de diez cifras se guarda como el de trece, y un UPC-A como EAN-13, con un 0 delante.

Varias fichas pueden tener el mismo código: cada compra es su propia ficha.

## Tres formas de leerlo

- **Escribirlo**: teclea las cifras en **Código de barras** y pulsa Intro o pasa al campo siguiente.
- **Con un lector USB o Bluetooth**: haz clic en **Código de barras** y pasa el lector. El lector escribe el código y pulsa Intro él solo, como un teclado.
- **Con la cámara del móvil o la tableta**: pulsa el botón de la cámara junto al campo, **Escanear**. El navegador pide permiso para usar la cámara la primera vez; acéptalo. Apunta la cámara trasera al código, con buena luz, hasta que se lea solo. **Cerrar** sale sin leer nada. La imagen de la cámara se procesa en tu navegador y no se envía a ningún sitio: solo viaja el código leído.

La cámara solo funciona en las páginas de alta y de edición de un bien, y solo si el sitio se abre con una conexión segura (una dirección que empieza por `https`). Si el navegador no la permite, el diálogo lo dice: escribe el código o usa un lector.

## Lo que encuentra

En cuanto se lee el código, el sitio lo busca y te ofrece lo que encuentra. Nada se cambia hasta que aceptas, y lo que se rellene se puede cambiar antes de guardar.

- **Ya hay un bien con este código**: **Copiar los datos** copia al formulario el nombre, la categoría, la descripción y la foto de esa ficha. La foto no se duplica: las dos fichas comparten la misma imagen, que se conserva mientras alguna de ellas la use.
- **Libro encontrado en Open Library**: si es un ISBN y ninguna ficha lo tiene, **Rellenar** pone el título en **Nombre** y la autoría y la editorial en **Descripción**. Si el formulario no tiene foto, la portada se descarga al guardar el bien, no antes: un formulario que no se guarda no sube nada, y si el guardado falla la portada descargada se borra.
- **Sin datos de este código**: se guardará solo el código. Rellena el resto a mano.

## Open Library y tu privacidad

Open Library es un catálogo abierto de libros. A Open Library solo se le manda el número ISBN, desde el servidor del sitio y nunca desde tu navegador: ni tu nombre, ni tu cuenta, ni nada de la asociación. Solo se consulta un ISBN que ninguna ficha tiene ya; los códigos que no son de libros no se consultan fuera.

Cada cuenta puede buscar 20 códigos por minuto, sean o no libros, contando también las portadas.

## Si algo falla

Un fallo nunca impide guardar: solo avisa, y el bien se guarda con su código.

- **«Demasiadas consultas seguidas»**: has buscado más de 20 códigos en un minuto, contando las portadas. Espera un minuto para buscar el siguiente; el código ya escrito se guarda igualmente.

- **«No se ha podido consultar Open Library»**: el catálogo no responde. Rellena el resto a mano o vuelve a leer el código dentro de un rato.
- **«No se ha podido traer la portada»**: el bien se guarda sin foto. Puedes añadirla después en la ficha.
- **«La foto copiada ya no está»**: mientras rellenabas, la otra ficha dejó de usar esa foto. El bien se guarda sin foto; añade otra.
- **«No se han copiado los datos»**: la otra ficha se borró o cambiaste el código. Vuelve a leerlo.
- **El botón de la cámara no hace nada o el lector no está disponible**: el navegador no ha podido cargarlo. Escribe el código o usa un lector USB o Bluetooth.
- **«No se ha dado permiso para usar la cámara»**: permítelo en los ajustes del navegador para este sitio y vuelve a pulsar **Escanear**.

[[action:filament.admin.resources.inventario.create|Dar de alta un bien|if=inventory:inventory.manage]]
