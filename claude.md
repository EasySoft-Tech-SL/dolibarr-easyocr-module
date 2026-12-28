# EasyOcr - Módulo Dolibarr v16

## Información del módulo
- **Nombre:** EasyOcr
- **Versión:** 2.10.3
- **Número módulo:** 402020
- **Empresa:** EasySoft Tech S.L. (info@easysoft.es)
- **Autor:** Alberto Luque Rivas (aluquerivasdev@gmail.com)
- **Carpeta:** `/custom/easyocr/`

---

## Descripción
Herramienta de extracción de texto de facturas PDF para Dolibarr ERP. Permite:
- Importar PDFs y visualizarlos en un visor interactivo de 2 paneles
- Seleccionar zonas del PDF con etiquetas (Fecha, Factura, HT totales, Precio total)
- Extraer texto nativo vía PDF.js (sin Tesseract)
- Guardar/cargar plantillas de selección asociadas a proveedores
- Generar facturas de proveedor automáticamente en Dolibarr

---

## Estructura de archivos

```
easyocr/
├── admin/
│   └── setup.php                          # Página "Acerca de" del módulo
├── ajax/
│   ├── ajax_easyocr.php                   # Handler AJAX (newInvoice, getDetails, templates)
│   └── inbox_file.php                     # Sirve el PDF de un documento recibido (solo lectura)
├── core/
│   └── modules/
│       └── modEasyocr.class.php           # Descriptor del módulo Dolibarr
├── css/
│   ├── easyocr.css                        # Estilos principales (prefijo .eo-*)
│   ├── panel.css                          # Estilos panel de listados
│   ├── styles.css                         # Estilos base listados
│   └── upload.css                         # Estilos upload (legacy)
├── img/
│   ├── invoice.png                        # Icono facturas
│   ├── templates.png                      # Icono plantillas
│   └── ...                                # Otros iconos
├── js/
│   ├── scripts.js                         # Motor principal (namespace EasyOcr, IIFE)
│   └── panel.js                           # JS para paneles de listado
├── libraries/
│   └── notify.min.js                      # Librería de notificaciones
├── sql/
│   ├── llx_easyocr_invoices.sql           # Tabla de facturas procesadas
│   ├── llx_easyocr_invoices.key.sql       # FK → llx_ecm_files
│   ├── llx_easyocr_template.sql           # Tabla de plantillas (con fk_soc)
│   ├── llx_easyocr_template_details.sql   # Detalle de selecciones por plantilla
│   └── llx_easyocr_template_details.key.sql # FK → llx_easyocr_template
├── lib/
│   ├── easyocr.lib.php                    # Funciones + easyocr_recibir_documento() (contrato público)
│   └── easyocr_inbox.lib.php              # Bandeja de documentos recibidos (sin red)
├── extract.php                            # Página principal: visor PDF + sidebar (?inbox=N)
├── inbox.php                              # Documentos recibidos de otros módulos
├── templates.php                          # Listado de plantillas
├── templates_view.php                     # Edición de plantilla
├── invoices.php                           # Listado de facturas procesadas
└── claude.md                              # Este archivo
```

---

## Tablas SQL

| Tabla | Descripción |
|-------|-------------|
| `llx_easyocr_invoices` | Registro de facturas creadas (FK a `llx_ecm_files`) |
| `llx_easyocr_template` | Plantillas de selección (nombre, fk_soc, fecha) |
| `llx_easyocr_template_details` | Rectángulos de cada plantilla (posición, color, etiqueta) |
| `llx_easyocr_inbox` | Documentos recibidos de otros módulos (status 0 pendiente, 1 enviado en lote, 2 procesado en el visor) |

---

## Convenciones de nomenclatura

| Contexto | Prefijo/Namespace |
|----------|-------------------|
| CSS clases | `.eo-*` (eo = EasyOcr) |
| DOM IDs | `eo-*` |
| JS namespace | `EasyOcr` (IIFE) |
| Tablas BD | `easyocr_*` |
| PHP rights_class | `easyocr` |
| Menú mainmenu | `easyocr` |
| Picto | `easyocr@easyocr` |

---

## Dependencias externas
- **PDF.js 2.10.377** (CDN) — Renderizado y extracción de texto nativo de PDFs
- **jQuery** — AJAX (incluido por Dolibarr)
- **notify.min.js** — Notificaciones (local)

---

## Contrato público: `easyocr_recibir_documento()`

Entrada para otros módulos nuestros (hoy EasyScan, `class/easyscaneasyocr.class.php`), en `lib/easyocr.lib.php`:

```php
easyocr_recibir_documento($rutaAbsoluta, $user, array $opciones = array())
// $opciones: origen, nombre, fk_facture_fourn
// devuelve array('ok'=>bool, 'id'=>int, 'url'=>string, 'error'=>string, 'codigo'=>string[, 'duplicado'=>true])
```

- **No llama al servicio de IA ni a nada de red.** Copia a `DOL_DATA_ROOT[/<entidad>]/easyocr/inbox` y registra en `llx_easyocr_inbox`. El coste llega solo cuando el usuario procesa el documento desde el visor o el lote.
- Valida: módulo activo, `easyocr->write`, entidad del usuario (o `MULTICOMPANY_TRANSVERSE_MODE`), ruta dentro de `DOL_DATA_ROOT` y de la zona de la entidad tras `realpath()`, PDF por bytes, tamaño (`easyocrInboxMaxBytes()`: 10 MB o `EASYOCR_INBOX_MAX_SIZE_MB`, tope `MAIN_UPLOAD_DOC`). Códigos: `module`, `permission`, `entity`, `path`, `empty`, `size`, `notpdf`, `directory`, `copy`, `database`.
- ⚠️ **No cambiar la firma ni las claves del array devuelto** sin tocar EasyScan a la vez: él lo detecta con `function_exists()` y pinta el botón solo si existe.
- Flujo: `inbox.php` → `extract.php?inbox=N` (marca `status=2` y `fk_invoice_created` al crear la factura, en `createSupplierInvoice` y `newInvoiceAI` vía `inbox_id`) o `batch.php?inbox[]=N` (el JS descarga los PDFs por `ajax/inbox_file.php`, los mete en `selectedFiles` y `batchCreateFromUploads` marca `status=1` con `inbox_ids` cuando el servicio acepta el lote).
- ⚠️ `batch.php` y `extract.php` llaman a `/me` del servicio al renderizar: en un entorno con una clave real no se abren sin querer. `inbox.php`, `index.php` y `ajax/inbox_file.php` no tocan la red. Para QA sin llamar al servicio real basta apuntar las constantes `EASYOCR_AI_URL` (p. ej. `http://127.0.0.1:<puerto>`) y `EASYOCR_AI_APIKEY` (un valor ficticio) a un doble local que responda `{data:{plan,quota,wallet,features,limits,status}}` a `/api/v1/me` y `/api/v1/account/me`: es configuración, no código, y se restaura después.
- Test: `php tests/easyocr_inbox_test.php` (base real, limpia por el prefijo `qa_easyscan_ocrq_`).

