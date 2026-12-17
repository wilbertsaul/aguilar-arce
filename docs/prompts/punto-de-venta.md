# Prompt: Punto de venta (POS) para market, ferretería y hotel — MVP

> Actúa como arquitecto y desarrollador senior de Laravel, con experiencia en sistemas de venta y
> facturación electrónica en el Perú. Trabaja por fases. **Detente al terminar la fase 0** y espera
> aprobación. Si algo no está definido aquí, pregúntalo; no lo inventes. Las decisiones con valor
> por defecto están en la sección 11.
>
> El diseño de la fase 0 y la documentación de lo ya desarrollado están en
> [DOCUMENTACION.md](../DOCUMENTACION.md).

---

## 1. Objetivo

Convertir el sistema de facturación de **BYT SOLUTION** (proyecto `aguilar-arce`,
`https://www.bytsolution.com`) en un sistema de venta completo para tres tipos de negocio:

| Rubro | Qué debe resolver el primer día |
|---|---|
| **Market** | Vender rápido con lector de código de barras, controlar stock y cuadrar la caja. |
| **Ferretería** | Vender por unidad, metro, kilo o caja, cotizar y convertir la cotización en venta. |
| **Hotel** | Ver las habitaciones, reservar, hacer check-in, cargar consumos y cobrar al salir. |

Al crear cada empresa se elige su tipo de POS: **Market, Ferretería, Hotel o Ninguno**. Con "Ninguno" solo
se habilita el facturador, como está ahora.

Cada empresa trabaja con su logo, su régimen de IGV y sus propios usuarios, y emite sus boletas y
facturas con lo que **ya funciona**.

**El MVP está listo cuando** una empresa de cada rubro puede: abrir caja → vender → cobrar → emitir
el comprobante → imprimir el ticket → descontar stock o liberar la habitación → cerrar caja con el
dinero cuadrado, usando un usuario que no ve ninguna otra empresa.

---

## 2. Lo que ya existe (reutilizar, no duplicar)

**Stack:** PHP 8.3, Laravel 13, Livewire 4, Filament 5 (panel `/admin`), Tailwind 4 con Vite, MySQL,
colas en base de datos, `greenter/lite`, dompdf, `chillerlan/php-qrcode` y `openspout`. Las pruebas
usan SQLite en memoria. La aplicación del cliente vive en `/app`.

| Función | Dónde está |
|---|---|
| Cuenta que paga el plan, roles `dueno`, `emisor`, `lectura` | `Cuenta`, tabla `cuenta_user` (un usuario pertenece a **una sola** cuenta) |
| Empresas (RUC), certificado, usuarios SOL, beta/producción | `Empresa`, `EmpresaService`, `Livewire/Empresas/*` |
| Invitar, cambiar rol y quitar usuarios | `EquipoService`, `Invitacion`, `Livewire/Cuenta/Equipo` |
| Emisión de boleta, factura y nota de crédito | `EmisionService::emitir()` → cola `EnviarComprobante` → `EnvioSunat` |
| Anulación (baja y resumen diario) | `AnulacionService` |
| Cálculo de montos | `CalculoVenta` (lo usan la vista previa y la emisión) |
| Series y correlativos con bloqueo | `SerieService` |
| Clientes y productos por empresa | `Cliente`, `Producto`, `Livewire/Catalogo/*` |
| Consulta de DNI/RUC | `DocumentoLookupService` |
| PDF, correo y WhatsApp | `PdfComprobanteService`, `EnvioCorreo`, `EnvioWhatsApp` |
| Compras: listado SIRE, descarga, ZIP y Excel | `ComprasService`, `Lote`, `LoteItem`, `Livewire/Compras/Lista` |
| Planes, cupos y pagos | `Plan`, `CupoService`, `SuscripcionService`, Culqi |

**Estado real de lo que se pide cambiar** (verificado en el código):

- `empresas.logo_path` existe, pero no hay pantalla para subir el logo ni se usa en los PDF.
- **Los roles son de la cuenta, no de la empresa.** Hoy todo miembro ve **todas** las empresas.
- Productos y líneas nuevas arrancan siempre como Gravado (`10`). No hay afectación por empresa.
- `CalculoVenta::IGV` es una constante de 18 %, y `ComprobanteBuilder` la usa en el XML.
- Compras ya tiene "Descargar todo", solo desde el plan Intermedio. No permite **elegir varios**.
- No existen caja, medios de pago, stock, cotizaciones, habitaciones ni reservas.
- El lector de XML (`XmlComprobanteParser`) no devuelve el código de producto del proveedor.

