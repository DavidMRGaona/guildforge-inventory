# Inventario

Inventario de los bienes de la asociación para la plataforma GuildForge: registro de bienes, historial de movimientos, cierre anual que se aprueba en asamblea, exportación e importación desde hoja de cálculo.

Ayuda a cumplir la obligación de efectuar un inventario de sus bienes del artículo 14.1 de la Ley Orgánica 1/2002, reguladora del Derecho de Asociación.

En desarrollo: el trabajo se sigue en las issues de este repositorio.

Por ahora el módulo trae sus permisos (`inventory.view_any`, `inventory.manage` e `inventory.close`, sin rol sugerido), las categorías y ubicaciones en *Catálogos* del panel y los bienes en *Asociación → Inventario*: alta con su movimiento, edición que registra cada corrección, filtros, totales y foto (fuente de medios «Fotos del inventario», carpeta `inventory/`), e importación desde `.xlsx` o `.csv` con plantilla y vista previa (todo o nada, 2000 filas como mucho; cada bien entra con un movimiento de importación fechado el día en que se importa). Con `inventory.view_any`, los bienes (con los filtros y la búsqueda de la lista) y cada cierre (su copia) se exportan a `.xlsx` o `.csv` (UTF-8 con BOM y `;`), protegidos contra fórmulas, y cada cierre tiene una vista imprimible con subtotales por categoría, total general y huecos para la firma de secretaría y el «Vº Bº» de presidencia; las dos cosas funcionan también al impersonar en «Solo mirar». Requiere el core 3.101.0 o posterior.