## Historial de cambios

### v2.10.3 — Una web en la factura elegía plantilla

- `easyocrDetectSupplierInText()` quita URLs y correos antes de buscar nombres: la web `usuario.github.io` de un emisor aplicaba la plantilla de GitHub, sus instrucciones viajaban a la IA y el emisor acababa como destinatario («dirigida a otra empresa»). El NIF se sigue buscando en el texto completo.

### v2.10.2 — Salida de otros módulos al crear y texto de «Dónde queda la factura»

- Un trigger de terceros (`print var_dump($res)` en `COMPANY_CREATE`, uno por grupo de contraseñas por defecto) colaba texto delante del JSON de `newInvoiceAI`: el visor daba «Error al generar la factura» con proveedor y factura ya creados, solo con proveedores nuevos. `easyocrRunWithoutStrayOutput($fn, $context)` (ob_start + limpieza hasta el nivel de entrada en un `finally`, la salida a `dol_syslog` WARNING) envuelve `easyocrCreateInvoiceFromOCR()` (cuerpo con hooks en `easyocrCreateInvoiceFromOCRHooked()`) y las creaciones del escáner de gastos. ⚠️ `display_errors` apagado no protege de un `print` de otro módulo. Prueba: `tests/fixtures/triggers/interface_99_modEasyocr_EasyocrTestPrinter.class.php`, cargado solo cuando la prueba añade esa carpeta a `$conf->modules_parts['triggers']` y activa `$GLOBALS['easyocr_test_print_on_company_create']`; lleva cuenta de ejecuciones como control.
- `easyocrFxStorageText()`: el texto de la configuración decía «las demás se convierten», como si las monedas dadas de alta en Multidivisa no se convirtieran. Todas usan el mismo tipo; Multidivisa solo decide en qué moneda queda la factura. Clave nueva `EasyOcrFxMulticurrencyOnNone` para cuando no hay monedas extranjeras dadas de alta.

### v2.10.1 — Lotes: recibo ya pagado con total 0

- `webhook_batch.php` tomaba `total_payable` antes que `total` con un `isset`: en un recibo ya cobrado («Balance due 0.00») el servicio manda `total_payable: 0` y la factura se creaba con total 0, en borrador por `header_mismatch`. `easyocrWebhookDocumentTotal()`: `total_payable` solo si no es 0 (con IRPF es base + IVA − IRPF, el `total_ttc` de Dolibarr); si no, `total`. El visor no tenía el fallo (usa `totals.total`). Prueba HTTP contra el webhook real en `tests/easyocr_webhook_test.php`, comprobada reintroduciendo la línea vieja.

### v2.10.0 — Facturas en otra moneda y plantilla detectada por el texto

- Moneda: `easyocrFxResolve($moneda, $fecha)` en `lib/easyocr.lib.php`. Orden: tipo fijo de `EASYOCR_FX_FIXED_RATES` («USD=0,87» = 1 USD vale 0,87 de la nuestra; la coma es siempre decimal) → tipo de referencia del BCE del día de la factura (`easyocrFxEcbRate`, `data-api.ecb.europa.eu`, sin clave, ventana de 14 días hacia atrás; una fecha futura pide la de hoy). Cruce por el euro si la moneda propia no es EUR. Caché por petición en `$GLOBALS['easyocr_fx_cache']` (las pruebas la siembran). LIVA 79.Once y PGC NRV 11.ª 1.1 leídos en el BOE el 20-nov-2026: tipo de la fecha de la operación.
- `easyocrCreateInvoiceFromOCRCore` resuelve el tipo ANTES de crear nada (sin tipo no se crea ni el proveedor): red → `status 'retry'` + `fx_rate_unavailable` (el webhook da 503); moneda que el BCE no publica → `fx_currency_unknown`. Comprobaciones de totales con los importes impresos; anti-duplicados por importe con el convertido; precio unitario convertido SIN redondear (el core recupera el precio en divisa como `pu × tx`: probado con `MAIN_MAX_DECIMALS_UNIT=2`).
- Factura en divisa (`$fxNative`) solo si Multidivisa está activa, la moneda está dada de alta (`MultiCurrency::getIdFromCode`) y es factura: se pasa `multicurrency_tx` explícito (si no, `create()` lee la tabla del core) y se fuerzan también `multicurrency_total_*` con los totales impresos. ⚠️ Con la moneda sin dar de alta, `FactureFournisseur::create()` cae a EUR con tipo 1 sin avisar: por eso se comprueba antes. ⚠️ `SupplierProposal::create()` ignora el tipo que se le da: los presupuestos siempre se convierten.
- Pago en divisa: `easyocrPaySupplierInvoice` manda `multicurrency_amounts` = `multicurrency_total_ttc` con el código y el tipo de la factura (`PaiementFourn::getWay()` pasa a 'customer' y convierte con el tipo de la factura).
- Ficha del proveedor (solo con Multidivisa): moneda de la ficha distinta de la del documento, o moneda no leída con ficha en otra → `fx_supplier_currency` (revisión, borrador en el webhook); ficha sin moneda → aviso en `fx_notes`.
- `EASYOCR_FX_ENABLED`: `easyocrFxEnabled()` con `isset` (en Dolibarr 14 `getDolGlobalString` lee '0' como vacío). Revisión de esquema 4: lo pone a '0' en una instalación que venía de antes y tenía clave de IA (pudo tener instrucciones que ya convertían); en una nueva queda activo. EasyOcr NO activa Multidivisa (afecta a todo el ERP: ya rompió `update_buyprice()` de otro módulo); la configuración enlaza a `admin/modules.php` y a `admin/multicurrency.php`.
- Plantilla por el texto: `easyocrDetectSupplierInText()` (pura) + `easyocrDetectTemplateForText()` + acción `detectTemplate` (solo lectura). Solo proveedores con plantilla; NIF (variantes de 8+ caracteres con letra y dígito, buscadas en el texto sin separadores) antes que nombre (clave completa o núcleo sin forma jurídica, como palabra entera, 4+ letras); el nombre y los NIF de la propia empresa nunca cuentan; un NIF que es el nombre (`easyocrTaxIdIsAName`) se trata como nombre. ⚠️ La columna es `siren`, no `idprof1`. Con varias plantillas del proveedor, la más reciente. En el JS, `detectTemplateFromText()` corre tras `loadInitialData` (`state.pendingDetect`); `EASYOCR_TEMPLATE_AUTODETECT` la apaga. Los metadatos del PDF no sirven (Chromium/Skia en cualquier factura impresa desde un navegador).
- `transJson()` pasa '%s' a `transnoentitiesnoconv()`: sin parámetros el `sprintf` dejaba los `%s` vacíos y el JS no tenía qué reemplazar (avisos con nombre o referencia en blanco; también el botón del lote). Todos los textos del JS usan solo `%s`.
- Pruebas: `tests/easyocr_currency_test.php` (116; `--live` contra el BCE), `easyocr_ui_test.php` comprueba los `%s` de `scripts.js.php`, `easyocr_lang_test.php` también revisa las claves de `transJson()`. QA en navegador (Playwright, Dolibarr 18.0.8) con el doble local del servicio: PDF real de GitHub → plantilla por nombre → instrucciones enviadas → factura convertida.

