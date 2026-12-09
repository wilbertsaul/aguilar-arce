# Fase 1 — Diseño del sistema de facturación multiempresa

> Basado en [prompts/sistema-facturacion.md](prompts/sistema-facturacion.md). Este documento se
> presenta para aprobación **antes de escribir código**. Nada de esto está implementado todavía.

---

## 1. Hallazgos que condicionan el diseño

Revisé el código de aguilar-arce y de IziPay. Esto cambia o precisa el prompt:

| # | Hallazgo | Consecuencia |
|---|---|---|
| H1 | `greenter/lite` (v5.5) depende de `greenter/gre-api`, que exige **Guzzle 7**. aguilar-arce tiene **Guzzle 8.3.1**. Composer lo resuelve bajando Guzzle a 7.17.4 (Laravel 13 acepta ambas). Lo probé en modo simulación, sin cambiar nada. | Hay que aceptar bajar Guzzle a 7. Afecta solo al cliente HTTP; las pruebas existentes deben seguir pasando. |
| H2 | Greenter exige la extensión **`soap`** de PHP. En local está. En el contenedor `aguilararce_app` de producción **no lo sé** (no salió en la revisión). | Verificar en el servidor; si falta, reconstruir la imagen con `soap`. |
| H3 | IziPay usa Greenter **5.3**; la versión instalable hoy es **5.5** (y `xmldsig` 6.0, cambio mayor). | Al portar, probar firma y envío en beta antes de dar por buena la emisión. |
| H4 | `SuscripcionService::activar()` **vence todas** las suscripciones activas del usuario al activar una nueva, y la nueva empieza desde hoy. | Si un cliente con plan de descargas compra un plan de facturación, **perdería el de descargas**; y renovar antes de vencer haría perder días. Hay que separar por tipo de plan y extender desde el vencimiento. |
| H5 | `MAIL_MAILER=log` en `.env.example`. No sé qué usa producción. | Registro con verificación de correo y avisos de renovación necesitan un SMTP real en producción. |
| H6 | Producción no tiene contenedor de **scheduler** (solo app y queue). IziPay tampoco programa `sunat:reintentar`. | Agregar un contenedor `aguilararce_scheduler` con `schedule:run` (como `altoque_scheduler`). |
| H7 | aguilar-arce ya trae **Livewire** (dependencia de Filament 5). | Se puede reutilizar el enfoque Livewire de IziPay sin agregar paquetes. |
| H8 | `SireCredencial` es por **usuario + RUC** y la usan el portal de descargas y los lotes. | No se toca. Compras de una empresa arma la credencial en memoria desde la empresa (mismo patrón que `ListarPreviewSunat`). |

---

## 2. Conceptos

- **Cuenta**: el cliente que paga. Tiene un dueño y puede tener más usuarios (por ejemplo, su
  contador). Es la unidad de aislamiento: nadie ve datos de otra cuenta.
- **Empresa**: un RUC emisor dentro de una cuenta. Un RUC pertenece a una sola cuenta.
- **Plan de facturación**: se contrata por cuenta. Define empresas, usuarios y cupos mensuales.
- **Plan de descargas**: el que ya existe (`/paquetes`). Sigue siendo por usuario y se cobra aparte.

---

## 3. Modelo de datos

### 3.1 Tablas nuevas

**`cuentas`**
| Columna | Tipo | Nota |
|---|---|---|
| id | bigint | |
| owner_user_id | FK users | dueño |
| nombre | string | |
| fact_tipo_doc | char(1) | `1` DNI (boleta) / `6` RUC (factura): datos para el comprobante de BYT |
| fact_num_doc, fact_nombre, fact_direccion | string | autocompletados con json.pe |
| estado | enum | `pendiente_pago`, `activa`, `vencida` (solo lectura), `suspendida` |
| timestamps | | |

**`cuenta_user`** — `cuenta_id`, `user_id` (**único**: un usuario pertenece a una sola cuenta),
`rol` (`dueno`, `emisor`, `lectura`), timestamps.

