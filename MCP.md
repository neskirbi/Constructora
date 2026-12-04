# Estadísticas de Constructora por MCP

El servidor en `/mcp/constructora` registra `estadisticas-constructora-tool` como su duodécima herramienta. Para responder preguntas sobre totales, extremos o rankings, usa esta herramienta. Usa `acumulado` para citar cifras globales y `detalle` para el desglose de una página.

## Parámetros

| Parámetro | Valores y alcance |
| --- | --- |
| `consulta` | Obligatorio. `contratos`, `ingresos`, `compras`, `destajos` o `financiero`. |
| `agrupar_por` | Contratos admite `cliente`, `empresa`, `anio`, `mes`. Ingresos admite `contrato`, `anio`, `mes`. Compras y destajos admiten `contrato`, `proveedor`, `anio`, `mes`. Financiero devuelve una fila por obra. |
| `orden` | `mayor` (predeterminado) o `menor` por importe. Financiero acepta `margen` (predeterminado), `resultado`, `riesgo`, `compras`, `destajos` o `pendiente`. `riesgo` ordena de menor a mayor margen y aplica el umbral. |
| `margen_maximo_pct` | Umbral inclusivo para `orden=riesgo`. Predeterminado 10. Usa 0 para incluir márgenes preliminares negativos y cero. |
| `fecha_inicio`, `fecha_fin` | Fechas inclusivas `YYYY-MM-DD`; se puede especificar solo un extremo. Contratos y financiero filtran por firma (`contratos.fecha_contrato`). Financiero usa los movimientos históricos de las obras seleccionadas. Compras y destajos filtran por fecha de registro (`created_at`). |
| `fecha_ingresos` | Solo ingresos. `periodo_al` (predeterminado), `fecha_factura` o `fecha_cobro`. El campo seleccionado aplica a todos los importes de la consulta. `fecha_cobro` excluye filas sin fecha de cobro válida. |
| `id_contrato`, `cliente`, `empresa` | Filtros de coincidencia exacta. Cliente y empresa se resuelven desde el contrato asociado. |
| `id_proveedor` | Solo compras y destajos. Coincidencia exacta con el ID del proveedor. |
| `limite`, `pagina` | Tamaño de página de 1 a 100 (predeterminado 10) y número de página desde 1. |
| `incluir_detalle` | Predeterminado `true`. Con `false` se omite la página y su conteo. Se devuelven el acumulado y los extremos en la consulta de contratos. |

## Respuesta e interpretación

- `acumulado` agrega todos los registros seleccionados en MariaDB. Los importes decimales se serializan como cadenas cuando así los devuelve el controlador para conservar su precisión. Los montos del ranking de contratos, grupos o movimientos usan el mismo campo que su total.
- Contratos usa `contratos.total`, igual que el reporte ejecutivo. Los montos nulos se cuentan como registros y se excluyen de los extremos y del ranking individual. Un monto registrado de cero sí participa. Los convenios se presentan por separado en el reporte ejecutivo.
- Ingresos distingue importe de estimación, líquido a cobrar, cobrado y saldo registrado (`SUM(ingresos.por_cobrar)`). El saldo registrado puede diferir del saldo derivado que muestra el reporte ejecutivo. Para cobros ocurridos en un periodo, usa `fecha_ingresos=fecha_cobro`.
- Compras y destajos muestran compromisos con y sin IVA. Permiten consultar movimientos sin obra asociada mediante la consulta de origen. El comparativo financiero atribuye únicamente movimientos con un contrato existente.
- El comparativo agrega cada fuente por `id_contrato` antes de unirla. El resultado preliminar resta compras ordenadas y destajos comprometidos sin IVA al importe estimado sin IVA. El margen divide ese resultado por el importe estimado sin IVA y lo expresa en porcentaje. Requiere una estimación positiva, algún compromiso registrado e importes completos para esos registros. Los contratos sin indicador quedan fuera de las clasificaciones de margen, resultado y riesgo. La cobertura figura en `contratos_con_indicador`. `costos_pagados` y `utilidad_real` son `null` porque las fuentes disponibles no permiten calcularlos.
- `paginacion.total_registros` cuenta las filas del desglose: registros, grupos u obras con el indicador solicitado. El acumulado financiero incluye las obras filtradas por firma, ID, cliente o empresa; el umbral de riesgo solo restringe el desglose.