### v2.9.0 — Proveedores sin CIF, webhook con token y estado «por revisar»

- Proveedores: `easyocrSplitTaxId` (etiquetas compuestas `NIF IVA`, `VAT No.`, `USt-IdNr.`; GR→EL), `easyocrTaxIdIsAName` (CIF/NIF que es el nombre: sin dígitos o igual al nombre del tercero; el caso de proveedores sin identificación fiscal), cerrados como último recurso con `supplier_closed`. Tabla `llx_easyocr_tpkey` (fk_soc, kind T/C/N, keyval) con sincronía incremental por `societe.tms` (margen de 10 min, `EASYOCR_TPKEY_SYNC`) y caída al barrido completo si falta la tabla.
- Locks `easyocrAcquireLock`/`easyocrReleaseLock` (GET_LOCK en MySQL, `pg_try_advisory_lock` en PostgreSQL, `EASYOCR_LOCK_TIMEOUT`): ocupado = `status 'retry'`, que el webhook convierte en 503 + `Retry-After`.
- `easyocrCreateInvoiceFromOCR` envuelve el núcleo con los hooks `easyocrBeforeCreate`/`easyocrAfterCreate` (contexto `easyocrdocument`) y compensa: si la factura falla, borra el proveedor creado para ella. ⚠️ Sin transacción global: un rollback anidado en Dolibarr no revierte nada.
- Revisión: `totals_missing`, `validate_failed` (queda en borrador), `supplier_closed`, `supplier_by_name(_only)`. La factura de plantilla del visor pasa por la misma función (`line_desc`, import_key `easyocr`).
- Webhook: token por entidad (`EASYOCR_WEBHOOK_TOKEN`, `hash_equals`), `?instance_id=` solo con `EASYOCR_WEBHOOK_LEGACY_UNTIL` (30 días; la abre `easyocrEnsureSchema` al actualizar si había clave API, o la primera llamada si llega antes; una instalación nueva no la tiene). Sin pagos en legacy, idempotencia por `document_id`, secretos enmascarados antes de `main.inc.php`, purga por lotes con variante PostgreSQL.
- `easyocrEnsureSchema` (revisión 3): no corre dentro de una transacción; vuelve a registrar trigger y menús desde el descriptor. Trigger `interface_99_modEasyocr_EasyocrTriggers`: RGPD en `BILL_SUPPLIER_DELETE`/`COMPANY_DELETE`, fusión y claves de proveedor.
- Pruebas: `tests/easyocr_webhook_test.php` (111), `tests/easyocr_lang_test.php` (paridad, `%` sin escapar, claves usadas en código y menús), integración 205, lib 269; matriz PHP 7.4/8.4/8.5 y Dolibarr 18 y 24.

### v2.8.3 — Pago sin apunte, duplicados y limpieza

- Pago automático: se comprueba el retorno de `addPaymentToBank()`. Si el banco rechaza la línea (cuenta de caja `courant=2` solo acepta `LIQ` en `Account::addline()`), `setUnpaid()` + `PaiementFourn::delete()` (sin argumentos: la firma cambia en v20) y `payment_error` en el resultado, la nota y el log del webhook. Aviso en `admin/setup.php` con `easyocrPaymentConfigRefused()`; sin forma configurada el módulo paga con id 6 (CB).
- `easyocrUpgradeToSupplier()` diferido a después de `$facture->create()` (`$pendingSupplierUpgrade`).
- `duplicates.php` (solo lectura, permisos easyocr read + societe lire) con `easyocrGroupDuplicateThirdparties()`: grupos por clave de NIF y por núcleo de nombre que el NIF no separa. Enlazada desde `webhook_logs.php`.
- `easyocrPurgeWebhookFiles()`: `webhook_debug/` y `webhook_logs/` a `EASYOCR_WEBHOOK_LOG_DAYS` días (30), marca `.purged` para una pasada al día; solo ficheros `webhook_*`/`crash_*`.
- Pruebas: unitarias de las cuatro funciones puras; integración «bank refuses» con control positivo (caja + LIQ) y «duplicate of a customer», comprobadas rompiéndolas.

### v2.8.2 — Proveedores duplicados por lote (webhook)