---

## 3. Reglas que no se pueden romper

1. **Toda emisión pasa por `EmisionService`.** El POS no arma XML ni numera comprobantes por su cuenta.
2. **SUNAT:** boletas, facturas, notas y anulaciones se envían **solo con el usuario SOL secundario**.
   Las descargas de Compras usan **solo el principal**. Única excepción: MODDATOS en beta.
3. Solo un código numérico de SUNAT puede significar "aceptado". Un error HTTP es un error.
4. **Nunca confiar en un id enviado por el navegador.** Empresa, producto, caja, habitación y reserva
   se resuelven siempre desde el usuario autenticado. Un recurso ajeno responde 404.
5. Precios, descuentos, impuestos y totales se recalculan en el servidor.
6. Venta, pagos, stock, caja y comprobante se guardan en **una sola transacción**. Los envíos a SUNAT,
   correo y WhatsApp van a la cola después del commit.
7. Una venta cobrada **no se borra**: se anula o se devuelve, y deja rastro.
8. Sin secretos en código, seeders, `.env.example`, logs ni README. Las claves siguen cifradas.
9. Las pruebas automáticas **nunca** llaman a SUNAT, json.pe, Culqi, Brevo ni WAHA: se simulan.
10. No usar `/sunat/pdf` de json.pe, ni afirmar que un PDF lo generó SUNAT.
11. No tocar IziPay/Dentamor ni los demás proyectos y contenedores del servidor.
12. No romper lo existente: emisión, compras, `/descarga-sunat`, `/panel`, planes, pagos y cuenta interna.
13. Migraciones solo aditivas, probadas con datos existentes. No hacer commit, push ni despliegue sin
    que se pida.

---

## 4. Cambios transversales

### 4.1 Usuarios por empresa y aislamiento (hacer primero)

Al crear una empresa, el dueño asigna un **administrador de esa empresa**, que maneja todo su sistema
sin ver las demás.

- Nueva tabla `empresa_user` (`empresa_id`, `user_id`, `rol`, único por par). La pertenencia a la cuenta
  sigue en `cuenta_user`, con un nuevo rol `empresa`: pertenece a la cuenta, pero solo accede a las
  empresas que tenga asignadas.
- Roles por empresa y permisos del MVP. El **operador** es un solo rol que reúne ventas, caja, recepción y
  almacén, para que una persona pueda atender todo el negocio:

| Permiso | Administrador de empresa | Operador |
|---|:-:|:-:|
| Configurar la empresa, logo, SOL, certificado y series | ✔ | |
| Invitar y retirar al operador de **esa** empresa | ✔ | |
| Vender, cobrar, emitir y gestionar clientes | ✔ | ✔ |
| Cotizaciones (ferretería) | ✔ | ✔ |
| Abrir y cerrar su propia caja | ✔ | ✔ |
| Recepción: reservas, check-in, consumos, check-out y limpieza (hotel) | ✔ | ✔ |
| Crear habitaciones, tipos y tarifas, y bloquear por mantenimiento (hotel) | ✔ | |
| Ver productos y stock, y registrar ingresos a almacén | ✔ | ✔ |
| Consultar y descargar compras SUNAT | ✔ | ✔ |
| Crear productos, cambiar precios y ajustar stock | ✔ | |
| Anular, devolver o superar el descuento máximo | ✔ | |
| Ver cajas de otros, reportes, costos y márgenes | ✔ | |

- El operador ve solo lo que corresponde al tipo de POS de su empresa. Con "Ninguno", usa el facturador:
  emite comprobantes y gestiona clientes y compras.
- El administrador de empresa **no** ve plan y pagos, no crea empresas, no cambia el tipo de POS y no ve a los usuarios, clientes,
  ventas, archivos ni nombres de otras empresas.
- El formulario **Agregar empresa** incluye "Administrador de esta empresa": yo mismo, alguien del equipo o
  invitar por correo. Reutiliza `Invitacion`, guardando la empresa y el rol. **No** crear contraseñas
  para enviarlas por correo.
- **Usuarios incluidos en cada plan.** El administrador que compró la cuenta va **aparte**, y por cada usuario
  administrador de empresa se incluye **un operador**:

