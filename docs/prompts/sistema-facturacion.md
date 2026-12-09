# Prompt: Sistema de facturación electrónica multiempresa (BYT SOLUTION)

> Prompt revisado con el responsable. Las decisiones están en la sección 9. Lo que aún no está
> definido se indica explícitamente y no se debe inventar.

---

## 1. Objetivo

Construir, dentro del proyecto **aguilar-arce** (BYT SOLUTION, `https://www.bytsolution.com`), un
sistema de facturación electrónica **multiempresa** integrado con SUNAT, de autoservicio:

1. Una persona entra por el enlace de inicio de sesión, **se registra** (usuario y contraseña),
   **elige un plan** (Básico, Intermedio o Avanzado) y **paga** con tarjeta (Visa) o Yape.
2. Al pagar se activa su suscripción y entra a su panel.
3. En su panel **crea una o más empresas** y carga los datos para emitir ante SUNAT
   (certificado digital, usuario SOL, domicilio fiscal, series, WhatsApp, credenciales API SUNAT).
4. Tiene dos secciones principales:
   - **Ventas**: comprobantes que emite desde el sistema (facturas, boletas, notas de crédito),
     enviados a SUNAT, con XML, CDR y PDF, y envío por WhatsApp.
   - **Compras**: comprobantes recibidos, listados desde SIRE y descargados con json.pe
     (lo ya construido en `/descarga-sunat` y en los lotes del portal).
5. Consulta de DNI/RUC con la misma cuenta json.pe para autocompletar clientes.

La emisión se porta desde el proyecto **IziPay** (`C:\TFWS\Proyectos\IziPay`), que ya funciona en
producción para Dentamor. No se reescribe desde cero: se adapta a multiempresa y a la arquitectura
de aguilar-arce.

**IziPay/Dentamor queda tal como está**: es un sistema aparte que sigue en producción. Solo se
**lee** su código para copiarlo y adaptarlo dentro de aguilar-arce; no se modifica ningún archivo de
`C:\TFWS\Proyectos\IziPay`, ni su base de datos, ni sus contenedores (`dentamor_app`,
`dentamor_waha`). Dentamor no se migra al sistema nuevo.

---

## 2. Contexto: lo que YA existe en aguilar-arce (reutilizar, no duplicar)

- **Stack**: Laravel 13, Filament 5 (panel admin), Spatie Permission (roles `admin`, `operador`,
  `cliente`), Tailwind 4 + Vite, PHP 8.3, MySQL. `QUEUE_CONNECTION=database`, `CACHE_STORE=database`,
  `APP_TIMEZONE=America/Lima`.
- **Producción**: VPS Contabo con Docker. Contenedores `aguilararce_app` (php-fpm) y
  `aguilararce_queue` (`php artisan queue:work --timeout=320 --tries=1`), red `jemigra_jemigra_net`,
  MySQL en `jemigra_db`, código montado en `/var/www/aguilararce`. El servidor no tiene Node:
  los assets se compilan en local y se suben `public/build`.
- **Usuarios y portal**: `User` (`rol`, `activo`, `sin_limites`, `debe_cambiar_password`,
  `esAdmin()`, `esCliente()`, `puedeUsarPortal()`), login en `/acceder`, panel en `/panel`
  (middleware `cliente.activo`). **Hoy los clientes solo los crea el admin**: no hay registro público.
- **Planes y saldo**: `Plan` (`nombre`, `slug`, `periodicidad`, `consultas`, `precio`,
  `beneficios`, `destacado`), `Suscripcion` (`consultas_incluidas`, `consultas_usadas`, `inicia_at`,
  `expira_at`, `estado`), `Consumo`, `SuscripcionService::activar()`. `PlanSeeder` tiene hoy planes
  de *descargas* (Básico/Profesional/Corporativo, mensual y anual = 10× mensual).
- **Pagos**: `CulqiService` (checkout **Yape / tarjeta**), `PagoController` (`/pagos/checkout`,
  `/pagos/retorno`, webhook `/webhooks/culqi`), `Pedido`. El webhook **confirma el pago contra la
  API de Culqi** y activa con `DB::transaction` + `lockForUpdate` (idempotente). Tope por
  transacción `CULQI_MONTO_MAXIMO` = S/ 2,000 (límite de Yape). Mantener este diseño.