## Ejemplos

| Pregunta | Argumentos de la herramienta |
| --- | --- |
| ¿Cuántos contratos hay, cuál es el mayor y cuál el menor? | `{"consulta":"contratos","incluir_detalle":false}` |
| ¿Cuánto contratamos este año, por mes? | `{"consulta":"contratos","agrupar_por":"mes","fecha_inicio":"2026-01-01","fecha_fin":"2026-11-19"}` |
| ¿Cuánto queda pendiente según el saldo registrado? | `{"consulta":"ingresos","incluir_detalle":false}` |
| ¿Cuánto se cobró en octubre? | `{"consulta":"ingresos","fecha_ingresos":"fecha_cobro","fecha_inicio":"2026-10-01","fecha_fin":"2026-10-31","incluir_detalle":false}` |
| ¿Qué proveedores acumularon más compras en octubre? | `{"consulta":"compras","agrupar_por":"proveedor","fecha_inicio":"2026-10-01","fecha_fin":"2026-10-31"}` |
| ¿Cuánto se comprometió en destajos por obra? | `{"consulta":"destajos","agrupar_por":"contrato"}` |
| ¿Qué contratos tienen más compras? | `{"consulta":"financiero","orden":"compras","limite":10}` |
| ¿Cuál es el contrato con mayor resultado preliminar? | `{"consulta":"financiero","orden":"resultado","limite":1}` |
| ¿Cuáles son los diez contratos con mayor margen preliminar? | `{"consulta":"financiero","orden":"margen","limite":10}` |
| ¿Qué obras tienen margen preliminar de 10 % o menos? | `{"consulta":"financiero","orden":"riesgo","margen_maximo_pct":10}` |

## Revisión de las herramientas originales

| Herramienta | Comportamiento observado y cambio |
| --- | --- |
| Contratos | Contaba coincidencias, devolvía 10 por defecto y hasta 50. La fecha del listado sigue siendo la de terminación. Agrega páginas ordenadas de forma estable. |
| Ingresos | Listaba hasta 50 filas de `ingresos` por periodo. Ahora pagina el detalle. |
| Compras | Listaba hasta 50 órdenes, con nombre tomado de `proveedores_servicios` por ID. Ahora pagina el detalle. |
| Destajos | Listaba hasta 50 órdenes, con el mismo directorio de proveedores. Ahora pagina y carga los conceptos de la página en una sola consulta por `destajodetalles.id_destajo`. |
| Requisiciones | Listaba hasta 50 encabezados, unidos a `contratos` por `contrato_id`. Ahora pagina y carga los materiales de la página en una sola consulta por `requisicion_detalle.requisicion_id`. |
| Productos | Listaba hasta 50 coincidencias de `productosyservicios`. Ahora pagina. |
| Proveedores | Consultaba ambos directorios y aplicaba el límite a cada uno. Con `pagina` explícita aplica un límite compartido y lista insumos seguidos de servicios. |
| Resumen integral y análisis financiero de obra | `BaseAnalisisObraTool` ya usa sumas y conteos de MariaDB por contrato. Conservan los filtros y resultados actuales para una sola obra. |
| Detección de anomalías | Los conteos y sumas por contrato se calculan en SQL. `limite` controla alertas y las listas de IDs son muestras. Conserva su contrato de respuesta. |
| Reporte ejecutivo | Ya agrupa convenios y estimaciones por contrato antes de unirlos y pagina hasta 100 obras. Ahora expone también `total_registros` y desempata el orden por ID. |

Los siete listados conservan el formato anterior cuando se omite `pagina`. Para obtener `pagina`, `limite`, `total_registros` y `total_paginas`, envía `pagina: 1` incluso para la primera página. Una página fuera del rango devuelve un detalle vacío y los metadatos.

## Pruebas y rendimiento

Ejecutar con la base MariaDB configurada y una muestra con más de 50 contratos y estimaciones. La prueba de integración usa transacciones de solo lectura.