- `easyocrCreateInvoiceFromOCR()` sin `fk_soc` resuelve el proveedor con `easyocrResolveSupplierForDocument()`: NIF por cualquiera de sus formas (`easyocrTaxIdVariants()`, con o sin prefijo de país; SQL normalizado en `easyocrFindThirdpartiesByTaxId()`), y si no, nombre exacto sin forma jurídica (`easyocrSupplierNameCore()`), descartando el homónimo con otro NIF válido. Nunca casa por nombre parcial.
- NIF español con control erróneo (`easyocrTaxIdLooksInvalid()`) → no se busca por él; si no hay proveedor por nombre, se crea guardando el NIF tal cual se leyó y sin `tva_intra`. Alta normal: `easyocrApplyTaxIdToSociete()` deja el NIF sin prefijo en `idprof1` y `ES…` en `tva_intra` (también el alta de `findSupplierByCIF` en la pantalla).
- `draft_on_review` (solo lo manda `webhook_batch.php`): con algo que revisar (`review_codes`: `tax_id_invalid`, `tax_id_invalid_created`, `supplier_ambiguous_tax_id`, `supplier_ambiguous_name`, `supplier_by_name`, `supplier_by_name_only`, `lines_mismatch`, `header_mismatch`; decisión en `easyocrShouldForceDraft()`) la factura se queda en borrador y no se paga. Los motivos van siempre a `note_private`. `easyocrCheckHeaderTotals()` comprueba base+IVA+RE(−IRPF)=total.
- `batch.php`: las dos llamadas a `findSupplierByCIF` comprobaban `status === 'found'`, que el endpoint nunca devuelve (`'ok'`): el filtro por `fk_soc` de `checkInvoiceExists` no se aplicaba nunca. Ahora aceptan `'ok'`, filtran solo con un único proveedor (con varios, sin filtro) y mandan `readonly=1`: `findSupplierByCIF` en modo lectura no asciende clientes a proveedor. El relleno de ceros del DNI es solo variante de búsqueda y clave de comparación (`easyocrTaxIdKey()`): el NIF leído nunca se reescribe (un VAT irlandés antiguo tiene la misma forma). `easyocrOwnCountryCode()`: país propio con `$mysoc` o, en el ajax (`NOREQUIRESOC`), de `MAIN_INFO_SOCIETE_COUNTRY`.
- Candados `GET_LOCK` en orden fijo: `name_`+núcleo del nombre (si no hay `fk_soc`) y `tax_`+NIF sin prefijo; liberados con `$releaseLocks()`. Así `ESB…`, `B…` y un `BS…` mal leído del mismo proveedor nuevo no crean dos terceros. En MySQL <5.7 un segundo `GET_LOCK` suelta el primero (degrada a un candado).
- `webhook_batch.php`: `total_localtax1/2` salen de `surcharge_total`/`withholding_total` (los campos reales del micro); antes leía `localtax1/2`, que no existen.
- Revisión adversarial con subagente: 3 altos, 5 medios, 6 bajos; todos arreglados salvo L5 (un cliente pasa a proveedor aunque la factura salga `repeat`: inocuo).
- Pruebas: `tests/easyocr_lib_test.php` (funciones puras) y `tests/easyocr_integration_test.php` grupo «unattended supplier resolution (webhook)», comprobadas rompiendo cada arreglo.

### v2.8.1 — Factura dirigida a otra empresa

- Nueva guarda en `easyocrCreateInvoiceFromOCR()`: si `customer_tax_id` (normalizado, ≥5 caracteres) no es de la empresa y hay NIF propio configurado (`easyocrHasOwnTaxId()`), devuelve `error_code = customer_not_own_company`. Aplica también con `fk_soc`. Bypass: `EASYOCR_ALLOW_FOREIGN_CUSTOMER` (expuesto en `admin/setup.php`). Prueba en `tests/easyocr_integration_test.php` (grupo «foreign-customer guard»).

### v2.8.0 — Documentos recibidos de otros módulos

- `easyocr_recibir_documento()` + `lib/easyocr_inbox.lib.php`, tabla `llx_easyocr_inbox`, `inbox.php`, `ajax/inbox_file.php`, tarjeta con contador en `index.php`, precarga en `batch.php` y en `extract.php`. `EASYOCR_SCHEMA_REVISION` pasa a 2: la tabla llega sola a las instalaciones ya en marcha.
- Probado en navegador (Playwright headless, Dolibarr 18.0.8) con las constantes apuntando a un doble local: `batch.php?inbox[]=N` precarga los recibidos y `extract.php?inbox=N` los abre en el visor. Guía de la wiki pública: pendiente para el release.

### v2.7.4 — Una sentencia partida en dos líneas rompía la reparación en Dolibarr 14 y 15

- **`sql/llx_easyocr_webhook_log.alter.sql` tenía cada `ALTER TABLE` con un salto de línea antes del `ADD COLUMN`.** Dolibarr 14 y 15 leen estos ficheros sentencia a sentencia, así que la segunda mitad se ejecutaba suelta y MySQL la rechazaba por sintaxis en cualquier base que ya tuviera la columna. Medido en la 14.0.5 con las mismas cinco sentencias en una línea (pasan) frente a las partidas (no pasan); desde la 16 el fichero se tragaba bien, y por eso no había salido antes. Ahora hay una sentencia por línea, con un comentario en el propio fichero para que no vuelva a partirse.
- **Efecto sobre la 2.7.3:** ese error hacía que la revisión de esquema se diera por no aplicada y los catorce ficheros de `sql/` se reejecutaban en cada acceso en vez de una vez. El esquema quedaba correcto; no llegaba la marca.
- **La comprobación de errores ya no mira el valor que devuelve `run_sql()`**, que cambia de significado entre versiones (int en la 14, distinto control de errores tolerados en la 16+): filtra por el mensaje de la base de datos y cuenta «already exists» y «duplicate» como trabajo hecho. Cualquier otro error deja la revisión sin marcar para reintentarla en el siguiente acceso.
- Probado en Dolibarr **14.0.5** (la marca se graba y el anti-duplicados responde) y en la **16** sin cambios. Suites en verde.

### v2.7.3 — El módulo repara su propio esquema