**`empresas`**
| Grupo | Columnas |
|---|---|
| Identidad | `cuenta_id`, `ruc` (**único global**, incluye eliminadas), `razon_social`, `nombre_comercial`, `logo_path` |
| Domicilio fiscal | `direccion`, `ubigeo` (6), `departamento`, `provincia`, `distrito`, `urbanizacion`, `cod_establecimiento` (`0000`), `email`, `telefono` |
| Estado SUNAT | `sunat_estado`, `sunat_condicion`, `sunat_verificado_at` |
| SOL | `sol_usuario`, `sol_clave` (*encrypted*), `sol2_usuario`, `sol2_clave` (*encrypted*) — principal y secundario |
| Certificado | `certificado_path` (disco privado, nombre aleatorio), `certificado_clave` (*encrypted*), `certificado_titular`, `certificado_vence_at` |
| API SUNAT (SIRE) | `api_client_id` (*encrypted*), `api_client_secret` (*encrypted*) |
| Ambiente | `produccion` (bool), `produccion_at`, `beta_aceptado_at` (última emisión beta aceptada) |
| WhatsApp | `whatsapp_enabled`, `whatsapp_session` |
| | `timestamps`, `softDeletes` |

**`series`** — `empresa_id`, `tipo_doc` (01/03/07), `serie` (4), `ambiente` (`beta`/`produccion`),
`siguiente` (uint), `activa`. Único `(empresa_id, serie)`. Correlativo con `lockForUpdate`
(como `SeriesService` de IziPay). Por defecto: beta `FP01`, `BP01`, `FC01`, `BC01` (las mismas de
IziPay, válidas en beta); producción `F001`, `B001`, `FC02`, `BC02` (distintas de las de beta para
no chocar con el índice único). **Editables**: el cliente puede tener ya series en uso.

**`clientes`** — `empresa_id`, `tipo_doc` (catálogo 06: `1`, `6`, `4`, `7`, `0`), `num_doc`,
`nombre`, `direccion`, `email`, `telefono`. Único `(empresa_id, tipo_doc, num_doc)`.

**`productos`** — `empresa_id`, `codigo`, `descripcion`, `unidad` (catálogo 03), `afectacion`
(`10` gravado, `20` exonerado, `30` inafecto), `precio` (con IGV si es gravado), `activo`.

**`comprobantes`** (ventas)
| Grupo | Columnas |
|---|---|
| Identidad | `empresa_id`, `cliente_id`, `tipo_doc` (01/03/07), `serie`, `numero` — **único `(empresa_id, serie, numero)`** |
| Fechas | `fecha_emision`, `fecha_vencimiento` |
| Pago | `forma_pago` (`contado`/`credito`), `moneda` (`PEN`) |
| Totales | `op_gravadas`, `op_exoneradas`, `op_inafectas`, `igv`, `total` |
| Nota de crédito | `comprobante_ref_id`, `motivo_codigo` (catálogo 09), `motivo_descripcion` |
| SUNAT | `ambiente`, `estado_sunat`, `sunat_codigo`, `sunat_descripcion`, `sunat_notas`, `hash`, `xml_path`, `cdr_path`, `pdf_path`, `enviado_at`, `sunat_operacion_id` |
| Envío | `cliente_email`, `cliente_telefono`, `whatsapp_estado`, `whatsapp_enviado_at`, `whatsapp_error` |
| Auditoría | `creado_por` (user), `timestamps` |

**`comprobante_items`** — `comprobante_id`, `producto_id` (nullable), `codigo`, `descripcion`,
`unidad`, `cantidad` decimal(12,4), `afectacion`, `valor_unitario` decimal(14,6),
`precio_unitario`, `valor_venta`, `igv`, `total`.

**`comprobante_cuotas`** — `comprobante_id`, `numero`, `monto`, `fecha_pago` (solo crédito).

**`sunat_operaciones`** — como en IziPay, con `empresa_id`: resumen diario (`RC`) y comunicación de
baja (`RA`), `ticket`, `estado`, `codigo`, XML y CDR.

**`suscripcion_cupos`** — `suscripcion_id`, `recurso` (`comprobantes`, `consultas_doc`,
`compras`), `periodo` (`YYYY-MM`), `incluido`, `usado`. Único `(suscripcion_id, recurso, periodo)`.
Consumo atómico: `UPDATE … SET usado = usado + 1 WHERE … AND usado < incluido`. Los planes anuales
renuevan cupos cada mes.