| Plan | Administrador (compró la cuenta) | Administradores de empresa | Operadores | Empresas | Total de personas |
|---|:-:|:-:|:-:|:-:|:-:|
| Prueba | 1 | 1 | 1 | 1 | 3 |
| Básico | 1 | 1 | 1 | 1 | 3 |
| Intermedio | 1 | 3 | 3 | 3 | 7 |
| Avanzado | 1 | 10 | 10 | 10 | 21 |

  - `max_usuarios` y `max_empresas` **conservan sus valores**; `max_usuarios` pasa a contar solo administradores
    de empresa. Agregar `max_operadores`, editable en Filament, con el mismo valor inicial que
    `max_usuarios` en cada plan. La cuenta interna de BYT sigue sin límites.
  - Hoy el dueño ocupa un lugar: debe dejar de ocuparlo en `EquipoService`, en las pantallas y en los textos de
    los planes.
  - Son **dos cupos separados**: un lugar libre de administrador no sirve para un operador, ni al revés. Las
    invitaciones pendientes ocupan el cupo de su rol.
  - Quien esté en varias empresas con el mismo rol cuenta una vez. Si es administrador en una y operador en otra,
    ocupa un lugar de administrador.
  - Lo normal es un administrador y un operador por empresa, pero el reparto es libre dentro de cada cupo.
  - Los miembros actuales con rol `emisor` o `lectura` ocupan cupo de operador. Nadie pierde el acceso al migrar,
    aunque supere el límite; solo se bloquean las altas nuevas.
- Los roles actuales `dueno`, `emisor` y `lectura` conservan el acceso que tienen hoy.
- **Centralizar el acceso** en un único punto, por ejemplo `User::empresasAccesibles()` más políticas, y
  reemplazar con él **todos** los usos de `cuenta()->empresas()` y `rolEnCuenta()` en componentes,
  controladores de archivos (PDF, XML, CDR, ZIP, Excel), anulaciones y servicios. `EmisionService`
  también valida el rol de la cuenta y debe aceptar los roles nuevos.
- Si el usuario tiene una sola empresa, entra directo a ella. Si tiene varias, hay un selector fijo arriba.

### 4.2 Alta y personalización de la empresa

Al crear la empresa se pide, además de lo actual:

- **Tipo de POS, obligatorio y sin opción premarcada.** Lo elige el dueño de la cuenta, que es quien compró
  el plan. Es **uno solo por empresa**, y una misma cuenta puede tener empresas de distinto tipo:

| Opción | Qué se habilita |
|---|---|
| **Market** | Facturador actual + base común del POS (sección 5) + market (sección 6) |
| **Ferretería** | Facturador actual + base común del POS + ferretería (sección 7) |
| **Hotel** | Facturador actual + base común del POS + hotel (sección 8), incluidos los productos para consumos |
| **Ninguno** | **Solo el facturador, como está ahora**: ventas, compras, clientes, productos y anulaciones |

  - Con "Ninguno" no aparecen caja, stock, cotizaciones ni habitaciones, y emitir no exige abrir caja. Sí se
    aplican las mejoras generales: logo, régimen de IGV, usuarios por empresa, descarga masiva y SSCO.
  - Se valida **en el servidor**, no solo en el menú: entrar por URL a un módulo no habilitado responde 404.
  - Las empresas que ya existen quedan en **"Ninguno"** y siguen funcionando igual.
  - Los roles son los mismos en los cuatro casos (administrador de empresa y operador); cambian los módulos que ven.
  - El dueño puede cambiar el tipo después, con confirmación. No se borra nada: lo del tipo anterior se oculta
    y vuelve si regresa a él. No se permite con una caja abierta, ventas en espera o estadías o
    reservas vigentes.
- **Régimen de IGV, obligatorio y sin opción premarcada:**
  - Gravada (IGV normal) → `10`;
  - Exonerada → `20`;
  - Inafecta → `30`.
- Productos y líneas nuevas toman esa afectación, y se puede cambiar por producto. Cambiar el régimen
  después **no** altera ventas pasadas. Para los productos existentes se ofrece actualizarlos en bloque,
  mostrando cuántos son y pidiendo confirmación. Las empresas actuales quedan como `10`.

En la configuración de la empresa:

- **Logo:** PNG, JPG o WebP, máximo 2 MB. Validar el contenido real, rechazar SVG, redimensionar y quitar
  metadatos. Usarlo en el menú, el POS, el ticket y los PDF **de ventas**. Los PDF de Compras
  muestran el comprobante del proveedor y **no** llevan este logo.
- Color principal con contraste legible, nombre comercial, dirección y teléfono del ticket, mensaje al
  pie y ancho de papel (58 u 80 mm).

### 4.3 Tasa de IGV configurable

La tasa deja de ser una constante. Cada línea del comprobante **guarda la tasa aplicada**, para que una
nota de crédito posterior use la original.