- **Compras (SIRE + json.pe)**:
  - `SireCredencial` (por usuario y RUC: `sol_usuario`, `sol_clave`, `sol_principal_*`,
    `client_id`, `client_secret`, cifrados), `SunatAuthService` (token OAuth por credencial),
    `SireRceService` (propuesta RCE: exportar → ticket → archivo; columnas del TXT ya mapeadas).
  - `JsonPeClientService` (`/sunat/xml` = 10 créditos, devuelve ZIP con XML + CDR; **no usar
    `/sunat/pdf`**), `JsonpeLedger` (presupuesto mensual por función; **registra también las llamadas
    fallidas**, porque json.pe las cobra), `ComprobanteCacheService` (caché de XML por 30 días, costo 0).
  - `Lote` / `LoteItem` / `DescargarComprobanteLote` (1 intento, `failed()` cierra el ítem) /
    `EmpaquetarLote`.
  - `PdfComprobanteService` + `resources/views/pdf/comprobante.blade.php`: PDF con el formato de la
    representación impresa de SUNAT generado desde el XML (QR con `chillerlan/php-qrcode`,
    `NumeroALetras`). Leyenda: "generada a partir de su XML" (no afirmar que la generó SUNAT).
- **DNI/RUC**: `DocumentoLookupService` (json.pe `/dni` y `/ruc`, con caché en `ConsultaDocumento` y
  registro en el ledger, función `facturador`).
- **Seguridad ya aplicada**: rate limiters con nombre (no `throttle:N,1` compartido por IP),
  credenciales del flujo público nunca persistidas, `UsuarioPruebaSeeder` bloqueado en producción.

---

## 3. Contexto: lo que hay en IziPay (portar y adaptar)

Proyecto Laravel 11 + Livewire + `greenter/lite` + dompdf, **una sola empresa** (Dentamor).

**Portar (con adaptación a multiempresa):**

| Pieza IziPay | Qué hace |
|---|---|
| `Company` + migraciones | RUC, razón social, nombre comercial, dirección, logo; domicilio SUNAT (`sunat_ubigeo`, departamento, provincia, distrito, urbanización, `sunat_establishment_code` = `0000`, email, teléfono); SOL principal y **secundario** (contraseñas con cast `encrypted`); certificado (`certificate_path`, `certificate_password` cifrada); `production` (beta/producción); series de producción y de beta; `whatsapp_enabled`, `whatsapp_session`. |
| `Services/Sunat/CertificateService` | Sube y normaliza `.pfx/.p12/.pem/.crt/.cer` a PEM; valida extensión real; detecta OpenSSL sin `openssl.cnf` (`OPENSSL_CONF`) y el *legacy provider* de .p12 antiguos. |
| `SeeFactory`, `CompanyBuilder`, `ClientBuilder`, `DocumentBuilder` | Arman el `See` de Greenter (beta/producción), emisor, cliente (consumidor final anónimo; DNI obligatorio en boletas desde S/ 700) y documento. |
| `InvoiceSender`, `ResponseMapper`, `SunatLogger` | Envío de factura/boleta/NC, guardado de XML y CDR, mapeo de códigos de respuesta, log. |
| `SeriesService` + `DocumentSeries` | Correlativo por empresa y serie con bloqueo en transacción; series beta (`BP01`, `FP01`, `BC01`, `FC01`) separadas de producción (`B002`, `F002`, `BC02`, `FC02` por defecto). |
| `SummaryService` + `SunatOperation` | Resumen diario de boletas, comunicación de baja de facturas, baja de boletas por resumen, consulta de tickets. Usa el **SOL secundario** (en beta puede caer al principal; en producción nunca). |
| `ConnectionTest` | Prueba de conexión con SUNAT desde la configuración de la empresa. |
| `Console/Commands/RetrySunatDocuments` (`sunat:reintentar`) | Reintenta envíos con error y refresca tickets. **En IziPay no está programado en el scheduler.** |
| `Services/WhatsApp/*` (WAHA) | `WahaClient` (texto y archivo, estado e inicio de sesión), `PhoneNormalizer` (código 51), envío del PDF del comprobante. |
| `PdfService` + `pdfs/invoice.blade.php` | PDF del comprobante emitido, con QR y logo de la empresa. Enlace público firmado (`signed`) para compartir. |
| Livewire `Invoices/*`, `Clients`, `Services`, `Sunat/DailySummary`, `Company/Settings` | Pantallas de emisión, NC, anulación, clientes, productos/servicios, resúmenes y configuración. Rehacer en el estilo de aguilar-arce. |