```powershell
$env:MCP_TEST_MARIADB = '1'
C:/xampp/php/php.exe vendor/bin/phpunit --filter EstadisticasConstructoraTest
```

En MariaDB 10.4.32 se verificaron 582 contratos y 1,773 estimaciones. SQL directo confirmó un contratado de 5,200,780,162.006, estimaciones con IVA de 1,726,238,757.46 y destajos de 41,488.83. Cuatro de los cinco destajos carecían de un contrato asociado. Tres obras cumplían los requisitos del indicador preliminar.

Mediciones locales del manejador, incluida la serialización y excluido HTTP. Mediana de cinco ejecuciones tras una llamada de calentamiento.

| Consulta | Sentencias SELECT | Mediana |
| --- | ---: | ---: |
| Contratos por mes | 5 | 10.87 ms |
| Ingresos por contrato | 3 | 21.32 ms |
| Compras por proveedor | 3 | 2.89 ms |
| Destajos por contrato | 3 | 2.04 ms |
| Ranking financiero | 3 | 49.48 ms |

`EXPLAIN` mostró búsquedas por índice único de ID al resolver contratos y proveedores. Los acumulados globales escanean las tablas de origen, y las agrupaciones usan tablas temporales y ordenamiento. En el esquema revisado faltan índices en `id_contrato` de ingresos, compras y destajos, y en las fechas principales de selección. Si aumenta el volumen, se pueden evaluar índices sobre esas columnas con consultas selectivas y medir de nuevo antes de proponer una migración. Esta implementación no aplica cambios de esquema.


## Anexos y cotejo documental

Se agregan cuatro herramientas de solo lectura, protegidas por OAuth MCP existente:
- consultar-anexos-contrato-tool: ID único, metadatos de los anexos, sin exponer rutas.
- leer-pdf-contrato-tool: tipo de anexo, página, cantidad (1–3), incluir_imagen opcional.
- obtener-primera-pagina-tool: primera página renderizada y enlaces firmados independientes de hasta 10 minutos (`url_imagen_temporal` y `url_pdf_temporal`). El PNG se puede abrir en el navegador incluso si falla la extracción del PDF. Ambos se sirven inline y la disponibilidad depende de las capacidades del servidor. El enlace es una capacidad temporal transferible; requiere que la credencial original y su permiso sigan vigentes, e invalida al sustituir el archivo. No compartir públicamente.
- verificar-contrato-tool: compara campos ERP con evidencia literal por página. Una coincidencia literal no prueba que el importe corresponda al total; una ausencia tampoco prueba discrepancia. El cliente debe revisar el contexto, IVA, moneda, convenios y páginas restantes. No modifica el ERP.

### Requisitos de despliegue

Opción preferida: Poppler (pdfinfo, pdftotext, pdftoppm, pdfseparate), y Tesseract con idioma spa para OCR, si proc_open está habilitado. Los comandos se invocan por argumentos, sin shell.

Alternativa para hosting restringido: instalar dependencias PHP con Composer en el entorno de despliegue:
composer require smalot/pdfparser setasign/fpdf setasign/fpdi
Para imágenes de páginas escaneadas, habilitar Imagick con soporte PDF (Ghostscript y políticas de seguridad adecuadas). Si no existe OCR local, la imagen puede ser interpretada por el cliente MCP cuando admita imágenes. No se incluye OCR PHP nativo. Sin estas capacidades se devuelve estado de error o falta de texto, no datos inventados. Los PDFs se limitan a 30 MB y 500 páginas accesibles; el texto se limita por página. No hay migración ni almacenamiento de texto persistente en esta versión. Los logs de consultas no contienen texto ni enlaces. El PDF de una página es una extracción, no conserva la firma digital del original.

Tras desplegar: php artisan optimize:clear. Verificar tools/list, documento digital, documento escaneado, anexos ausentes, enlace expirado, sustitución de archivo y revocación OAuth. La entrega de imagen/enlace depende de la compatibilidad del cliente ChatGPT; no se afirma que pueda adjuntar automáticamente el PDF hasta probarlo.