- **Las tablas nuevas no llegaban a las instalaciones ya en marcha.** Dolibarr ejecuta la carpeta `sql/` **solo al activar el módulo** (`_load_tables()` es `protected` y se llama desde `init()`), así que una instalación actualizada sustituyendo ficheros se queda con el esquema viejo: la tabla no existe y cada llamada a la función que la usa falla con un `table doesn't exist` que el usuario no ve por ninguna parte. `_load_tables()` es **protected**: no se puede invocar desde fuera, así que la reparación replica su criterio (primero los `llx_*.sql` que no son clave, después los `.key.sql`, con `run_sql()` tolerando el «already exists»).
- **Medido en el ERP de la empresa**: `llx_easyocr_processed_files` faltaba desde que se añadió (2.7.0), con **165 errores** en el log y todos los documentos de ese periodo sin huella registrada — el anti-duplicados no detectaba nada. Reactivar el módulo a mano lo arregla, pero el aviso del ChangeLog no basta: hay que acordarse en cada actualización y se olvida.
- `easyocrEnsureSchema()` se ejecuta al cargar `lib/easyocr.lib.php` (todas las pantallas y el ajax la incluyen, siempre después de `main.inc.php`). Comprueba `EASYOCR_SCHEMA_REVISION` y, si la instalación no lo ha aplicado, lanza los SQL. La marca vive en `llx_const`, así que en el caso normal **no cuesta ninguna consulta**: las constantes ya están cargadas en `$conf->global`. Si algo falla no deja marca y el siguiente acceso lo reintenta.
- Probado sobre una instalación real en **Dolibarr 23.0.1 partiendo de la 2.4.5**, sin reactivar: creó la tabla, añadió `entity` a `llx_easyocr_webhook_log` y dejó el anti-duplicados operativo. Suites en verde: 159 + 89 aserciones.
- **Esta versión no necesita reactivar el módulo** al actualizar.

### v2.7.2 — Barrido de Dolibarr 24, PWA e inicialización del visor

- **Barrido completo en Dolibarr 24.0.1** (PHP 7.4.33) sobre el paquete publicado: las diez pantallas del módulo, plantillas con alta, edición y borrado verificados en base de datos, manifiesto y service worker del PWA, y la degradación sin servicio de IA. Ningún fallo bloqueante; cero errores de PHP del módulo. La compatibilidad declarada pasa a **V16–V24**.
- **`batch.php` lanzaba un `TypeError` y no inicializaba nada.** Comparte `js/scripts.js` con el visor, pero no trae su DOM: `init()` empezaba con `document.getElementById('pdfInput').addEventListener(...)` sin guarda, y sobre null eso aborta la función entera. No dependía de la versión de Dolibarr (habría fallado igual en la 21). `init()` comprueba ahora cada elemento antes de usarlo, y los pintores del visor solo se ejecutan si la página trae el visor.
- **El PWA instalaba el ERP en vez del escáner de gastos.** Dolibarr inyecta su propio manifiesto antes que el `$moreHead` de la página y el navegador se queda con el primero, así que el enlace estático del módulo se ignoraba. `scan-expense.php` retira ahora el manifiesto ajeno e instala el suyo desde un script en el `<head>` (el mismo patrón que usa `easyai`). Chrome lo confirma: nombre «EasyOCR — Gastos», `start_url` del escáner, 3 iconos y cero errores de manifiesto.
- **Los iconos del PWA no existían a su tamaño.** Se declaraba `img/easyocr.png` (32×32) como 192×192 y 512×512. Se añaden `img/pwa-192.png` y `img/pwa-512.png`, hechos desde el símbolo del logotipo. El `<meta name="viewport">` recibe además `viewport-fit=cover`.
- **El webhook responde sus errores como `application/json`.** Las salidas tempranas de `webhook_batch.php` no fijaban la cabecera y PHP las etiquetaba `text/html`; ahora pasan todas por `easyocrWebhookError()`.
- **Arranque del visor**: el desplegable de proveedores viene relleno al abrir la pantalla (antes, vacío hasta cargar un PDF) y el listado de plantillas explica cómo se crean, con enlace al visor.
- Suites en verde: 159 + 89 + 26 = 274 aserciones. Una clave nueva en los ocho locales.

### v2.7.1 — Proveedor por nombre, presupuestos de proveedor y dos fallos de versión
- **Fix Dolibarr 21.0.x (alta de proveedor):** `Societe::create()` de la 21.0.x llama a `getCountry()` (está dentro de `create()`; en la 22 y la 24 solo en `update()`) y esa función vive en `core/lib/company.lib.php`, que no carga `main.inc.php` en contexto ajax. Como el alta pone `country_code` con las dos primeras letras del CIF, un CIF cuyo par inicial no corresponda a ningún país activo terminaba en `Call to undefined function getCountry()`. Reproducido con el alta real y arreglado cargando la librería en `lib/easyocr.lib.php` y en `ajax/ajax_easyocr.php`.
- **Fix Dolibarr 24 (desplegable de proveedores):** hasta la 23, `Form::select_thirdparty_list()` solo pasa el filtro por el analizador de sintaxis universal si lleva paréntesis; la 24 lo pasa siempre y rechaza el SQL suelto (`Bad syntax of the search string` dentro del SQL → `DB_ERROR_SYNTAX` → pantalla de error técnico). Nueva `easyocrSupplierFilter()`: `(s.fournisseur:=:1)` desde la 16, SQL suelto en 14-15.
- **Etiqueta «Proveedor» (9.ª):** el rectángulo sobre el nombre busca el proveedor y lo deja seleccionado. `easyocrFindSuppliersByName()` (PHP, tildes y sufijos aparte) + acción `findSupplierByName`. Con varios candidatos no elige: avisa.
- **Presupuestos de proveedor:** `easyocrCreateInvoiceFromOCR()` acepta `document_type` (`invoice` por defecto / `supplier_proposal`); `easyocrAddDocumentLine()` encapsula las DOS firmas de `addline()` (FactureFournisseur pone las tasas antes de la cantidad y SupplierProposal al revés). El número del proveedor va a `ref_ext` — **`SupplierProposal::create()` del core NO persiste `ref_ext`, se escribe con un UPDATE después** — y es la clave del anti-duplicados; la nota privada guarda número, fecha, validez y descuadres; los totales no se fuerzan (suman líneas); nunca se paga; el PDF va a `supplier_proposal/`; requiere el módulo y su permiso de creación (`easyocrProposalModuleEnabled()`, que usa `isModEnabled()` porque `$conf->supplier_proposal->enabled` existe en la 16 y NO en la 21).
- **QA:** `tests/easyocr_integration_test.php` pasa de 75 a 89 aserciones. Las nuevas cubren el presupuesto (ref_ext, nota, 8 líneas, sin factura, sin pago, duplicado). En navegador se verificó sobre Dolibarr 21 el alta de los dos documentos y la etiqueta, y sobre la 24 las tres pantallas del desplegable.
- ⚠️ **En esa versión quedaba pendiente** el barrido completo del módulo en Dolibarr 24 (lotes, webhook, PWA); se cerró en la 2.7.2, que además subió la compatibilidad declarada a V16–V24.