- Tabla de tasas por régimen y **fecha de vigencia**, editable solo por el admin de BYT.
- Régimen general: 18 %. Las empresas actuales y sus comprobantes guardados quedan en 18 %.
- **Hoteles y restaurantes MYPE que cumplan los requisitos** tienen una tasa especial. Según las fuentes
  consultadas, es **10.5 % en 2026 y 15 % desde el 1 de enero de 2027** (12 % de IGV + 3 % de IPM).
  **Confirmar con SUNAT y el contador antes de cargarla.**
- La empresa declara si le corresponde; el sistema no lo decide. El cambio de año se aplica solo, según
  la fecha de emisión.
- Verificar en beta cómo exige SUNAT informar la tasa especial en el XML.

### 4.4 Formularios de registro

- En `resources/views/auth/registro.blade.php`, quitar el título "Tu usuario" y cambiar la etiqueta
  "Nombre completo" por **"Usuario"**. En `invitacion.blade.php`, cambiar "Tu nombre" por "Usuario".
- Se sigue **iniciando sesión con el correo**. Para evitar otra confusión, debajo del correo debe decir:
  "Con este correo iniciarás sesión". Es solo un cambio de texto: no tocar la columna `name`.

### 4.5 Descarga masiva de compras

- Casilla por fila y casilla **"Seleccionar todos"**, que distinga entre "los de esta página" y "todos los
  del filtro".
- Botones **Descargar seleccionados** y **ZIP de los seleccionados**. Los que ya están descargados no se
  vuelven a pedir ni gastan cupo.
- Antes de empezar, mostrar cuántos se descargarán, cuántos usarán cupo y cuánto queda. Si no alcanza,
  avisar y dejar elegir; no fallar a la mitad sin explicación.
- Mostrar el avance, los errores por comprobante y "Reintentar los fallidos".
- Reutilizar `ComprasService::encolar()` y sus protecciones. Los ids recibidos se filtran por el lote del
  usuario.
- Si el XML baja pero falla el PDF, decir "PDF no disponible" en lugar de mostrarlo como completo.

### 4.6 Sujetos sin capacidad operativa (SSCO)

Son contribuyentes que, según SUNAT, emiten comprobantes sin contar con los medios para realizar esas
operaciones. Una compra a uno de ellos puede quedar sin crédito fiscal ni sustento de gasto, así que el
dato sirve sobre todo **en Compras y proveedores**.

**Fuentes oficiales** (revisadas el 16/12/2026; actualizadas al 30/11/2026):

| Lista | Página | Archivo | Columnas que se usan |
|---|---|---|---|
| SSCO con resolución firme | `https://www.sunat.gob.pe/padronesnotificaciones/sujeSinCapacidadOperativa.html` | `ssco/sujesincapacidadOperativa.xlsx` | RUC, razón social, resolución, fecha en que quedó firme, fecha de publicación |
| EIRL y sociedades cuyos titulares o socios son SSCO | `https://www.sunat.gob.pe/padronesnotificaciones/relacion-ssco.html` | `relacion-ssco/relacion-ssco.xlsx` | RUC, razón social, fecha de publicación |

Las rutas de archivo son relativas a `https://www.sunat.gob.pe/padronesnotificaciones/`. Base legal:
Decreto Legislativo 1532 y Decreto Supremo 319-2023-EF.

**Sincronización:**

- Comando programado **diario**. Descarga solo si cambió la fecha del archivo (`Last-Modified`).
- La primera lista **repite el RUC** en varias filas (una por representante o resolución): agrupar por RUC.
  Las fechas vienen como número de Excel.
- **No guardar** nombres ni documentos de representantes o socios: no hacen falta.
- Leer las columnas por su encabezado. Si cambia el formato, faltan columnas, llega vacío o trae muchas
  menos filas que antes, **conservar la lista anterior** y avisar al admin.
- Reemplazo en una transacción. Quien sale de la lista queda inactivo, con la fecha en que se detectó.
- URL fija en configuración, HTTPS verificado, tamaño y tiempo máximos.

**Dónde se ve:**

- **Compras:** etiqueta "Figura en la lista SSCO" junto al proveedor, filtro "Solo SSCO" y aviso al consultar
  el periodo.
- **Compras → Sujetos SSCO:** buscador por RUC o razón social, tipo de lista, fecha de actualización y
  enlace a la página de SUNAT.