### 3.2 Cambios a tablas existentes (columnas nuevas, *nullable*, sin romper lo actual)

| Tabla | Cambio |
|---|---|
| `planes` | `tipo` (`descargas` por defecto / `facturacion`), `max_empresas`, `max_usuarios`, `cupo_comprobantes`, `cupo_consultas_doc`, `cupo_compras`, `permite_lote`, `permite_whatsapp`, `soporte` |
| `suscripciones` | `cuenta_id` (para planes de facturación; los de descargas siguen con `user_id`) |
| `pedidos` | `cuenta_id`, `comprobante_estado` (`pendiente`/`emitido`/`error`/`no_aplica`), `comprobante_id` (comprobante de BYT) |
| `lotes` | `empresa_id` (lotes de Compras de una empresa; los del portal de descargas quedan en `null`) |
| `settings` | claves `facturacion_plataforma.empresa_id` y `facturacion_plataforma.activa` (comprobante de BYT, apagado por defecto) |

### 3.3 Reglas de aislamiento
- Todo modelo de negocio con `empresa_id` usa un *global scope* que filtra por las empresas de la
  cuenta del usuario autenticado, más *policies* por rol (`dueno`, `emisor`, `lectura`).
- Las rutas reciben la empresa activa desde la sesión (selector en la cabecera), nunca un
  `empresa_id` libre del formulario.
- Pruebas específicas que intentan leer, emitir o descargar con datos de otra cuenta.

---

## 4. Servicios (portados de IziPay o nuevos)

| Servicio | Origen | Adaptación |
|---|---|---|
| `Facturacion\CertificadoService` | `CertificateService` | Sin cambios de lógica; guarda titular y vencimiento |
| `Facturacion\SeeFactory`, `EmisorBuilder`, `ClienteBuilder` | IziPay | Reciben `Empresa`; mensajes en el lenguaje de la app |
| `Facturacion\DocumentoBuilder` | `DocumentBuilder` | **Nuevo**: exonerado/inafecto, cantidades decimales, unidades, motivos de NC, cuotas |
| `Facturacion\EmisionService`, `RespuestaSunat` | `InvoiceSender`, `ResponseMapper` | Por empresa; corre en job de cola |
| `Facturacion\SerieService` | `SeriesService` | Por `(empresa, serie)` |
| `Facturacion\ResumenService` | `SummaryService` | Resumen diario y bajas con SOL secundario |
| `Facturacion\PruebaConexion` | `ConnectionTest` | Sin cambios de lógica |
| `Facturacion\PdfVentaService` | nuevo | Reutiliza la plantilla formato SUNAT ya hecha + logo |
| `WhatsApp\WahaClient`, `TelefonoNormalizer` | IziPay | Sesión por empresa; WAHA propio |
| `CupoService` | nuevo | Consumo atómico por recurso y mes |
| `SuscripcionService::activar()` | existente | **Corregir H4**: vencer solo suscripciones del mismo tipo; extender desde `expira_at` si sigue vigente |
| `ComprobantePlataformaService` | nuevo | Comprobante de BYT al confirmarse un pago (apagado hasta configurar) |
| Comando `facturacion:reintentar` | `sunat:reintentar` | En el scheduler cada 10 min |
| Comando `facturacion:avisos-renovacion` | nuevo | Diario: 7 y 1 días antes del vencimiento |

Jobs de cola (`tries = 1` en todo lo que llama a json.pe): `EmitirComprobante`,
`ConsultarTicketSunat`, `EnviarComprobanteWhatsapp`, `EmitirComprobantePlataforma`.

---

## 5. Pantallas

### Públicas
- **`/planes`**: planes de facturación (Básico, Intermedio, Avanzado; mensual/anual) y, aparte,
  los planes de descargas actuales.
- **`/registro`**: nombre, correo, contraseña, teléfono, plan, datos de facturación (DNI o RUC con
  autocompletado), términos. Envía verificación de correo.
- **`/acceder`** (existente): agrega "Crear cuenta".

### Aplicación del cliente — `/app`
Diseño con menú lateral y **selector de empresa** en la cabecera.