**Limitaciones de IziPay que NO se deben copiar:**

- Es monoempresa: `clients` y `services` no tienen `company_id`; `invoices` tiene
  `unique(serie, number)` global (debe ser por empresa).
- Solo IGV gravado 18 % (`tipAfeIgv` 10), unidad fija `ZZ`, cantidad entera, una sola razón de NC
  (`01` anulación de la operación).
- Reservas (`invoice_type = R`) y la carga del Excel "Reporte de Abono de Izipay"
  (`Payments/BulkInvoice`) son propias de Dentamor: **fuera de alcance**.
- No hay tareas programadas.

---

## 4. Requisitos funcionales

### 4.1 Registro, plan y pago
- Página pública de planes de facturación y registro desde el enlace de inicio de sesión
  (`/acceder` → "Crear cuenta"). Campos: nombre, correo, contraseña, teléfono, plan elegido,
  aceptación de términos. Verificación de correo antes de usar el sistema.
- Tras registrarse, checkout Culqi (tarjeta Visa o Yape) reutilizando `CulqiService` y el webhook
  existente. La cuenta queda **pendiente de pago** hasta que el webhook confirme; recién entonces
  se activa la suscripción.
- **Tope de Yape**: S/ 2,000 por transacción. Si el monto es mayor, el pago va **solo con tarjeta**.
  Hoy `PagoController` rechaza cualquier monto mayor a `CULQI_MONTO_MAXIMO` sin importar el medio:
  cambiarlo para que el tope aplique solo a Yape. Verificar en la documentación de Culqi cómo
  limitar los medios de pago del checkout (por ejemplo, ocultar Yape) según el monto; si no se puede,
  validar el medio en el webhook y no activar un pago con Yape mayor al tope.
- **Sin periodo de prueba gratis** (puede agregarse más adelante; dejarlo fácil de activar, pero
  apagado).
- **Renovación manual**: el checkout es de pago único. Avisar por correo antes del vencimiento
  (por ejemplo, 7 y 1 días antes) con un enlace para pagar el siguiente periodo. Al vencer sin
  pago, la cuenta queda en solo lectura: puede ver y descargar sus comprobantes, pero no emitir ni
  descargar compras nuevas. Un pago nuevo extiende desde la fecha de vencimiento si aún no venció,
  o desde la fecha de pago si ya venció.
- Cambio de plan (subir/bajar) y vista de consumo del periodo.

### 4.2 Empresas
- Un usuario puede crear tantas empresas como permita su plan. Al ingresar el RUC, autocompletar con
  json.pe `/ruc` (razón social, dirección, ubigeo, departamento, provincia, distrito, estado,
  condición).