- **Proveedores e ingreso a almacén:** aviso al elegir un RUC de la lista. Avisa, **no bloquea**.
- Los textos informan y recomiendan revisarlo con el contador. No afirmar que una compra "es falsa" ni
  que "no se puede deducir". Si la lista está desactualizada, decirlo; nunca mostrar "RUC limpio".

---

## 5. Base común del punto de venta

### 5.1 Venta y cobro

- Tabla `ventas`, separada de `comprobantes`: una venta puede tener **cero o un comprobante** principal y
  notas de crédito. Estados: en espera, cobrada, anulada, devuelta en parte o del todo.
- Pantalla de una sola página, usable con teclado, mouse y tableta: buscar o escanear, carrito, cliente
  y cobro.
- Documento: boleta, factura o **nota de venta interna**. Esta última lleva impreso "No es comprobante de
  pago" y la empresa la puede desactivar. No usarla para reemplazar la boleta obligatoria.
- Cliente: por defecto "Clientes varios". Consulta de DNI/RUC con el servicio actual. Se mantiene la
  regla que exige identificar al cliente en boletas de más de S/ 700.
- Medios de pago: efectivo, Yape, Plin, tarjeta y transferencia, con **pago mixto** y número de operación.
  Solo se **registran**: el MVP no se conecta a POS bancarios. Calcular el vuelto.
- Descuentos por línea y por total, con un máximo por rol.
- Ventas en espera para atender a otro cliente.
- **Un doble clic o un reintento no crea dos ventas:** clave única por intento.
- **Si SUNAT falla, la venta no se detiene.** El ticket sale y el comprobante queda en cola. Si SUNAT lo
  **rechaza**, se avisa al administrador y la venta queda como "requiere corrección".
- Si la empresa no está lista para emitir o se acabó el cupo, avisarlo **antes** de cobrar.

### 5.2 Ticket e impresión

- Ticket de 58 y 80 mm desde el navegador, con logo, datos del emisor, detalle, impuestos, total, medios
  de pago, hash, QR y texto de representación impresa. En beta conserva la marca "SIN VALIDEZ".
- También A4, correo y WhatsApp con lo ya construido.
- Reimprimir no vuelve a emitir.

### 5.3 Caja

- Cajas por empresa y turnos por usuario: apertura con monto inicial, ingresos y egresos con motivo, y
  cierre con conteo.
- El cierre muestra lo esperado y lo contado por medio de pago, y guarda la diferencia. No se puede vender
  en efectivo sin caja abierta. Un turno cerrado no se edita.

### 5.4 Productos y stock

- Ampliar `productos`: tipo (producto o servicio), código de barras, categoría, marca, costo, stock mínimo,
  controla stock, e imagen opcional.
- Presentaciones con factor de conversión: 1 caja = 100 unidades, cada una con su código y su precio.
- El stock se calcula con un **kardex de movimientos** que no se editan: compra, venta, devolución, ajuste y
  merma. Guardar además el saldo, actualizado con bloqueo para que dos cajas no vendan la última unidad.
- Por defecto no se vende sin stock. La empresa puede permitirlo.
- La devolución repone stock solo si el producto vuelve en buen estado. La **anulación repone cuando SUNAT la
  acepta**, no antes.
- Importar y exportar productos en Excel, con vista previa y errores por fila.
- Un almacén por empresa en el MVP.

### 5.5 Compras → almacén

- Desde una compra descargada, "Ingresar a almacén" lee el XML y propone las líneas. El usuario relaciona
  cada una con un producto suyo, o crea uno nuevo, e indica la presentación.
- El sistema recuerda esa relación por proveedor y código. Para eso, ampliar `XmlComprobanteParser`.
- Una compra no se puede ingresar dos veces. También hay ingreso manual.

### 5.6 Reportes

- Ventas por día, usuario, medio de pago y producto; cierres de caja; stock bajo; kardex; y margen estimado.
- Filtros por fecha y exportación a Excel. Siempre limitados a la empresa y al permiso del usuario.

---

## 6. Market

- El campo de búsqueda mantiene el foco. El lector de código de barras funciona como teclado: leer el mismo
  código suma cantidad.
- Venta por peso con decimales (kg), ingresando el peso a mano.
- Botones rápidos para productos sin código, como pan o verduras.
- Lotes con fecha de vencimiento, opcionales por producto, y aviso de próximos a vencer.
- **Bolsas plásticas (ICBPER):** monto por bolsa con fecha de vigencia. Según la Ley 30884 es S/ 0.50 desde
  2023; confirmarlo. No integra la base del IGV. Requiere ampliar el cálculo, el XML, el PDF y las notas
  de crédito. Validar en beta antes de activarlo.

