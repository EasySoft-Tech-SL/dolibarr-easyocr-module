# Guía de usuario de EasyOcr

EasyOcr lee las facturas de proveedor en PDF y las registra en Dolibarr sin teclear los datos. Funciona en dos modos:

* **Modo Clásico** (incluido, sin coste): extrae el texto del propio PDF con PDF.js. Tú marcas con rectángulos dónde está cada dato.
* **Modo IA**: el documento se envía al servicio de [easyocr.es](https://easyocr.es), que devuelve proveedor, líneas, impuestos y totales estructurados. Tiene plan gratuito de 10 páginas al mes.

## Instalación

### Instalación manual


1. Descarga el módulo desde la página de releases.
2. Extrae el archivo en el directorio `htdocs/custom/` de tu Dolibarr.
3. El módulo debe quedar en: `htdocs/custom/easyocr/`.
4. Inicia sesión en Dolibarr como administrador.
5. Ve a **Inicio → Configuración → Módulos/Aplicaciones**.
6. Busca "EasyOcr" y haz clic en **Activar**.

### Desde Dolistore


1. Inicia sesión en tu instancia de Dolibarr como administrador.
2. Ve a **Inicio → Configuración → Módulos/Aplicaciones → Desplegar/Instalar módulos externos**.
3. Busca "EasyOcr" e instala.

### Actualización


1. Sustituye la carpeta `htdocs/custom/easyocr/` por la de la nueva versión.
2. Entra en el módulo: los cambios de base de datos se aplican **solos** en el primer acceso. Desde la 2.9.0 también se registran solos los menús nuevos y el trigger del módulo.

En versiones anteriores a la 2.7.3 había que **desactivar y volver a activar** el módulo después de actualizar. Dolibarr solo ejecuta los ficheros de `sql/` al activarlo, así que una actualización que solo cambiaba ficheros dejaba el esquema viejo y las funciones nuevas fallaban en silencio. En Dolibarr 14 y 15 conviene la 2.7.4 o posterior: con la 2.7.3 el cambio no llegaba a aplicarse solo.

## Activación

Tras instalar, activa el módulo desde **Inicio → Configuración → Módulos/Aplicaciones**, buscando "EasyOcr" y haciendo clic en **Activar**. Después, entra en la configuración del módulo y da los permisos de EasyOcr a los usuarios que vayan a usarlo (el administrador no hereda los permisos del módulo).

## Configuración

En la pestaña de configuración del módulo:

* **Modo IA**: clave API y URL del servicio. La clave se obtiene en [easyocr.es](https://easyocr.es). Sin clave, el módulo funciona en Modo Clásico. La URL tiene que empezar por `https://`.
* **Probar conexión**: comprueba, con la URL y la clave guardadas, que el servicio responde, y te dice cuántas páginas te quedan. Si algo falla, te dice qué: clave no válida, sin conexión o servicio caído.
* **Dirección de aviso (webhook)**: es la dirección a la que el servicio avisa cuando termina cada documento de un lote. Lleva un token propio de tu empresa. No la compartas: quien la tenga puede crear facturas. Si crees que se ha filtrado, pulsa **Regenerar token**. Los lotes que estén en marcha con la dirección anterior ya no podrán crear sus facturas.
* **Crear facturas como borrador**: si está activado, las facturas se crean sin validar para que las revises antes.
* **Ventana de detección de duplicados**: durante cuántos días se avisa de que un documento ya se procesó.
* **Crear productos automáticamente**: si una línea trae un código que no existe en el catálogo, el módulo crea el producto.
* **Permitir tu propia empresa como proveedor**: desactivado por defecto, evita que un documento en el que tu empresa es el emisor acabe creándote a ti mismo como proveedor.
* **Permitir facturas dirigidas a otra empresa**: desactivado por defecto. Si el CIF del destinatario que lee la IA no es el de tu empresa, la factura no se registra y verás el motivo (en un lote, ese documento queda en error y el resto sigue). Para que funcione, el CIF de tu empresa tiene que estar en **Inicio → Configuración → Empresa/Organización**; si no lo está, o si el documento no trae el CIF del destinatario, se registra como siempre.
* **Automatización por webhook**: cuenta bancaria y forma de pago con las que marcar como pagadas las facturas que llegan por esa vía.
* **Escanear gasto**: si el gasto del móvil se registra como nota de gastos o como factura de compra, y si se permite validarlo.
* **Detectar la plantilla al abrir el PDF**: activado por defecto. Ver [Reutilizar plantillas](#reutilizar-plantillas).
* **Facturas en otra moneda**: si se convierten las facturas que vienen en otra moneda, los tipos fijos por moneda y dónde queda la factura, con Multidivisa o sin ella. Ver [Facturas en otra moneda](#facturas-en-otra-moneda).

Hay además dos pestañas informativas: **Telemetría y Protección de Datos** y **Acuerdo de Licencia**.

## Uso

### El menú del módulo

EasyOcr aparece como menú propio en la barra superior. Dentro tiene estas secciones:

* **Cargar Pdf** — el visor para procesar documentos.
* **Envío por lotes** e **Historial de lotes** — procesamiento masivo (Modo IA).
* **Escanear gasto** — vista para el móvil.
* **Documentos recibidos** — los PDFs que han dejado otros módulos.
* **Plantillas** — las zonas guardadas por proveedor.
* **Facturas** — el historial de documentos procesados.
* **Registro de facturas recibidas** — cada documento de un lote que termina el servicio, con su resultado.
* **Terceros duplicados** — terceros que probablemente son la misma empresa.

### Procesar una factura paso a paso (Modo Clásico)


1. Entra en **EasyOcr → Cargar Pdf** y sube el PDF (botón de carga o arrastrándolo).
2. En el panel derecho elige la etiqueta y dibuja un rectángulo sobre el dato en el PDF:

| Etiqueta | Para qué |
|----------|----------|
| 1 Con fecha de | Fecha del documento |
| 2 Factura | Número de factura del proveedor |
| 3 HT totales | Base imponible |
| 4 Precio total | Total con impuestos |
| 5 IVA    | Cuota de IVA |
| 6 Descripción | Texto de la línea |
| 7 CIF/NIF | Identificación fiscal del proveedor |
| 8 Vencimiento | Fecha de vencimiento |
| 9 Proveedor | Nombre del proveedor |


3. **Etiqueta 9 (Proveedor)**: al marcar el nombre en el PDF, el módulo lo busca entre tus proveedores y lo deja seleccionado en el desplegable. Compara sin tener en cuenta tildes, puntos ni sufijos societarios, así que "S.L." con puntos y sin ellos es lo mismo. Si varios proveedores encajan con ese nombre, no elige ninguno y te avisa para que lo selecciones tú. Nunca crea un proveedor por su cuenta.
4. **Guarda la plantilla** con el nombre que quieras (por ejemplo "Factura Estándar Proveedor X"). Queda asociada al proveedor y se reutiliza en los siguientes documentos.
5. Pulsa **Generar**. En la ventana de confirmación revisa los datos y elige qué documento crear: **factura de proveedor** o **presupuesto de proveedor**. Confirma y el documento queda creado en Dolibarr.

### Procesar con el Modo IA


1. Entra en **EasyOcr → Cargar Pdf**, sube el PDF y pulsa el botón de extracción con IA.
2. El módulo devuelve el documento estructurado: proveedor (con su CIF y dirección), número y fecha, líneas con cantidad, precio e impuestos, y totales.
3. Se abre la ventana de revisión. Ahí puedes corregir cualquier campo, vincular cada línea con un producto del catálogo, elegir si el documento nace validado o en borrador, indicar el diario contable y, si el documento va a ser un presupuesto, cambiar el tipo.
4. Si las líneas no cuadran con los totales impresos, el módulo te avisa antes de crear nada.
5. Confirma y el documento se crea con su PDF adjunto.

### Presupuestos de proveedor

La extracción puede acabar en factura o en presupuesto de proveedor. Para los presupuestos:

* Hace falta el módulo **Presupuestos de proveedor** activo en Dolibarr y el permiso de creación. Si falta alguno de los dos, la opción aparece en gris con el motivo al lado.
* El número que trae el documento del proveedor queda como **referencia externa** del presupuesto, y su nota privada recoge la fecha y la validez del documento, además de los avisos si las líneas no cuadran con los totales.
* Nace en borrador o validado según el ajuste del módulo, igual que las facturas.
* Un presupuesto no se paga: al elegirlo, el bloque de pago desaparece de la ventana.
* Si vuelves a procesar el mismo documento del mismo proveedor, el módulo lo detecta y te lleva al presupuesto que ya existe.

### Reutilizar plantillas

Cuando abres un PDF en **Cargar Pdf**, EasyOcr lee su texto y busca el CIF/NIF o el nombre de los proveedores que tienen plantilla. Si encaja con uno solo, aplica su plantilla (las zonas y las instrucciones para la IA), deja seleccionado el proveedor y te lo dice en un aviso: «Plantilla detectada por NIF» o «por nombre». Si encaja con varios, te avisa y no elige. No usa la IA ni gasta créditos, y tu propia empresa, que aparece en todas las facturas que recibes, nunca cuenta. Desde la 2.10.3 tampoco cuentan las direcciones web ni los correos: que el emisor tenga su web en `usuario.github.io` no convierte la factura en una de GitHub. Un PDF escaneado no tiene texto que leer, así que en ese caso la plantilla se elige a mano.

Una plantilla con solo instrucciones para la IA, sin zonas (por ejemplo, la de un proveedor sin CIF/NIF), se detecta y se aplica igual.

Para elegirla a mano:

1. Ve a **EasyOcr → Plantillas**.
2. Selecciona una plantilla guardada.
3. Carga un nuevo PDF del mismo proveedor.
4. La plantilla aplica las selecciones automáticamente.

### Envío por lotes (Modo IA)


1. Ve a **EasyOcr → Envío por lotes** y sube varios PDF a la vez.
2. El módulo los procesa en cola; puedes seguir el avance en **Historial de lotes**.
3. Al terminar, revisa el resultado por documento.

Las facturas de un lote se crean solas, sin pasar por el visor. Para el proveedor, EasyOcr busca primero el CIF/NIF, lleve o no el prefijo del país y aunque venga con etiquetas como «NIF IVA» o «VAT No.». Si no lo encuentra, busca un proveedor que se llame igual (sin contar `S.L.`, `S.A.` y similares). Solo si tampoco aparece, lo da de alta. Si al final la factura no se puede crear, el proveedor que se había dado de alta para ella se borra.

La factura se queda en **borrador**, aunque tengas configurado validarlas, y no se marca como pagada, cuando:

* el CIF/NIF leído no es válido (por ejemplo, un `5` leído como `S`);
* el proveedor se ha encontrado por el nombre y no por el CIF/NIF;
* hay varios terceros con ese CIF/NIF y el nombre no deja claro cuál es, o varios proveedores con ese nombre;
* la base más los impuestos no da el total, o las líneas no suman la base;
* no se han leído los totales del documento (la factura se queda con la suma de sus líneas);
* el proveedor que encaja está **cerrado** en Dolibarr;
* Dolibarr no ha podido validarla.

El motivo aparece en la nota privada de la factura y en **Registro de facturas recibidas**, donde sale con la insignia **Por revisar** y se puede filtrar por ese estado. En el inicio del módulo, la tarjeta **Facturas esperan revisión** te lleva a la lista de facturas pendientes. Revísala, corrígela si hace falta y valídala tú.

Si el servicio repite el aviso de un documento que ya se procesó, no se crea otra factura. Y si llegan a la vez dos documentos de un proveedor nuevo, el segundo espera a que el primero lo dé de alta, así que no se crea dos veces.

Cada lote se procesa con los permisos de quien lo lanza. Si ese usuario no puede crear facturas de proveedor, no se crea ninguna; si no puede validarlas, quedan en borrador; si no puede dar de alta terceros, no se crean proveedores nuevos; y si no puede registrar pagos, no se pagan. En todos los casos el motivo queda en el registro.

Si una importación anterior dejó proveedores repetidos, abre **Terceros duplicados**. Lista los terceros que comparten CIF/NIF y los proveedores con el mismo nombre, con cuántas facturas tiene cada uno, y marca como **Sugerido** el que tiene más. Pulsa **Fusionar en este** en el que quieras conservar: se abre la fusión de Dolibarr en su ficha, y ahí eliges el otro tercero, que se elimina después de pasar sus facturas y documentos a este.

Si marcas como pagadas las facturas del lote, la cuenta y la forma de pago tienen que encajar: una cuenta de caja solo admite efectivo. La cuenta tiene que existir, estar abierta y ser de tu empresa; si no, la factura se crea sin pago y el motivo queda anotado. El pago automático se configura solo en la configuración del módulo: desde la 2.9.0, añadir `?pay=1&bank_id=...` a la dirección del webhook ya no cambia nada. Una factura que se queda en borrador no se paga, y queda «por revisar» con el motivo. La configuración te avisa si no encajan, y si el banco rechaza un pago, la factura queda pendiente de pago con el motivo en su nota.

#### Después de actualizar a la 2.9.0

Los lotes nuevos usan ya la dirección de aviso con token. Los que se enviaron antes de actualizar llevan la dirección antigua: se siguen aceptando durante **30 días**, pero esas facturas se crean sin registrar el pago. La configuración te dice hasta qué día. Si llamas al webhook desde otro sistema propio, copia la dirección nueva de la configuración antes de esa fecha.

### Proveedores sin CIF/NIF

Muchas facturas de fuera de la Unión Europea (y alguna de dentro) no traen identificación fiscal. Si en la ficha de ese proveedor has escrito su **nombre en el campo CIF/NIF**, EasyOcr lo entiende: no lo trata como un CIF/NIF mal escrito, busca el proveedor por el nombre y le asigna la factura sin crear otro.

* En un lote, la factura queda en borrador para que compruebes que el proveedor es el correcto, porque se ha encontrado por el nombre.
* Si algún día la IA lee en el documento un CIF/NIF real de ese proveedor, la factura va igualmente a él y queda para revisar, con el aviso en la nota. Es buen momento para guardar ese CIF/NIF en su ficha.

### Facturas en otra moneda

Si la factura viene en dólares, libras o cualquier otra moneda, EasyOcr la pasa a la tuya él solo. La IA lee la moneda del documento (la ves en la ventana de revisión y la puedes corregir) y el módulo convierte los importes con el tipo de cambio de referencia que publica el Banco Central Europeo para el día de la factura. Da igual cuándo la proceses: una factura del 19 de noviembre usa el tipo del 19 de noviembre, y si ese día no hubo publicación, el del último día anterior.

Si prefieres un tipo fijo para alguna moneda, ponlo en **Configuración → Facturas en otra moneda**, una por línea: `USD=0,87` significa que 1 dólar vale 0,87 de tu moneda. Para esa moneda manda el fijo y las demás siguen con el del BCE.

Dónde acaba la factura depende de si tienes activo el módulo **Multidivisa** de Dolibarr:

* Con Multidivisa y la moneda dada de alta en ella, la factura se guarda en su moneda, con los importes tal como vienen en el PDF, el tipo aplicado y su contravalor. Si marcas el pago, se registra en esa moneda.
* Sin Multidivisa, o con la moneda sin dar de alta, la factura se registra convertida y los importes originales quedan en la nota privada.

Sea cual sea el caso, la nota privada de la factura y el aviso que ves al crearla dicen de qué moneda venía, sus totales impresos y el tipo usado.

EasyOcr no activa Multidivisa por su cuenta, porque afecta a todos los documentos del ERP. Desde su configuración tienes el enlace para activarla y el de dar de alta las monedas.

Con Multidivisa activa, EasyOcr compara además la moneda del documento con la de la ficha del proveedor. Si no coinciden, o si no se leyó la moneda y la ficha dice una distinta de la tuya, la factura queda para revisar (en un lote, en borrador), porque puede que la moneda se haya leído mal. Si la ficha del proveedor no tiene moneda, te avisa para que la pongas.

En el visor con plantilla, sin IA, aparece el desplegable **Moneda del documento** cuando hay otra moneda posible, con la del proveedor ya elegida.

Si el BCE no responde en ese momento, la factura no se crea: vuelve a intentarlo en unos minutos (en un lote, el servicio lo reintenta). Si es una moneda que el BCE no publica, pon un tipo fijo para ella.

#### Después de actualizar a la 2.10.0

Si ya usabas EasyOcr, la conversión viene **desactivada**. Si alguna plantilla tiene instrucciones para la IA del tipo «convierte a euros multiplicando por 0,87», con las dos cosas a la vez los importes se convertirían dos veces. Quita de esas plantillas solo la frase que convierte (el resto de sus instrucciones sigue valiendo) y después activa **Convertir los documentos en otra moneda** en la configuración.

### Documentos recibidos de otros módulos

Otros módulos de EasySoft Tech S.L. pueden dejarte documentos en EasyOcr en vez de que los subas a mano. Hoy lo hace **EasyScan**, que digitaliza papel y entrega cada documento en esta bandeja.

#### Cómo llegan

No tienes que hacer nada: cuando el otro módulo termina de digitalizar, copia el PDF a la bandeja de EasyOcr. Lo verás en **EasyOcr → Documentos recibidos**, y en el inicio del módulo la tarjeta de esta sección muestra cuántos hay pendientes.

Cada documento aparece en una lista con su origen (por ejemplo EasyScan), quién y cuándo lo entregó, y —si venía junto a una factura de proveedor— cuál es esa factura. Si ese mismo documento ya había pasado antes por el servicio de IA, la lista te lo advierte para que no lo pagues dos veces.

Recibir un documento no cuesta nada: no se envía al servicio al llegar, solo se guarda en tu instalación. El consumo de páginas de tu plan llega cuando tú decides procesarlo.

#### Cómo se procesan en lote


1. En **EasyOcr → Documentos recibidos**, marca con la casilla los que quieras procesar (o usa la casilla de la cabecera para seleccionarlos todos).
2. Pulsa **Procesar en lote**. Los documentos seleccionados se cargan en la pantalla de envío por lotes, como si los hubieras elegido a mano.
3. En esa pantalla, revisa las opciones y pulsa **Procesar**. Hasta ese momento no se ha enviado nada: el coste del lote se aplica aquí, con las mismas páginas de plan que cualquier otro PDF.
4. Cuando el servicio acepta el lote, esos documentos pasan a **Enviado en lote** y puedes seguir su resultado en **Historial de lotes**.

Si prefieres ir de uno en uno, cada fila tiene un botón para **abrir el documento en el visor**; al crear la factura desde ahí, el documento queda como **Procesado**, enlazado a la factura que ha generado.

Un documento que no se llegue a enviar (por ejemplo, un duplicado que el usuario decide saltarse) sigue pendiente, y lo puedes volver a mandar o descartar cuando quieras.

#### Cómo se descartan

En cada fila, el botón de la papelera **descarta** el documento. Te pide confirmación y, al aceptar, borra el fichero de la bandeja de EasyOcr y su registro. Los documentos ya procesados también se pueden descartar: desaparecen de la bandeja, pero la factura que crearon sigue en Dolibarr.

### Escanear un gasto desde el móvil (Modo IA)


1. Abre **EasyOcr → Escanear gasto** en el móvil y añádelo a la pantalla de inicio si quieres tenerlo a mano.
2. Haz una foto al ticket: la IA extrae los datos y el gasto se registra como nota de gastos o como factura de compra, según la configuración del módulo.

### Ver las facturas procesadas

En **EasyOcr → Facturas** tienes el historial, con filtros por proveedor, por referencia y por estado (**Pendientes de revisar** muestra las que siguen en borrador), y el enlace a cada documento creado en Dolibarr.

## Solución de problemas

### El PDF no se carga

* Comprueba que el archivo sea un PDF válido y que tengas permisos de acceso.
* Revisa la consola del navegador (F12) para ver el error.

### No se extrae el texto

* El PDF puede ser una imagen escaneada sin capa de texto. En ese caso usa el Modo IA.
* Comprueba que el PDF contenga texto seleccionable: si puedes seleccionarlo con el ratón, el Modo Clásico puede leerlo.

### El rectángulo no coge el dato

* Ajusta el zoom del PDF para dibujar con más precisión.
* Las plantillas guardadas se pueden editar para recolocar las zonas.

### El desplegable de proveedores sale vacío

* Un usuario solo ve los terceros de los que es comercial asignado: pide que te asignen el proveedor, o usa un usuario con ese tercero asignado.

### Al crear un proveedor da un error técnico

* Actualiza el módulo: desde la 2.7.1 está corregido el fallo de Dolibarr 21.0.x que terminaba en "Call to undefined function getCountry()".

### «Probar conexión» dice que no conecta

* Revisa que la URL del servicio sea la correcta (normalmente `https://app.easyocr.es`) y que el servidor de Dolibarr tenga salida a internet.
* Si dice que la clave no es válida, cópiala de nuevo desde [app.easyocr.es](https://app.easyocr.es).

### Un lote antiguo deja de crear facturas

* Pasados 30 días desde la actualización a la 2.9.0, la dirección de aviso antigua ya no se acepta. Las facturas de esos documentos se crean a mano desde el lote o volviendo a enviarlos.

### Un documento recibido no aparece, o sale como "Fichero no encontrado"

* Si el origen acaba de entregarlo, recarga la página: la lista se lee al abrirla.
* El estado "Fichero no encontrado" significa que el PDF ya no está en la carpeta de la bandeja (por ejemplo, porque alguien lo borró a mano del servidor). Puedes descartar la fila.
* Un documento de otra entidad no aparece en la tuya: cada entidad ve solo sus documentos.

## Compatibilidad

* Dolibarr 16 o superior (compatible hasta la 24; la 2.9.0 está probada sobre la 18.0.8 y la 24.0.1).
* PHP de 7.4 a 8.5.
* MySQL 5.7+ / MariaDB 10.2+ o PostgreSQL 10+.

## Soporte

* Email: [info@easysoft.es](mailto:info@easysoft.es)
* Web: [www.easysoft.es](https://www.easysoft.es)

> Nota: esta guía se irá completando con capturas de pantalla.