- **RUC no ACTIVO** (dado de baja o suspendido): se **bloquea**; no se puede registrar la empresa.
- **RUC NO HABIDO**: se **avisa sin bloquear** ("tu RUC figura como NO HABIDO en SUNAT; podrías no
  poder emitir") y se deja continuar.
- Si json.pe no responde, no bloquear: permitir continuar y volver a verificar antes del paso a
  producción.
- **Un RUC solo puede pertenecer a una cuenta**: índice único sobre el RUC de la empresa (incluidas
  las eliminadas lógicamente, o liberar el RUC al eliminar definitivamente). Si alguien intenta
  registrar un RUC ya usado, mostrar un mensaje genérico ("este RUC ya está registrado; contáctanos")
  sin revelar qué cuenta lo tiene. El dueño de la cuenta puede dar acceso a otras personas (por
  ejemplo, su contador) como usuarios de esa misma cuenta.
- Asistente de configuración por pasos, con indicador de "lista para emitir":
  1. Datos y domicilio fiscal (debe coincidir con la ficha RUC; SUNAT rechaza si no).
  2. Certificado digital (`.pfx/.p12` + contraseña), mostrando titular y vencimiento; aviso antes
     de que venza.
  3. Usuario SOL principal (emisión) y secundario (resúmenes y bajas).
  4. Credenciales API SUNAT (`client_id`, `client_secret`) para Compras/SIRE (se reutiliza
     `SireCredencial` o se une a la empresa).
  5. Series de beta y de producción.
  6. Logo y WhatsApp.
  7. Prueba de conexión (`ConnectionTest`) y emisión de prueba en beta.
  8. Paso a producción solo por acción explícita del usuario, después de una emisión beta aceptada.
- Usuarios adicionales por empresa con roles (dueño / emisor / solo lectura) según el plan.

### 4.3 Ventas (comprobantes emitidos)
- Emisión **solo** de factura (01), boleta (03) y nota de crédito (07). Nota de débito, guía de
  remisión, retenciones y percepciones quedan fuera de esta versión.
- Cantidades con decimales, unidades del catálogo 03 y motivos de NC del catálogo 09.
- Afectaciones del IGV: **gravado, exonerado e inafecto** (IziPay solo tiene gravado; hay que
  agregar los otros dos en `DocumentBuilder`, totales y PDF).
- Moneda: **solo soles (PEN)**.
- Forma de pago: **contado y crédito con cuotas** (fechas y montos de cada cuota en el XML).
- Fuera de esta versión: dólares, detracciones, ICBPER, anticipos, retenciones y percepciones.
- Ventas muestra **solo los comprobantes emitidos desde este sistema**. La importación de ventas
  emitidas en otros sistemas (registro de ventas de SIRE) queda para una versión posterior.
- Listado con filtros (fecha, tipo, estado SUNAT, cliente), descarga de XML, CDR y PDF, reenvío,
  anulación (baja o resumen), resumen diario de boletas y reintento automático programado
  (`sunat:reintentar` en el scheduler, más un contenedor o cron de `schedule:run` en producción).
- PDF del comprobante emitido con la plantilla de formato SUNAT ya existente en aguilar-arce, más
  el logo de la empresa.
- Clientes y productos/servicios por empresa, con consulta DNI/RUC al crear clientes.

### 4.4 Compras (comprobantes recibidos)
- Por empresa y periodo: listar la propuesta RCE de SIRE (`SireRceService`) y descargar XML/CDR con
  json.pe (individual y por lote), con PDF generado desde el XML. Reutilizar `Lote`,
  `DescargarComprobanteLote`, `ComprobanteCacheService` y `JsonpeLedger`; no duplicar lógica.
- Cada descarga desde json.pe descuenta del cupo de compras del plan; las que vienen de caché no.
- Exportar el listado a Excel.

### 4.5 Consulta DNI/RUC
- Reutilizar `DocumentoLookupService` (caché + ledger) en Ventas (clientes) y en Empresas (RUC).
  Las consultas descuentan del cupo del plan.

### 4.6 WhatsApp
- Envío del PDF al cliente usando WAHA, con **una sesión por empresa** (nombre de sesión derivado
  del id de la empresa) vinculada escaneando un QR desde la configuración, mostrando su estado.
- Según las FAQ de WAHA, la imagen gratuita `devlikeapro/waha` admite sesiones ilimitadas. Usar un
  WAHA propio de aguilar-arce, separado del `dentamor_waha` de Dentamor (no compartirlo).
  Verificar en el despliegue qué variante de imagen se usa (Dentamor usa `devlikeapro/waha:gows`)
  y dónde guarda las sesiones, para que no se pierdan al reiniciar el contenedor.

### 4.7 Comprobante de BYT SOLUTION por el cobro de los planes
- Cuando Culqi confirma un pago (de un plan de facturación o de descargas), el sistema emite
  automáticamente a ese cliente la **boleta o factura de BYT SOLUTION** por el monto pagado, con la
  misma maquinaria de emisión, y se la envía por correo.
- La empresa emisora de BYT SOLUTION **aún no está definida** (RUC, razón social y si ya es emisor
  electrónico). Construir la función completa, pero **desactivada** hasta que el admin configure
  esa empresa desde el panel (RUC, certificado, SOL y series propias) y la active. Mientras esté
  desactivada, los pagos se activan igual y los cobros quedan registrados como "comprobante
  pendiente", para emitirlos cuando se active. No inventar ni dejar en el código un RUC de ejemplo.
- En el registro se piden los datos de facturación del cliente: DNI (boleta) o RUC (factura),
  autocompletados con json.pe.
- Si la emisión falla, el pago igual se activa y el comprobante queda pendiente de reintento; nunca
  se bloquea la activación por un error de SUNAT.

### 4.8 Administración (Filament)
- Cuentas, empresas, suscripciones y pagos; consumo por cuenta (comprobantes, DNI/RUC, compras);
  presupuesto json.pe por función en `JsonpeLedger`; suspensión de cuentas.

---

## 5. Planes (propuesta para validar)

### Costos de json.pe (precios del responsable, json.pe)

| Plan json.pe | Precio / mes | Créditos / mes | Costo por descarga de compra (10 créditos) |
|---|---|---|---|
| Básico (actual) | S/ 15 | 20,000 | S/ 0.0075 |
| Profesional | S/ 25 | 50,000 | S/ 0.005 |
| Enterprise | S/ 45 | 150,000 | S/ 0.003 |

- **Emitir comprobantes no consume json.pe** (se envían directo a SUNAT con Greenter).
- Consumen créditos: **Compras** (`/sunat/xml` = 10 créditos por comprobante, también cuando
  falla) y **DNI/RUC** (1 crédito por consulta de `/dni` o `/ruc`).
- El costo por descarga es mínimo; la restricción real es la **capacidad mensual** de la cuenta
  json.pe, que comparten todos los clientes y las funciones públicas (`facturador`,
  `descarga_simulador`). Los cupos de los planes deben sumar menos que esa capacidad, y hay que
  subir de plan json.pe a medida que crezcan los clientes.

### Planes de BYT SOLUTION

| | Básico | Intermedio | Avanzado |
|---|---|---|---|
| Empresas (RUC) | 1 | 3 | 10 |
| Usuarios | 1 | 3 | 10 |
| Comprobantes emitidos / mes | 150 | 800 | 3,000 |
| Consultas DNI/RUC / mes | 100 | 400 | 1,500 |
| Compras: descargas json.pe / mes | 100 (1,000 créditos) | 500 (5,000 créditos) | 2,000 (20,000 créditos) |
| Descarga de compras por lote | — | Sí | Sí |
| Envío por WhatsApp | — | Sí | Sí |
| Soporte | Correo | WhatsApp | Prioritario |
| Precio mensual | S/ 59 | S/ 129 | S/ 299 |
| Precio anual (10 meses) | S/ 590 | S/ 1,290 | S/ 2,990 (solo tarjeta: supera el tope de Yape) |

Precios y cupos **iniciales**: se revisarán con los socios. Por eso los planes, sus precios y
cupos se guardan en base de datos y se editan desde el panel admin; no van fijos en el código.
Un cambio de precio no afecta las suscripciones ya pagadas hasta su vencimiento.

Créditos json.pe por cliente usando todo su cupo: Básico 1,100 (1,000 de compras + 100 de
DNI/RUC), Intermedio 5,400 y Avanzado 21,500. Con el plan json.pe Enterprise (150,000 créditos)
caben, por ejemplo, 6 clientes Avanzado o 27 Intermedio a uso completo, sin contar las funciones
públicas. El panel admin debe avisar cuando la suma
de cupos vendidos se acerque a la capacidad contratada.

Los planes de descargas actuales (`PlanSeeder`: Básico, Profesional, Corporativo de `/paquetes`)
**se mantienen y se cobran aparte**, como un adicional: un cliente puede tener un plan de
facturación, un plan de descargas o ambos. Distinguirlos con un campo de tipo de plan y mostrar
los dos saldos en el panel. No mezclar sus cupos.

---

## 6. Requisitos técnicos y de seguridad

- **Multiempresa estricto**: toda tabla de negocio con `company_id`; políticas o *global scopes*
  para que un usuario solo vea sus empresas; pruebas que intenten acceder a datos de otra cuenta.
- Correlativo único por `(company_id, serie, number)` con bloqueo (como `SeriesService`).
- Contraseñas SOL, contraseña del certificado y `client_secret` con cast `encrypted`; certificados en
  disco privado, fuera de `public`, con nombre aleatorio; nunca en logs ni en respuestas JSON.
- No escribir credenciales ni secretos en código, seeders, `.env.example` ni README.
- Emisión y consultas a SUNAT en jobs de cola (el worker `aguilararce_queue` ya existe); los jobs
  que llaman a json.pe con `tries = 1`.
- Verificar la compatibilidad de `greenter/lite` con PHP 8.3 / Laravel 13 antes de portar.
  Tener en cuenta que IziPay usa `endroid/qr-code` y `simplesoftwareio/simple-qrcode`, y que
  aguilar-arce ya usa `chillerlan/php-qrcode`: usar uno solo.
- OpenSSL: los `.p12` antiguos necesitan el *legacy provider*; documentar `OPENSSL_CONF` para el
  contenedor de producción.
- Rate limiters con nombre para registro, login, checkout y consultas.
- Límites del plan aplicados en el servidor (no solo en la UI), con consumo atómico.

---

## 7. Lo que NO se debe hacer

- No ejecutar pruebas contra SUNAT ni json.pe reales; usar `Http::fake()` y los servicios de beta de
  SUNAT solo de forma manual, con datos de prueba.
- No usar datos de Dentamor ni del RUC de pruebas del responsable en código o seeders.
- No llamar a `/sunat/pdf` de json.pe.
- No pasar una empresa a producción automáticamente.
- No romper los flujos existentes (`/descarga-sunat`, portal `/panel`, lotes, webhook Culqi).

---

## 8. Entregables por fases

1. **Diseño**: modelo de datos (empresas, membresías, clientes, productos, comprobantes, series,
   operaciones SUNAT, planes de facturación y consumo), diagrama de pantallas y plan de migración.
   Detenerse y presentar antes de programar.
2. **Cuentas y pagos**: registro, verificación de correo, elección de plan, checkout Culqi,
   activación por webhook y límites del plan.
3. **Empresas**: asistente de configuración, certificado, SOL, prueba de conexión, beta/producción.
4. **Ventas**: emisión, NC, bajas, resumen diario, PDF, WhatsApp, reintentos programados.
5. **Compras**: integración del SIRE/json.pe existente por empresa.
6. **Administración, pruebas y despliegue**: Filament, pruebas de aislamiento entre cuentas, de
   límites y de flujos SUNAT con `Http::fake`/mocks; instrucciones de despliegue en Contabo
   (migraciones, scheduler, OpenSSL, WAHA).

Cada fase termina con pruebas en verde, resumen de cambios y lista de pendientes.

---

## 9. Decisiones tomadas

- Tipos de comprobante: solo factura, boleta y nota de crédito.
- Pagos mayores a S/ 2,000: solo con tarjeta (Yape tiene ese tope).
- WhatsApp: WAHA gratuito con una sesión por empresa, en un contenedor propio de aguilar-arce.
- IziPay/Dentamor: sigue aparte y no se modifica.
- Un RUC solo puede estar registrado en una cuenta.
- json.pe: plan Básico actual (S/ 15, 20,000 créditos); se sube de plan según la demanda.
  DNI/RUC = 1 crédito por consulta.
- Planes: se mantiene la propuesta (S/ 59, S/ 129, S/ 299) como valores iniciales editables.
- Sin prueba gratis por ahora. Renovación manual.
- Ventas: gravado, exonerado e inafecto; solo soles; contado y crédito con cuotas.
- BYT SOLUTION emite su boleta o factura a cada cliente al confirmar el pago de un plan.
- Los planes de descargas se mantienen y se cobran aparte.
- Ventas: solo lo emitido desde este sistema.
- RUC: bloquear si no está ACTIVO; solo avisar si está NO HABIDO.

## 10. Pendiente de definir (no bloquea el desarrollo)

- RUC y razón social con los que BYT SOLUTION factura a sus clientes, y si ya es emisor
  electrónico. La función se construye desactivada (ver 4.7).
- Precios y cupos finales de los planes, tras la reunión con los socios (se editan desde el panel).