## 7. Ferretería

- Venta por unidad, metro, kilo, galón y caja, con hasta 4 decimales y las presentaciones de 5.4. Agregar a
  `ComprobanteItem::UNIDADES` las unidades que falten, con el código oficial del catálogo 03.
- Búsqueda por código, marca, modelo, medida y ubicación en el almacén.
- Precio por mayor desde cierta cantidad.
- **Cotizaciones** con número propio, vigencia, PDF y envío por WhatsApp. Se convierten en venta con un clic,
  volviendo a revisar stock y avisando si cambió el precio. No reservan stock.
- Venta al crédito solo con **factura**, usando las cuotas que ya existen, y registro de abonos.
  La boleta sigue siendo al contado.

## 8. Hotel

Debe poder manejar un hotel real, de 5 o de 100 habitaciones, desde la configuración inicial hasta el reporte de
ocupación.

### 8.1 Apertura del hotel (configuración inicial)

Asistente para el administrador de la empresa. Se puede guardar a medias y retomar:

1. **Datos de operación:** hora de ingreso y de salida (por defecto 14:00 y 12:00), tolerancia y cargos por
   ingreso anticipado o salida tardía.
2. **Tipos de habitación:** simple, doble, matrimonial, triple, suite u otros creados por el hotel. Cada uno con
   capacidad, camas, servicios, fotos opcionales y tarifa base.
3. **Pisos y número de habitaciones:** indicar cuántos pisos hay y cuántas habitaciones por piso. El sistema
   **las genera numeradas** (101, 102… 201, 202…), con vista previa para corregir números, tipos y omitir las que no
   existen antes de guardar.
4. **Revisión:** total por piso y por tipo, y aviso de lo que falta, como un tipo sin tarifa.

Después se pueden **agregar habitaciones una por una o en bloque**, cambiarlas de tipo y desactivarlas. El número
no se repite dentro de la empresa. Una habitación con historial **no se borra, se desactiva**, y no se puede
desactivar con una estadía o reservas vigentes.

### 8.2 Habitaciones y tablero

- Tres datos independientes, para no mezclar estados:
  - **ocupación:** libre u ocupada;
  - **limpieza:** limpia, sucia o en limpieza;
  - **servicio:** habilitada o bloqueada por mantenimiento, con motivo y fechas.
- "Reservada" y "sale hoy" se calculan según las fechas; no se guardan como estado.
- **Tablero** por piso, con color **y texto**, filtros por tipo y estado, y el huésped, la salida y el saldo de cada
  habitación ocupada. Desde ahí se hace el check-in, se carga un consumo, se marca limpieza o se cobra.
- **Calendario** de habitaciones por día, para ver disponibilidad y crear reservas.
- Resumen del día: llegadas, salidas, ocupadas, libres, por limpiar y bloqueadas.

### 8.3 Tarifas

- Tarifa por tipo de habitación, con precio por temporada, por fin de semana y por persona adicional.
- Orden de prioridad claro cuando coinciden varias, y vista previa del precio noche por noche.
- La tarifa queda **fijada en la reserva**: cambiar los precios después no la altera. Modificarla a mano respeta el
  descuento máximo y queda registrada.

### 8.4 Reservas

- Estados: pendiente, confirmada, en estadía, finalizada, cancelada y no se presentó.
- Una reserva puede incluir **varias habitaciones** y pedir un tipo sin asignar todavía el número.
- Origen (mostrador, teléfono, WhatsApp, web u otro), huéspedes, hora estimada, adelanto y observaciones.
- Con bloqueo en base de datos: **dos reservas no se cruzan** en la misma habitación, y no se vende un tipo por encima
  de las habitaciones disponibles. El día de salida queda libre para otro ingreso.
- Confirmación por correo o WhatsApp con los servicios actuales.
- Cancelación o inasistencia: el hotel decide si devuelve o retiene el adelanto, con motivo. Su efecto tributario
  se valida con el contador.

### 8.5 Check-in y huéspedes

- Con reserva o directo en mostrador. Exige una habitación libre, limpia y habilitada.
- Titular y acompañantes: documento, nombres, nacionalidad y contacto, sin superar la capacidad. DNI con la consulta
  que ya existe; pasaporte y carné de extranjería, a mano.
- Historial de estadías del huésped y búsqueda para no volver a escribir sus datos.
- Ficha de registro imprimible para firmar.
- Guardar solo los datos necesarios, con acceso restringido. Confirmar con el asesor qué registro de huéspedes y qué
  requisitos para menores de edad exige la norma.