### v2.7.0 — Fidelidad de línea, vinculación de producto y anti-duplicados
- **Fix CRÍTICO (precios ×1000):** `easyocrParseNumber()` recibía los importes como `float` nativo del JSON del micro, los convertía a cadena y les aplicaba la heurística de formato europeo: con 3 decimales, el separador se leía como millar y **3,434 € pasaba a 3.434 €**. Afectaba a proveedores que facturan con 3+ decimales por unidad, en extracción y en webhook. Ahora `int`/`float` se devuelven tal cual y la heurística solo se aplica a cadenas. Detectado por los tests de integración de esta versión.
- **Fix (líneas descuadradas):** el micro redondea `unit_price` a 2 decimales, así que 1.500 × 3,434 € llegaba como 1.500 × 3,43 = 5.145,00 € frente a los 5.150,50 € del documento → factura con líneas que no suman su total. `easyocrResolveLineUnitPrice()` reconcilia el precio impreso contra `net_amount` y, si no lo reproduce, deriva el precio del neto (recuperando 0,347 y 3,4337). `easyocrResolveLineDiscount()` añade el guardarraíl `qty × 0,005` para no confundir ese redondeo con un descuento (inventaba un 0,857 % en una línea de 1.000 ud). Fijado con las 8 líneas reales del TEST-01.
- **Fix (coma decimal):** la cantidad usaba `floatval()` (`3,5` → `3`) y las tasas/totales editados en el modal usaban `parseFloat()` (`21,5` → `21`). Ahora `easyocrParseNumber()` en PHP y `eoParseNum()` en JS.
- **Fix (datos incorrectos en producción):** el micro devuelve `discount_amount` por línea y el módulo lo ignoraba (solo leía `discount_percent`). En facturas con descuento en euros el descuento se perdía y, además, el `unit_price` reconstruido desde `net_amount` salía mal. Nueva **cascada de descuento** `easyocrResolveLineDiscount()`: `discount_percent` → `discount_amount / (qty × unit_price)` → **hueco implícito** entre `qty × unit_price` y `net_amount`. Doble umbral anti-ruido (absoluto 0,02 € y relativo 0,5 %) y descarte por encima del 90 % (lectura errónea del OCR).
- **Fix (doble descuento latente):** al reconstruir el precio unitario desde `total`, no se "des-descontaba", así que Dolibarr volvía a aplicar `remise_percent` sobre un importe ya neto. Extraído a `easyocrResolveLineUnitPrice()`, que siempre devuelve precio **bruto** (pre-descuento), como espera `addline()`.
- **Guard emisor/receptor** (`easyocrIsOwnCompanyTaxId()`): si el CIF extraído como proveedor es el de tu propia empresa, se aborta en vez de crearte a ti mismo como proveedor en `llx_societe`. También detecta `supplier.tax_id == customer.tax_id`. Escape: ajuste `EASYOCR_ALLOW_SELF_SUPPLIER` (OFF por defecto).
- **Contexto de receptor en el prompt** (`easyocrBuildReceiverContext()` + `easyocrAugmentInstructions()`): se antepone a `custom_instructions` el nombre y los IDs fiscales de `$mysoc` (con y sin prefijo de país) en `aiOcr`, `aiOcrStream` y lotes. Va **después** del gate de plan: es una salvaguarda de corrección del ERP, no una instrucción de usuario.
  - ⚠️ **Reglas del bloque (aprendidas rompiéndolo dos veces, con tests que las fijan):** (1) nada de procedimientos — "verifica antes de devolver", "vuelve a leer el documento" es carísimo con Gemini 2.5 Flash en salida estructurada y `thinking_budget=0`; (2) **nada de afirmaciones sobre el contenido** — decir "el proveedor es la otra empresa del documento" es falso si emisor y receptor coinciden, y ante lo imposible el modelo degeneró repitiendo `\n` en `supplier.address` hasta agotar los 8.192 tokens (~75 s + JSON truncado + `parse_error`). Solo identidad + "extract exactly as printed", en una línea.
  - Interruptor `EASYOCR_AI_RECEIVER_CONTEXT`, **OFF por defecto**: es lo único de v2.7.0 que toca la petición al servicio de IA. Apagado, el payload es idéntico al de v2.6.0 y `easyocrAugmentInstructions()` es un no-op. El guard server-side no depende de él.
- **Preselección de pago por histórico** (`easyocrGetSupplierPaymentDefaults()`): ficha del proveedor primero y, para lo que falte, la moda de las **3 últimas facturas** de ese proveedor (condiciones, modo y `fk_account`). El pago automático del webhook usa esa cuenta cuando no se indica ninguna.
- **Vinculación de producto por línea** en la revisión IA: nueva columna con badge de estado (✔ ref / — sin vincular), resolución automática vía acción `resolveProductCodes` (mismo orden que la creación: `ref_fourn` del proveedor → `ref`/`barcode`) y buscador inline. `searchProducts` ahora busca también por `ref_fourn` acotado al proveedor. Un `fk_product` elegido a mano **gana** sobre cualquier lookup.
- **Aviso de descuadre**: banner en el modal cuando la suma de líneas no cuadra con los totales del documento (tolerancia 0,05); en servidor, `easyocrCheckTotalsConsistency()` deja aviso en el log y devuelve `totals_warnings`. RE e IRPF no cuentan como IVA.
- **Anti-duplicados por huella** (`llx_easyocr_processed_files`, sha256): antes de gastar créditos se comprueba si el documento ya se procesó, en `aiOcr`, `aiOcrStream` y `batchUploadFile`. Nunca descarta en silencio: pregunta y permite `force_reprocess`. El hash se vincula a la factura creada.
  - **Parametrizable**: `EASYOCR_DUPLICATE_CHECK` (ON por defecto) y `EASYOCR_DUPLICATE_WINDOW_DAYS` (0 = sin límite). Con el check OFF se sigue registrando la huella, para que el histórico esté completo al reactivarlo. La ventana se calcula con `dol_now()` en PHP, no con `NOW()` de SQL (las fechas se guardan en GMT). Reprocesar un documento conocido refresca su `date_creation`: la ventana cuenta desde la última vez, no desde la primera.