| Sección | Contenido |
|---|---|
| Inicio | Estado del plan, vencimiento, cupos del mes (barras), avisos (certificado por vencer, empresa sin terminar) |
| Empresas | Lista y **asistente de configuración** de 7 pasos con indicador "lista para emitir" y botón "Pasar a producción" |
| Ventas | Lista con filtros; nuevo comprobante (cliente con DNI/RUC, ítems, afectación, contado/crédito con cuotas); detalle con XML, CDR, PDF, reenvío, WhatsApp, nota de crédito y anulación |
| Resúmenes y bajas | Operaciones SUNAT y su estado de ticket |
| Clientes / Productos | CRUD por empresa |
| Compras | Periodo → listado SIRE → descarga individual o por lote (reutiliza lo existente) |
| Equipo | Invitar usuarios con rol (hasta el máximo del plan) |
| Plan y pagos | Renovar, cambiar de plan, historial de pagos, comprobantes de BYT |

**Tecnología recomendada: componentes Livewire** con Tailwind y el estilo actual del sitio (no un
panel Filament), porque es lo que usa IziPay (se porta más directo) y el cliente ve la misma marca
que en el sitio público. Filament queda solo para el admin.

### Administración (Filament)
Recursos nuevos: Cuentas, Empresas (solo lectura de datos sensibles), Suscripciones de facturación,
Pedidos con estado del comprobante de BYT, configuración de la empresa emisora de BYT y su
interruptor, y un indicador de **capacidad json.pe** (cupos vendidos de compras y consultas contra
los créditos del plan json.pe).

---

## 6. Flujos clave

1. **Registro y pago**: registro → correo verificado → cuenta en `pendiente_pago` → checkout Culqi
   (si el monto > S/ 2,000, solo tarjeta) → webhook confirma con la API de Culqi → `activar()` →
   cuenta `activa` → comprobante de BYT (si está activado; si no, `pendiente`).
2. **Configurar empresa**: RUC → json.pe `/ruc` (bloquea si no está ACTIVO, avisa si NO HABIDO) →
   domicilio → certificado → SOL → API SUNAT → series → prueba de conexión → emisión beta aceptada →
   "Pasar a producción" (acción explícita).
3. **Emitir**: formulario → validaciones (DNI obligatorio en boleta desde S/ 700, RUC en factura) →
   consume cupo → correlativo con bloqueo → job `EmitirComprobante` → XML/CDR/PDF → WhatsApp opcional.
   Si SUNAT rechaza, el cupo **no se devuelve** **[decisión propuesta]**; si no hubo respuesta, se
   reintenta con el mismo número.
4. **Vencimiento**: sin pago al vencer → cuenta `vencida` → solo lectura (ver y descargar) hasta
   pagar.

---

## 7. Plan de implementación por fases

| Fase | Entrega | Riesgo principal |
|---|---|---|
| 2. Cuentas y pagos | Tablas `cuentas`, cambios a `planes`/`suscripciones`/`pedidos`, registro con verificación, checkout con regla de S/ 2,000, corrección de `activar()`, `CupoService`, seeder de los 3 planes | H4, H5 |
| 3. Empresas | `empresas`, `series`, certificado, SOL, prueba de conexión, asistente, estado RUC | H1, H2, H3 |
| 4. Ventas | Clientes, productos, comprobantes, emisión, NC, bajas, resúmenes, PDF, WhatsApp, reintentos | H3, H6 |
| 5. Compras | Lotes por empresa reutilizando SIRE/json.pe | H8 |
| 6. Admin y despliegue | Filament, comprobante de BYT, capacidad json.pe, scheduler, WAHA, `soap`, SMTP | H2, H5, H6 |

Cada fase: migraciones reversibles, pruebas en verde (con `Http::fake` y Greenter simulado) y
resumen. Sin llamadas reales a SUNAT ni a json.pe en las pruebas.

---

## 8. Decisiones que necesito para empezar la fase 2

1. **Bajar Guzzle de 8 a 7** para poder instalar Greenter (H1). Recomiendo aceptar.
2. **Livewire con el estilo del sitio** para la aplicación del cliente, en lugar de un panel Filament.
   Recomiendo Livewire.
3. **Cupo al rechazar SUNAT**: un comprobante rechazado consume cupo (recomendado, porque el número
   de serie ya se usó) o no.
4. Para producción, antes de la fase 6: confirmar si el contenedor tiene `soap` y qué servicio de
   correo (SMTP) se usará.