### 8.6 Cuenta de la estadía

- Cada estadía tiene una cuenta con noches, consumos (minibar, tienda, lavandería, cochera), cargos y pagos, y su
  saldo siempre visible. Los productos descuentan stock.
- Permite extender, acortar, **cambiar de habitación** conservando la cuenta y registrar daños.
- Un cargo equivocado se anula con motivo; no se borra.

### 8.7 Check-out y comprobantes

- Muestra el detalle, los adelantos y el saldo; cobra con los medios de pago de la base común, emite y deja la
  habitación **sucia**.
- Se puede **dividir la cuenta**: por ejemplo, hospedaje con factura a la empresa y consumos con boleta al huésped. También se
  puede emitir una sola factura por varias habitaciones. Cada cargo se factura **una sola vez**.
- No se cierra una estadía con saldo pendiente, salvo con factura al crédito autorizada por el administrador.
- **Adelantos:** cobrar por anticipado puede obligar a emitir comprobante en ese momento. Propuesta por
  defecto: emitir al recibir cada pago y, al salir, **solo por el saldo**, sin cobrar ni declarar dos veces.
  Validar con el contador antes de programarlo.
- **Huéspedes no domiciliados:** el hospedaje puede tratarse como exportación (operación `0202`), con requisitos
  y sustento propios. **Fuera del MVP**: no ofrecerlo ni simularlo con "inafecto".

### 8.8 Limpieza y mantenimiento

- Lista del día con habitaciones por limpiar, prioridad para las que tienen llegada, responsable (solo el nombre, sin
  necesidad de un usuario) y hora en que quedó lista.
- Bloqueo por mantenimiento con fechas. Si se cruza con una reserva, avisa y propone otra habitación.

### 8.9 Reportes del hotel

- Ocupación por día y por tipo, ingresos por hospedaje y consumos, tarifa promedio por noche vendida (ADR) e
  ingreso por habitación disponible (RevPAR). Las bloqueadas se informan por separado.
- Llegadas, salidas, huéspedes alojados, saldos pendientes, cancelaciones e inasistencias. Exportación a Excel.

---

## 9. Fuera del MVP

Venta sin internet, integración con POS bancarios o balanzas, varias sucursales o almacenes, guías de
remisión, notas de débito, Booking/Airbnb, cerraduras, restaurante con mesas, planillas, contabilidad, puntos
de fidelidad y aplicación móvil nativa. Dejar el diseño preparado para sucursales, sin construirlas.

---

## 10. Fases y entregables

| Fase | Contenido |
|---|---|
| **0. Diseño** | Modelo de datos, matriz de permisos, lista de todos los puntos de acceso por corregir, bocetos de las pantallas, riesgos y preguntas. **Detenerse y pedir aprobación.** |
| **1. Base** | Usuarios por empresa y aislamiento (4.1), alta con tipo de POS, logo y régimen de IGV (4.2), tasa por fecha (4.3) y formulario de registro (4.4). |
| **2. Compras** | Descarga masiva con casillas (4.5) y SSCO (4.6). Se puede publicar por separado. |
| **3. POS común + Market** | Ventas, caja, ticket, productos, stock y lo propio del market. |
| **4. Ferretería** | Presentaciones, precio por mayor, cotizaciones, crédito y compras → almacén. |
| **5A. Hotel: operación** | Apertura con generación de habitaciones, tarifas, tablero, check-in directo, cuenta de la estadía, limpieza y check-out. |
| **5B. Hotel: reservas** | Calendario, reservas de una o varias habitaciones, adelantos, temporadas, cuenta dividida y reportes de ocupación. |
| **6. Cierre** | Reportes, ajustes en Filament, prueba piloto en beta con una empresa por rubro, manual corto y despliegue. |

Cada fase termina con pruebas en verde, un resumen de cambios, los pasos para probarla a mano y los
pendientes. No empezar la siguiente si hay fallas de aislamiento, dinero o stock.

**Pruebas obligatorias:**

- Un usuario de la empresa A no puede ver, descargar ni modificar nada de la empresa B de **la misma
  cuenta**, ni cambiando ids en la URL o en Livewire. Cubrir todas las pantallas y los archivos.
- Cada tipo de POS habilita solo sus módulos. Con "Ninguno", el facturador funciona igual que hoy y las rutas
  del POS responden 404. Cambiar de tipo no borra datos.
- Límites por plan: el dueño no ocupa cupo; en Intermedio se rechazan el 4.º administrador de empresa y el 4.º
  operador, contando las invitaciones pendientes.