- **Diálogos propios** (`EasyOcr.confirm()` en `js/scripts.js`): sustituye a `window.confirm()` en el aviso de duplicado (extract + batch), cancelar lote y papelera. Modal con clases del módulo, cierre con Escape/clic fuera, variante `danger`. Al ser asíncrono, `confirmReprocess()` recibe callbacks en vez de devolver booleano. ⚠️ `const EasyOcr = ...` **no** crea `window.EasyOcr`; por eso el IIFE lo asigna explícitamente al final.
- **Visor JSON** (`EoJsonViewer`, botón «JSON» del modal IA): puerto ES5 del componente `jv-*` del panel (`resources/views/partials/_json-viewer.blade.php`), sin la fuente de `fonts.bunny.net` del original. Árbol plegable, búsqueda con resaltado, copiar (con fallback a `execCommand` en HTTP plano) y pantalla completa. Se reconstruye en cada apertura y se destruye al cerrar el modal.
- **Guard de payload inutilizable** (`easyocrAiResultIsUsable()`): el servicio devuelve 200/`success` aunque el modelo no logre emitir JSON (`structured_data = {raw, parse_error}`). Antes se aceptaba y **se registraba la huella**, así que el reintento del mismo PDF se rechazaba por duplicado tras haber gastado créditos para nada. Aplicado en `aiOcr`, en `aiOcrStream` (el proxy SSE vigila el marcador `"parse_error"` en el flujo, con cola de 16 B por si cae partido) y en el cliente (`aiPayloadIsUsable()`). ⚠️ Las huellas registradas antes del arreglo persisten: hay que borrarlas de `llx_easyocr_processed_files` o aceptar el reproceso.
- **`import_key` es `varchar(14)`**: con `STRICT_TRANS_TABLES` un valor más largo no se trunca, revienta la sentencia entera y la factura se queda sin marca de origen. Se trunca a 14 y el fallo del `UPDATE` ya se loguea.
- 44 claves nuevas traducidas a los 8 idiomas (ca/de/en/es/fr/gl/it/pt).
- **Tests** (ninguno con dependencias externas): `php tests/easyocr_lib_test.php` (152, funciones puras) · `node tests/easyocr_jsonviewer_test.js` (26, visor + escapado XSS) · `php tests/easyocr_integration_test.php` (75, crea factura real en Dolibarr y relee la BD, todo en transacción con rollback) · `php tests/easyocr_e2e_test.php --spend-credits` (65, PDF real → IA real → factura real, **gasta créditos**).
- **Rendimiento medido del servicio** (no del módulo): TEST-01 ~10 s / 1.567 tokens de salida. Los PDFs 02 (emisor=receptor) y 03 (descuadre) hacen degenerar al modelo hasta su techo: **~77 s y 19.985 tokens**, con `parse_error`. Reproducible llamando al servicio **sin instrucciones**, con `EASYOCR_AI_RECEIVER_CONTEXT` apagado: no lo causa el módulo.
- **Migración:** requiere reactivar el módulo para crear `llx_easyocr_processed_files`.

### v2.6.0 — Escaneo de tickets de gasto desde el móvil (PWA, solo IA)
- **Feat:** nueva vista **`scan-expense.php`** mobile-first para que un empleado fotografíe un ticket de gasto y quede registrado en Dolibarr. Instalable como **PWA** (`manifest.json.php` + `sw.js.php`) con captura de cámara. **Solo IA**: sin plan con créditos muestra pantalla de bloqueo (reutiliza `easyocr_ajax_check_can_process()` / verdad operativa `/me`), con pre-flight antes de subir la foto y re-chequeo server-side.
- **Diana contable configurable** (`EASYOCR_EXPENSE_TARGET`, por entidad), 3 opciones: **nota de gastos** (`expensereport`, por defecto — correcto para "empleado que adelanta dinero", con reembolso nativo), **factura de compra** (reutiliza `easyocrCreateInvoiceFromOCR()`) o **pago diverso** (`easyocrCreateVariousPaymentFromOCR()` → `PaymentVarious`; requiere cuenta bancaria + método en ajustes; sin vínculo a empleado ni desglose de IVA).
- **Dependencia**: el descriptor declara `$this->depends = array('modExpenseReport')` para auto-activar el módulo Notas de gastos al activar EasyOcr (la diana por defecto lo necesita). Requiere reactivar EasyOcr para que surta efecto.
- Nueva **`easyocrCreateExpenseFromOCR()`** en `lib/easyocr.lib.php`: nota de gastos con `fk_user_author`=empleado, línea TTC→HT/IVA (`calcul_price_total`), foto adjunta al ECM y enlazada por línea (`fk_ecm_files`), proyecto (`fk_project`) y validación opcional.
- **Asociar a proyecto** en ambas dianas: añadido `fk_project` a `easyocrCreateInvoiceFromOCR()` (cabecera) y por línea en la nota de gastos.
- Ajuste **"Permitir validar gasto"** (`EASYOCR_EXPENSE_ALLOW_VALIDATE`): borrador por defecto; si se activa, el empleado puede validar desde el móvil. **Foto obligatoria.**
- Acciones AJAX `expenseOcr` (OCR de la foto: envía la imagen a `/ocr/base64` con `filename` correcto + `preprocess`, el micro la acepta nativa) y `newExpenseAI` (crea con dispatch por diana). Entrada de menú y tarjeta en `index.php` "Escanear gasto", CSS móvil (`css/scan-expense.css`), JS (`js/scan-expense.js` con corrección EXIF + resize en cliente, botón "Instalar app" vía `beforeinstallprompt`, menús Dolibarr ocultos con `dol_hide_topmenu/leftmenu`).
- 36 claves nuevas traducidas a los 8 idiomas (ca/de/en/es/fr/gl/it/pt).
- **Requisito PWA:** la instalación/service worker requiere HTTPS con certificado válido (en local Laragon, confiar la CA en el móvil).

### v2.5.6 — Pago automático de facturas creadas por el webhook
- **Feat:** el webhook (`webhook_batch.php`) puede ahora **marcar la factura como pagada**, registrando el pago en una **cuenta bancaria** y con un **método de pago**. Antes los parámetros `create_payment` / `payment_bank_id` / `payment_type_id` se pasaban vacíos/en cero, por lo que la factura se creaba pero nunca se pagaba (la lógica ya existía en `easyocrCreateInvoiceFromOCR()`, solo faltaba cablearla desde el webhook).
- **Doble fuente de configuración (la URL tiene prioridad):**
  1. **Config del módulo** (`admin/setup.php`, sección "Pago automático (Webhook)"): `EASYOCR_WEBHOOK_MARK_PAID` (toggle), `EASYOCR_WEBHOOK_BANK_ID` (selector de cuenta bancaria), `EASYOCR_WEBHOOK_PAYMENT_TYPE` (selector de método de pago).
  2. **Parámetros de URL** por lote: `?pay=1&bank_id=N&payment_type=N` sobrescriben la config global.
- **Requisito:** el pago solo se registra si la factura se crea **validada** (no borrador). Si `EASYOCR_INVOICE_DRAFT=1`, el pago se omite y se deja aviso en el log del webhook. También se avisa si se pide marcar pagada sin cuenta bancaria.
- Nuevas líneas de trazabilidad en el log del webhook (`create_payment`, `bank_id`, `payment_type`) y en `DEBUG-PARAMS`.
- 7 claves nuevas traducidas a los 8 idiomas (ca/de/en/es/fr/gl/it/pt). Selectores nativos Dolibarr `select_comptes` / `select_types_paiements` (este último con `nooutput=1` para evitar imprimir el contador de cuentas).
- Retrocompatible: con el toggle OFF y sin parámetros de URL, el comportamiento anterior (factura sin pago) se mantiene intacto.

### v2.5.4 — Rattachement de producto por referencia de proveedor (ref_fourn)
- **Fix:** `fk_product` ahora se resuelve buscando el `code` OCR en `llx_product_fournisseur_price.ref_fourn` filtrado por `fk_soc` (el `code` ES la referencia del proveedor). Antes solo se buscaba en `product.ref`/`barcode`, por lo que productos existentes cuya ref interna difiere del `code` (p.ej. `S057` con `ref_fourn` `04810007`) nunca se enlazaban y `fk_product` quedaba `null` (caso real de un cliente).
- Nuevo orden de matching en `easyocrCreateInvoiceFromOCR()`: **1)** `product_fournisseur_price.ref_fourn` por proveedor → **2)** `product.ref`/`barcode` (fallback) → **3)** auto-creación.
- **Auto-creación de productos** ahora es opt-in mediante el nuevo ajuste `EASYOCR_AI_AUTOCREATE_PRODUCT` (**OFF por defecto**) para no ensuciar el catálogo con duplicados. Toggle en `admin/setup.php` + 2 claves traducidas a los 8 idiomas (ca/de/en/es/fr/gl/it/pt).
- Log de trazabilidad cuando una línea empareja por `ref_fourn`.
- Retrocompatible: el fallback por `product.ref`/`barcode` se mantiene; con el toggle OFF, las líneas sin coincidencia quedan como línea libre (con su `ref` ya persistida desde 2.5.3). ⚠️ Cambio de comportamiento: la auto-creación, que antes era implícita, ahora requiere activar el ajuste.

### v2.5.3 — Persistencia del CODE OCR en la referencia de línea (Réf. produit fournisseur)
- **Fix:** el `code` extraído por la IA ahora se guarda en `llx_facture_fourn_det.ref` (campo "Réf. produit fournisseur"). Antes solo se usaba para resolver/crear `fk_product` y se perdía en la línea (caso real de un cliente en Dolibarr 23.0.2).
- `easyocrCreateInvoiceFromOCR()` en `lib/easyocr.lib.php`: la llamada a `FactureFournisseur::addline()` se amplía de 14 a 21 argumentos posicionales para pasar el `code` como `$ref_supplier` (parámetro 21). Posición verificada estable en el core Dolibarr v14→v23; el arg 17 `array_options` (`array()`) está protegido por `is_array()` en el core → sin riesgo en PHP 8.
- El `code` se captura ANTES del gate `skipProductMatch`, así se conserva también en líneas service/discount/surcharge/other (no solo product).
- Log del fallo de auto-creación de producto (antes silencioso) + `ref` añadido al `dol_syslog` de cada línea para trazabilidad.
- Retrocompatible: sin `code`, se pasa cadena vacía (comportamiento anterior intacto).

### v2.5.2 — Verdad operativa `/me` (sub overdue / bloqueos)
- Lectura de `status.can_process`, `status.block_code`, `status.block_message`, `subscription.is_overdue`, `quota.pages_available_now` introducidos por `easyOCR-PANEL` v2.5+.
- Botón "AI Extract" en `extract.php` se renderiza `disabled` con banner cuando hay bloqueo. Pantalla LOCKED en `batch.php`. Banner + filas nuevas en `admin/plan.php`.
- Helper compartido `easyocr_ajax_check_can_process()` en `ajax_easyocr.php` con cache estática por petición. Gates pre-flight en `aiOcr`, `aiOcrStream` y `batchCreateFromUploads`.
- Poller JS sincroniza el botón AI en tiempo real (cada 5 s) según `can_process`.
- 14 claves nuevas traducidas a los 8 idiomas (ca/de/en/es/fr/gl/it/pt).
- Retrocompatible: fail-open si la API antigua no expone `status.*`.

### v2.5.1 — Hardening Multiempresa
- Webhook batch lee `?entity=N` y fuerza `$conf->entity` (antes caía a 1 por `NOLOGIN`).
- Cross-tenant write/destrucción en `template_details` cerrado: nueva columna `entity`, queries acotadas y validación de pertenencia en `updateTemplate`.
- Logs/debug del webhook aislados por entidad en `entity_N/...`.
- Búsqueda de admin filtrada por entidad en `easyocrCreateInvoiceFromOCR()`.
- Typo `'atohtml'` → `'alphanohtml'` en GETPOST.
- Migración: `sql/llx_easyocr_template_details.alter2.sql`.

### v2.4.5 — Correcciones de issues (#1, #2, #3)
- Fix radio button estado factura ignoraba `EASYOCR_INVOICE_DRAFT` (#1)
- Fix fallback SSE→AJAX reutilizaba PDF anterior tras error (#2)
- Fix PDF adjuntos inaccesibles en facturas borrador por paréntesis en nombre (#3)