- El operador no puede, ni llamando directo al servidor, cambiar precios, ajustar stock, anular, ver costos ni
  configurar la empresa.
- Un usuario retirado pierde el acceso de inmediato. Los roles actuales conservan el suyo.
- Las tres afectaciones y cada tasa según la fecha, incluidos el 31/12/2026 y el 01/01/2027, y la nota de
  crédito con la tasa original.
- Hotel: generar habitaciones sin números repetidos; reservas contiguas, cruzadas y por tipo; cambio de habitación;
  extensión; cuenta dividida sin facturar dos veces un cargo; y bloqueo por mantenimiento sobre una reserva.
- Doble clic al cobrar, dos cajas vendiendo la última unidad y dos reservas para la misma habitación.
- SUNAT acepta, rechaza o no responde, y su efecto en venta, stock y caja.
- El cierre de caja cuadra con pagos mixtos, devoluciones y egresos.
- Descarga masiva con cupo justo, insuficiente y archivos ya descargados.
- Lista SSCO válida, sin cambios, vacía, con columnas distintas y con SUNAT caída.
- Regresión completa de lo que ya existe.

La concurrencia se prueba también en **MySQL**, porque SQLite en memoria no reproduce sus bloqueos.

**Calidad:** español claro, uso con teclado, contraste suficiente, y pantallas probadas en 360 px, tableta y
escritorio. La búsqueda de productos debe responder en menos de 300 ms en el servidor con 10,000 productos.

**Despliegue:** VPS con Docker, sin Node en el servidor (los assets se compilan en local). Indicar respaldo,
migraciones, reinicio de cola y scheduler, y cómo volver atrás. Verificar que los archivos que crea la cola
los pueda leer PHP-FPM: ya causó errores 404 en Compras.

---

## 11. Decisiones por confirmar

Usar el valor por defecto en el diseño y pedir confirmación al presentar la fase 0.

| # | Decisión | Valor por defecto |
|---|---|---|
| 1 | ¿Quién crea empresas, elige su POS y asigna a su administrador? | **Confirmado:** el dueño de la cuenta, que es quien compró el plan, desde `/app`. El admin de BYT conserva su panel actual. |
| 2 | Usuarios y empresas por plan | **Confirmado:** 1 administrador (quien compra la cuenta) + los usuarios del plan + 1 operador por cada usuario. Intermedio: 1 + 3 + 3, con 3 empresas. Ver la tabla de 4.1. |
| 3 | Precios y cupos de comprobantes | **Confirmado:** se quedan como están. El responsable los ajustará más adelante; no cambiarlos. Deben seguir siendo editables desde el panel. |
| 4 | ¿Qué planes incluyen el POS? | Un permiso nuevo por plan, apagado hasta que se defina. Si el plan no lo incluye, el alta muestra las cuatro opciones, pero solo permite "Ninguno" e indica qué plan se necesita. Si el plan deja de incluirlo, la empresa conserva sus datos y puede consultarlos, sin ventas nuevas en el POS; el facturador sigue según su plan. |
| 5 | ¿La selección múltiple de compras será para todos los planes? | Igual que hoy: desde Intermedio. |
| 6 | ¿El administrador de empresa puede cambiar las claves SOL y pasar a producción? | Sí, con confirmación y registro de quién lo hizo. |
| 7 | ¿La nota de venta interna estará disponible? | Apagada por defecto. |
| 8 | Tasa especial de hoteles, ICBPER, adelantos y registro de huéspedes | No activar en producción sin el visto bueno del contador. |
| 9 | ¿Qué rubro sale primero? | Market, porque construye la base que usan los otros dos. |
| 10 | ¿El hotel también alquila por horas? | **Confirmado:** no, solo por noche. |
| 11 | ¿Habrá un máximo de habitaciones por plan? | Sin límite. |

---

## 12. Primera respuesta esperada

Entrega solo la **fase 0**:

1. Resumen de lo entendido y contradicciones encontradas con el código actual.
2. Modelo de datos con tablas, relaciones, índices y migración de los datos existentes.
3. Lista de archivos que hoy dan acceso por cuenta y cómo pasarán a ser por empresa.
4. Flujo de venta, caja y stock, con lo que ocurre si SUNAT falla o rechaza.
5. Bocetos de: alta de empresa, POS, cierre de caja, compras con casillas y tablero del hotel.
6. Estimación por fase, riesgos y preguntas pendientes.

No escribas código de la fase 1 hasta recibir aprobación.
