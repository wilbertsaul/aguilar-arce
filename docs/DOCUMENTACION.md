# BYT SOLUTION — Documentación completa del sistema

| | |
|---|---|
| **Proyecto** | `aguilar-arce` · `https://www.bytsolution.com` |
| **Fecha** | 16/12/2026 |
| **Código documentado** | commit `f19f329`, rama `feat/descarga-sunat-listado` |
| **Pruebas** | 173 en verde (795 comprobaciones) |

**Cómo leer este documento**

| Parte | Contenido | Estado |
|---|---|---|
| [A. Sistema actual](#a-sistema-actual) | Lo desarrollado: funciones, reglas, datos, seguridad | ✅ Desarrollado |
| [B. Operación](#b-operación) | Instalación, configuración, despliegue y problemas conocidos | ✅ Vigente |
| [C. Punto de venta: requisitos](#c-punto-de-venta-requisitos) | Qué hará el POS para market, ferretería y hotel | 📋 Por desarrollar |
| [D. Punto de venta: diseño técnico](#d-punto-de-venta-diseño-técnico) | Datos, permisos, flujos, pantallas y fases | 📋 Por aprobar |

Este documento reemplaza como referencia a [diseno-facturacion.md](diseno-facturacion.md), que es el diseño inicial
y ya no coincide en todo con el código. No contiene claves, ni datos de clientes: no agregarlos aquí.

---

# A. Sistema actual

## A1. Qué es

Plataforma web con cuatro partes:

| Parte | Dirección | Para quién |
|---|---|---|
| Sitio público | `/` | Visitantes: servicios, blog, consultoría, simulador de facturación y muestra de descarga SUNAT |
| Portal de descargas | `/panel` | Clientes con plan de **descargas** |
| **Sistema de facturación** | `/app` | Clientes con plan de **facturación** |
| Administración | `/admin` | Equipo de BYT SOLUTION |

## A2. Tecnología

| Componente | Uso |
|---|---|
| PHP 8.3, Laravel 13 | Aplicación |
| Livewire 4 | Pantallas de `/app` |
| Filament 5 | Panel `/admin` |
| Tailwind 4 + Vite | Estilos |
| MySQL | Datos, colas, caché y sesiones. Las pruebas usan SQLite en memoria |
| Greenter (`greenter/lite` 5.5) | XML, firma y envío a SUNAT |
| dompdf, `chillerlan/php-qrcode` | PDF y QR |
| openspout | Excel |
| Spatie Permission, Spatie Honeypot | Roles del panel y protección contra spam |

**Servicios externos**

| Servicio | Para qué |
|---|---|
| SUNAT (SOAP) | Enviar boletas, facturas, notas y anulaciones |
| SUNAT (SIRE) | Listar las compras del periodo |
| json.pe | Consultar DNI/RUC y descargar el XML y CDR de compras |
| Culqi | Cobrar los planes con tarjeta o Yape |
| WAHA | Enviar comprobantes por WhatsApp |
| Brevo (SMTP) | Enviar correos |

## A3. Conceptos

- **Cuenta:** el cliente que paga el plan. Agrupa usuarios y empresas. Nadie ve datos de otra cuenta.
- **Usuario:** pertenece a **una sola** cuenta, con un rol.
- **Empresa:** un RUC que emite comprobantes. Un RUC solo puede estar registrado una vez en todo el sistema.
- **Plan de facturación:** lo paga la cuenta. Define empresas, usuarios y cupos del mes.
- **Plan de descargas:** es otro producto, por usuario, y se cobra aparte.
- **Beta y producción:** en beta se prueba contra SUNAT **sin validez tributaria**; en producción es real.

**Roles actuales en la cuenta**

| Acción | Dueño | Emisor | Solo lectura |
|---|:-:|:-:|:-:|
| Ver ventas, compras y catálogos | ✔ | ✔ | ✔ |
| Emitir, anular y enviar comprobantes; editar clientes y productos | ✔ | ✔ | |
| Crear y configurar empresas | ✔ | | |
| Equipo, plan y pagos | ✔ | | |

> **Límite actual:** todos los miembros ven **todas** las empresas de la cuenta. El POS lo cambia (parte C, 4.1).

## A4. Registro, planes y pagos

1. El cliente elige un plan en `/planes` y se registra en `/registro` con sus datos de facturación (DNI o RUC).
2. Verifica su correo.
3. Paga en `/app/plan`, o empieza la prueba gratuita.
4. Su cuenta queda activa.

**Planes de facturación** (editables en `/admin`)

| | Prueba | Básico | Intermedio | Avanzado |
|---|:-:|:-:|:-:|:-:|
| Precio mensual | Gratis, 15 días | S/ 59 | S/ 129 | S/ 299 |
| Precio anual | — | S/ 590 | S/ 1,290 | S/ 2,990 |
| Empresas | 1 | 1 | 3 | 10 |
| Usuarios (hoy incluye al dueño) | 1 | 1 | 3 | 10 |
| Comprobantes al mes | 20 en total | 150 | 800 | 3,000 |
| Consultas DNI/RUC al mes | 10 en total | 100 | 400 | 1,500 |
| Descargas de compras al mes | 20 en total | 100 | 500 | 2,000 |
| Descargar todo el periodo | | | ✔ | ✔ |
| WhatsApp | | | ✔ | ✔ |

**Reglas**

- **Cupos:** se renuevan cada mes, también en los planes anuales. El consumo es atómico: dos operaciones a la vez no
  superan el límite.
- **Prueba gratuita:** una sola vez por DNI o RUC. Solo emite en **beta** y no puede pasar a producción.
- **Pago con Culqi:** si el cargo se aprueba, el plan se activa al instante. Yape acepta hasta S/ 2,000; por encima,
  solo tarjeta. El webhook **no** activa planes.
- **Renovación:** es manual. Si se renueva antes de vencer, los días se suman. Se avisa por correo 7 días y 1 día antes.
- **Plan vencido o cuenta suspendida:** queda en solo lectura. Puede ver y descargar lo que ya tiene.
- **Cuenta interna:** la de BYT SOLUTION usa un plan interno que no se vende, con límites muy altos.
- **Comprobante de BYT:** al confirmarse un pago, BYT puede emitir su boleta o factura al cliente con este mismo
  sistema. Se activa en `/admin`; si falla, no afecta al plan y se reintenta.

## A5. Equipo

El dueño invita por correo, con rol emisor o solo lectura. El enlace vence en 7 días y en la base solo se guarda su
huella (hash). También puede cambiar roles, quitar usuarios y traspasar la cuenta. Una invitación pendiente ocupa un lugar del plan.

## A6. Empresas

**Alta:** se ingresa el RUC, se valida su dígito verificador y se consultan sus datos en SUNAT. Se rechaza si no está
ACTIVO. Solo el dueño puede crear empresas.

**Configuración para emitir**

| Paso | Qué se necesita |
|---|---|
| Datos | Razón social y RUC activo |
| Domicilio | Dirección, ubigeo, departamento, provincia y distrito |
| Certificado | Archivo `.pfx`, `.p12` o PEM vigente |
| Clave SOL | Usuario **principal** y usuario **secundario** |
| Series | Al menos una activa para el ambiente |
| API SUNAT | Opcional: solo para Compras |

**Qué usuario SOL se usa (regla fija)**

| Operación | Usuario |
|---|---|
| Enviar boletas, facturas, notas, resúmenes y anulaciones | **Solo el secundario**, con el perfil de envío de comprobantes |
| Listar y descargar compras | **Solo el principal** |
| Pruebas en beta con MODDATOS | Único caso en que se envía con ese usuario |

**Series iniciales** (se pueden cambiar)

| | Factura | Boleta | Nota de crédito |
|---|---|---|---|
| Beta | FP01 | BP01 | FC01, BC01 |
| Producción | F001 | B001 | FC02, BC02 |

**Pasar a producción** exige configuración completa, certificado y claves SOL reales, un comprobante aceptado en beta
y un plan de pago. Es una acción explícita del dueño.

## A7. Ventas

**Emite:** factura (01), boleta (03) y nota de crédito (07), en soles o dólares.

**Qué ocurre al emitir**

1. Se validan los datos y el permiso.
2. En una sola transacción: se descuenta 1 comprobante del plan, se reserva el número y se guarda.
3. La cola lo firma y lo envía a SUNAT.
4. Se guardan el XML y la constancia (CDR).
5. Si fue aceptado, se puede descargar o enviar por correo y WhatsApp.

**Reglas**

- Los precios **incluyen IGV**. Cada línea es gravada (`10`), exonerada (`20`) o inafecta (`30`). La tasa es 18 % fija.
- La factura exige RUC. La boleta en soles de **más de S/ 700** exige identificar al cliente.
- Crédito con cuotas, hasta 24, solo en facturas. Las boletas son al contado.
- Máximo 200 líneas por comprobante.
- La nota de crédito se emite sobre un comprobante aceptado y no puede superar lo que le queda por acreditar.

**Estados**

| Estado | Significado | ¿Qué sigue? |
|---|---|---|
| Pendiente / Enviado | En proceso | Se envía solo |
| Aceptado | SUNAT lo aceptó | Válido |
| Aceptado con observaciones | Código 4000 o mayor | Válido; revisar la observación |
| Error de envío | SUNAT no respondió, o falló el acceso | Se reintenta con el **mismo número** |
| Rechazado | Código entre 1000 y 3999 | No vale. Corregir y emitir otro. **No devuelve cupo** |
| Anulado | SUNAT aceptó la anulación | Sin efecto |

Solo un código **numérico** de SUNAT puede significar "aceptado". Una falla HTTP es un error.

**Anulación:** hasta 7 días después de la emisión. Las facturas van por comunicación de baja (RA) y las boletas por
resumen diario (RC). SUNAT responde con un ticket, y el comprobante pasa a "Anulado" **solo cuando SUNAT acepta**. Pasado el
plazo, corresponde una nota de crédito.

**PDF:** se genera a partir del XML, con QR. En beta lleva una marca de agua que indica que no tiene validez.

**Envíos:** por correo, con PDF, XML y CDR (hasta 200 por hora y cuenta), y por WhatsApp, desde el número que cada
empresa vincula con un QR.

## A8. Clientes y productos

Catálogos por empresa. Los clientes se completan con la consulta de DNI/RUC. Los productos tienen código, descripción,
unidad, moneda, precio con IGV, afectación y estado. **No manejan stock ni costo.**

Unidades disponibles: unidad, servicio, kilogramo, litro, metro, caja y hora.

## A9. Compras

1. Se elige empresa y periodo, desde enero de 2023.
2. SUNAT (SIRE) entrega la lista de comprobantes recibidos. Listar es gratis.
3. Se descargan uno por uno o, desde el plan Intermedio, todos los del periodo.
4. Se obtienen XML, CDR y PDF, un ZIP y un Excel.

Cada descarga nueva usa 1 del cupo y cuesta 10 créditos de json.pe. Lo que ya está en la caché no usa cupo. El PDF se
genera desde el XML: **no** lo emite SUNAT ni se usa `/sunat/pdf`.

## A10. Sitio público y portal de descargas

- **`/facturador`:** simulador con consulta de DNI/RUC, limitada por visitante y por día.
- **`/descarga-sunat`:** consulta individual, o listado de un mes con 1 descarga de muestra. Las credenciales del visitante
  **no se guardan en la base de datos**: quedan cifradas en la caché y se borran al usar la muestra o al vencer (120 minutos).
- **`/panel`:** descargas individuales y por lote para clientes con plan de descargas.
- **Blog, servicios, testimonios y consultoría:** se administran desde `/admin`.

## A11. Panel de administración

Entran solo los usuarios con rol administrador.

| Sección | Para qué |
|---|---|
| Cuentas | Ver, activar un plan manualmente, suspender, reactivar y marcar la cuenta interna |
| Empresas | Consultar las empresas registradas |
| Pedidos | Pagos y comprobante de BYT: emitir o reintentar |
| Planes | Precios, cupos y límites |
| Clientes / Usuarios | Usuarios del portal y del sistema |
| Comprobante BYT | Elegir la empresa emisora y activar la emisión automática |
| Consumo json.pe | Créditos usados, vendidos y capacidad |
| Servicios, artículos, testimonios y ajustes | Contenido del sitio |

## A12. Datos

| Grupo | Tablas |
|---|---|
| Accesos | `users`, `cuentas`, `cuenta_user`, `invitaciones`, tablas de roles |
| Planes y pagos | `planes`, `suscripciones`, `suscripcion_cupos`, `pedidos`, `pruebas_gratis` |
| Empresas | `empresas`, `series` |
| Ventas | `clientes`, `productos`, `comprobantes`, `comprobante_items`, `comprobante_cuotas`, `sunat_operaciones` |
| Compras y descargas | `lotes`, `lote_items`, `comprobantes_cache`, `sire_credenciales`, `consumos` |
| Consultas | `consultas_documento`, `jsonpe_consumos` |
| Sitio | `servicios`, `articulos`, `testimonios`, `consultorias`, `settings` |

```mermaid
erDiagram
    CUENTAS ||--o{ CUENTA_USER : tiene
    USERS ||--o| CUENTA_USER : pertenece
    CUENTAS ||--o{ SUSCRIPCIONES : contrata
    PLANES ||--o{ SUSCRIPCIONES : define
    SUSCRIPCIONES ||--o{ SUSCRIPCION_CUPOS : consume
    CUENTAS ||--o{ EMPRESAS : agrupa
    EMPRESAS ||--o{ SERIES : numera
    EMPRESAS ||--o{ CLIENTES : registra
    EMPRESAS ||--o{ PRODUCTOS : registra
    EMPRESAS ||--o{ COMPROBANTES : emite
    COMPROBANTES ||--o{ COMPROBANTE_ITEMS : detalla
    COMPROBANTES ||--o{ COMPROBANTE_CUOTAS : financia
    COMPROBANTES ||--o{ SUNAT_OPERACIONES : anula
    EMPRESAS ||--o{ LOTES : compra
    LOTES ||--o{ LOTE_ITEMS : contiene
```

## A13. Servicios principales del código

| Servicio (`app/Services`) | Responsabilidad |
|---|---|
| `Facturacion/EmisionService` | Punto único para registrar un comprobante |
| `Facturacion/CalculoVenta` | Montos e IGV |
| `Facturacion/SerieService` | Series y números |
| `Facturacion/ComprobanteBuilder`, `SeeFactory`, `EnvioSunat`, `RespuestaSunat` | XML, credenciales, envío y lectura de la respuesta |
| `Facturacion/AnulacionService` | Anulaciones y tickets |
| `Facturacion/EmpresaService`, `CertificadoService`, `PruebaConexion` | Alta y configuración de empresas |
| `Facturacion/ComprasService` | Listar y encolar compras |
| `Facturacion/EnvioCorreo`, `WhatsApp/EnvioWhatsApp` | Envíos al cliente |
| `Facturacion/ComprobanteByt` | Comprobante por el cobro de planes |
| `Sunat/PdfComprobanteService`, `XmlComprobanteParser`, `SireRceService` | PDF, lectura de XML y SIRE |
| `CupoService`, `SuscripcionService`, `PruebaGratisService`, `EquipoService`, `AdminCuentaService` | Planes, cupos, equipo y administración |
| `Creditos/*` | Presupuesto y caché de json.pe |

**Tareas en cola:** `EnviarComprobante` (3 intentos), `ConsultarTicketSunat` (6), `EnviarComprobanteCorreo` y
`EnviarComprobanteWhatsapp` (3), `ListarPropuestaRce`, `DescargarComprobanteLote` (1, porque json.pe cobra también los
intentos fallidos), `EmpaquetarLote`, `EmitirComprobanteByt` y `ListarPreviewSunat`.

**Tareas programadas**

| Comando | Frecuencia | Qué hace |
|---|---|---|
| `facturacion:reintentar` | Cada 10 min | Reenvía comprobantes pendientes o con error, hasta 10 intentos |
| `facturacion:tickets` | Cada 10 min | Consulta anulaciones en proceso |
| `suscripciones:vencer` | Cada hora | Cierra los planes vencidos |
| `byt:comprobantes` | Cada hora | Emite comprobantes de BYT pendientes |
| `suscripciones:recordar` | 09:00 | Avisa 7 días y 1 día antes del vencimiento |

## A14. Seguridad

- Claves SOL, API SUNAT y datos sensibles **cifrados** con `APP_KEY`. Nunca se muestran en pantalla.
- Certificados, XML, CDR y PDF en disco privado. Solo se descargan con sesión y permiso.
- La empresa se busca siempre desde la cuenta del usuario: un id ajeno responde 404.
- Límites de frecuencia en registro, acceso, pagos, consultas y descargas.
- Cabeceras de seguridad y política de contenido (CSP), protección CSRF y proxies de confianza definidos.
- Sin secretos en código, seeders ni `.env.example`.

---

# B. Operación

## B1. Instalación local

Requisitos: PHP 8.3 con `soap` y `openssl`, Composer, Node y MySQL.

```powershell
composer install
```

```powershell
npm install
```

Copiar `.env.example` como `.env`, completar la base de datos y ejecutar:

```powershell
php artisan key:generate
```

```powershell
php artisan migrate --seed
```

```powershell
php artisan db:seed --class=PlanFacturacionSeeder
```

```powershell
composer dev
```

`composer dev` levanta también la cola. **Sin cola, los comprobantes quedan en "Pendiente".**

Pruebas automáticas, que nunca llaman a servicios reales:

```powershell
php artisan test
```

## B2. Variables de entorno

| Grupo | Variables | Nota |
|---|---|---|
| Aplicación | `APP_KEY`, `APP_URL`, `APP_ENV` | **No cambiar `APP_KEY` en producción:** las claves guardadas dejarían de leerse |
| json.pe | `JSONPE_API_KEY`, `JSONPE_CAPACIDAD_MES`, `JSONPE_PRESUPUESTO_FACTURACION` | |
| Culqi | `CULQI_PUBLIC_KEY`, `CULQI_SECRET`, `CULQI_MONTO_MAXIMO` | Sin ellas no se puede pagar |
| WhatsApp | `WHATSAPP_BASE_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_POR_MINUTO` | Vacías: función apagada |
| Correo | `MAIL_*` | Necesario para verificar cuentas e invitar |
| Consultas públicas | `CONSULTAS_*` | Límites por IP y por día |

Los valores reales van solo en `.env`.

## B3. Producción

VPS con Docker. El código está en `/var/www/aguilararce`. Hay otros proyectos en el mismo servidor: **no tocarlos**.

| Contenedor | Función |
|---|---|
| `aguilararce_app` | Aplicación |
| `aguilararce_queue` | Cola: envíos a SUNAT, descargas, correos |
| `aguilararce_scheduler` | Tareas programadas |
| `aguilararce_waha` | WhatsApp |

**Para actualizar**

1. Respaldar la base de datos y `.env`.
2. Poner la aplicación en mantenimiento.
3. Traer el código con `git merge --ff-only`.
4. Instalar dependencias con Composer si cambiaron.
5. Compilar los estilos **en local** y subir `public/build`: el servidor no tiene Node.
6. Ejecutar migraciones y `config:cache`.
7. Reiniciar la cola y las tareas programadas.
8. Quitar el mantenimiento y probar.

El Dockerfile y el `docker-compose.yml` existen solo en el servidor, no en el repositorio.

## B4. Problemas frecuentes

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| Comprobante siempre en "Pendiente" | La cola no está activa | Revisar `aguilararce_queue` |
| Error `0111` de SUNAT | El usuario secundario no existe, no tiene el perfil de envío o aún no está activo | Revisar perfil y usuario. En una empresa recién habilitada puede tardar 1 o 2 días. No prueba que la clave sea correcta |
| "Falta el usuario SOL secundario" | Solo se registró el principal | Completarlo en Empresa → Clave SOL |
| Compras no disponible | Falta el usuario principal real o la API SUNAT | Completar la configuración |
| PDF de compras no encontrado (404) | La cola crea carpetas que PHP no puede leer | Corregir permisos y usuario de la cola |
| No abre un `.pfx` antiguo | OpenSSL 3 no habilita el cifrado antiguo | Habilitar el proveedor *legacy* |
| Error 502 tras recrear el contenedor | nginx conserva la dirección anterior | Recargar nginx |

## B5. Pendientes y mejoras conocidas

**Verificar en producción**

- Permisos de los archivos de Compras (404) y soporte de certificados antiguos.
- Claves de Culqi y autorización de la IP del servidor en Brevo.
- Configuración de la empresa emisora de BYT.
- Unir la rama de trabajo a `main`.

**En el código**

- La clave SOL se inserta en el mensaje a SUNAT sin escapar: si contiene `&` o `<`, el envío puede fallar.
- El aviso de "Anulación no aceptada" no muestra la fecha y puede parecer reciente.
- Faltan en el panel un filtro de cuentas en prueba y un conteo de beta y producción.

**A futuro:** descargar compras directamente de SUNAT, con json.pe como respaldo, y definir si la prueba gratuita podrá
emitir comprobantes reales.

---

# C. Punto de venta: requisitos

> **Estado:** por desarrollar. La numeración interna (4.1, 5.3…) corresponde a los apartados C4.1, C5.3, etc.
> No hay C2: lo que ya existe está en la parte A.

## C1. Objetivo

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

## C3. Reglas que no se pueden romper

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

## C4. Cambios transversales

### C4.1 Usuarios por empresa y aislamiento (hacer primero)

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

### C4.2 Alta y personalización de la empresa

Al crear la empresa se pide, además de lo actual:

- **Tipo de POS, obligatorio y sin opción premarcada.** Lo elige el dueño de la cuenta, que es quien compró
  el plan. Es **uno solo por empresa**, y una misma cuenta puede tener empresas de distinto tipo:

| Opción | Qué se habilita |
|---|---|
| **Market** | Facturador actual + base común del POS (C5) + market (C6) |
| **Ferretería** | Facturador actual + base común del POS + ferretería (C7) |
| **Hotel** | Facturador actual + base común del POS + hotel (C8), incluidos los productos para consumos |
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

### C4.3 Tasa de IGV configurable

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

### C4.4 Formularios de registro

- En `resources/views/auth/registro.blade.php`, quitar el título "Tu usuario" y cambiar la etiqueta
  "Nombre completo" por **"Usuario"**. En `invitacion.blade.php`, cambiar "Tu nombre" por "Usuario".
- Se sigue **iniciando sesión con el correo**. Para evitar otra confusión, debajo del correo debe decir:
  "Con este correo iniciarás sesión". Es solo un cambio de texto: no tocar la columna `name`.

### C4.5 Descarga masiva de compras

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

### C4.6 Sujetos sin capacidad operativa (SSCO)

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

## C5. Base común del punto de venta

### C5.1 Venta y cobro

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

### C5.2 Ticket e impresión

- Ticket de 58 y 80 mm desde el navegador, con logo, datos del emisor, detalle, impuestos, total, medios
  de pago, hash, QR y texto de representación impresa. En beta conserva la marca "SIN VALIDEZ".
- También A4, correo y WhatsApp con lo ya construido.
- Reimprimir no vuelve a emitir.

### C5.3 Caja

- Cajas por empresa y turnos por usuario: apertura con monto inicial, ingresos y egresos con motivo, y
  cierre con conteo.
- El cierre muestra lo esperado y lo contado por medio de pago, y guarda la diferencia. No se puede vender
  en efectivo sin caja abierta. Un turno cerrado no se edita.

### C5.4 Productos y stock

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

### C5.5 Compras → almacén

- Desde una compra descargada, "Ingresar a almacén" lee el XML y propone las líneas. El usuario relaciona
  cada una con un producto suyo, o crea uno nuevo, e indica la presentación.
- El sistema recuerda esa relación por proveedor y código. Para eso, ampliar `XmlComprobanteParser`.
- Una compra no se puede ingresar dos veces. También hay ingreso manual.

### C5.6 Reportes

- Ventas por día, usuario, medio de pago y producto; cierres de caja; stock bajo; kardex; y margen estimado.
- Filtros por fecha y exportación a Excel. Siempre limitados a la empresa y al permiso del usuario.

---

## C6. Market

- El campo de búsqueda mantiene el foco. El lector de código de barras funciona como teclado: leer el mismo
  código suma cantidad.
- Venta por peso con decimales (kg), ingresando el peso a mano.
- Botones rápidos para productos sin código, como pan o verduras.
- Lotes con fecha de vencimiento, opcionales por producto, y aviso de próximos a vencer.
- **Bolsas plásticas (ICBPER):** monto por bolsa con fecha de vigencia. Según la Ley 30884 es S/ 0.50 desde
  2023; confirmarlo. No integra la base del IGV. Requiere ampliar el cálculo, el XML, el PDF y las notas
  de crédito. Validar en beta antes de activarlo.

## C7. Ferretería

- Venta por unidad, metro, kilo, galón y caja, con hasta 4 decimales y las presentaciones de 5.4. Agregar a
  `ComprobanteItem::UNIDADES` las unidades que falten, con el código oficial del catálogo 03.
- Búsqueda por código, marca, modelo, medida y ubicación en el almacén.
- Precio por mayor desde cierta cantidad.
- **Cotizaciones** con número propio, vigencia, PDF y envío por WhatsApp. Se convierten en venta con un clic,
  volviendo a revisar stock y avisando si cambió el precio. No reservan stock.
- Venta al crédito solo con **factura**, usando las cuotas que ya existen, y registro de abonos.
  La boleta sigue siendo al contado.

## C8. Hotel

Debe poder manejar un hotel real, de 5 o de 100 habitaciones, desde la configuración inicial hasta el reporte de
ocupación.

### C8.1 Apertura del hotel (configuración inicial)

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

### C8.2 Habitaciones y tablero

- Tres datos independientes, para no mezclar estados:
  - **ocupación:** libre u ocupada;
  - **limpieza:** limpia, sucia o en limpieza;
  - **servicio:** habilitada o bloqueada por mantenimiento, con motivo y fechas.
- "Reservada" y "sale hoy" se calculan según las fechas; no se guardan como estado.
- **Tablero** por piso, con color **y texto**, filtros por tipo y estado, y el huésped, la salida y el saldo de cada
  habitación ocupada. Desde ahí se hace el check-in, se carga un consumo, se marca limpieza o se cobra.
- **Calendario** de habitaciones por día, para ver disponibilidad y crear reservas.
- Resumen del día: llegadas, salidas, ocupadas, libres, por limpiar y bloqueadas.

### C8.3 Tarifas

- Tarifa por tipo de habitación, con precio por temporada, por fin de semana y por persona adicional.
- Orden de prioridad claro cuando coinciden varias, y vista previa del precio noche por noche.
- La tarifa queda **fijada en la reserva**: cambiar los precios después no la altera. Modificarla a mano respeta el
  descuento máximo y queda registrada.

### C8.4 Reservas

- Estados: pendiente, confirmada, en estadía, finalizada, cancelada y no se presentó.
- Una reserva puede incluir **varias habitaciones** y pedir un tipo sin asignar todavía el número.
- Origen (mostrador, teléfono, WhatsApp, web u otro), huéspedes, hora estimada, adelanto y observaciones.
- Con bloqueo en base de datos: **dos reservas no se cruzan** en la misma habitación, y no se vende un tipo por encima
  de las habitaciones disponibles. El día de salida queda libre para otro ingreso.
- Confirmación por correo o WhatsApp con los servicios actuales.
- Cancelación o inasistencia: el hotel decide si devuelve o retiene el adelanto, con motivo. Su efecto tributario
  se valida con el contador.

### C8.5 Check-in y huéspedes

- Con reserva o directo en mostrador. Exige una habitación libre, limpia y habilitada.
- Titular y acompañantes: documento, nombres, nacionalidad y contacto, sin superar la capacidad. DNI con la consulta
  que ya existe; pasaporte, carné de extranjería y documento del país de residencia, a mano.
- Huésped extranjero: casilla «No domiciliado», país de residencia, número de la Tarjeta Andina de Migración (TAM) y
  fecha de su último ingreso al Perú, y copia del pasaporte (imagen en el disco privado). Son el sustento de la
  factura de exportación (C8.7).
- Historial de estadías del huésped y búsqueda para no volver a escribir sus datos.
- Ficha de registro imprimible para firmar.
- Guardar solo los datos necesarios, con acceso restringido. Confirmar con el asesor qué registro de huéspedes y qué
  requisitos para menores de edad exige la norma.

### C8.6 Cuenta de la estadía

- Cada estadía tiene una cuenta con noches, consumos (minibar, tienda, lavandería, cochera), cargos y pagos, y su
  saldo siempre visible. Los productos descuentan stock.
- Permite extender, acortar, **cambiar de habitación** conservando la cuenta y registrar daños.
- Un cargo equivocado se anula con motivo; no se borra.

### C8.7 Check-out y comprobantes

- Muestra el detalle, los adelantos y el saldo; cobra con los medios de pago de la base común, emite y deja la
  habitación **sucia**.
- Se puede **dividir la cuenta**: por ejemplo, hospedaje con factura a la empresa y consumos con boleta al huésped. También se
  puede emitir una sola factura por varias habitaciones. Cada cargo se factura **una sola vez**.
- No se cierra una estadía con saldo pendiente, salvo con factura al crédito autorizada por el administrador.
- **Adelantos:** cobrar por anticipado puede obligar a emitir comprobante en ese momento. Propuesta por
  defecto: emitir al recibir cada pago y, al salir, **solo por el saldo**, sin cobrar ni declarar dos veces.
  Validar con el contador antes de programarlo.
- **Factura de exportación a huéspedes no domiciliados (dentro de la fase 5A).** El hospedaje a un turista extranjero
  no domiciliado es exportación de servicios: factura **sin RUC y sin IGV** (Ley del IGV, Apéndice V; R.S.
  000005-2023/SUNAT exceptúa el RUC del adquirente en las exportaciones).
  - Solo para el huésped marcado «No domiciliado» con pasaporte (7) o documento del país de residencia (B), su TAM y la
    copia del pasaporte. Sin esos datos el sistema no la ofrece.
  - **Una factura por huésped**, a su nombre; nunca a nombre de un grupo o de una agencia.
  - Solo las **noches** de hospedaje (y la alimentación incluida, en **línea aparte**) y hasta **60 días** contados
    desde el último ingreso. Lo que pase de 60 días y los demás consumos (minibar, lavandería, etc.) van en otro
    comprobante con IGV.
  - En el XML: tipo de operación de exportación de servicios de hospedaje (catálogo 51) en lugar de `0101`,
    afectación `40` (exportación) en cada línea y la leyenda de exportación de servicios. El comprobante guarda el
    tipo de operación para el PDF, el ticket y las notas de crédito.
  - Requiere que la factura se emita también sin RUC solo en este caso: la venta común a un extranjero sigue siendo
    **boleta** con pasaporte o carné de extranjería.
  - **Antes de programarlo, validar con el contador:** el código exacto del catálogo 51 para hospedaje, el texto de la
    leyenda, cómo se acredita la TAM hoy (física o virtual) y el tratamiento de la alimentación.
  - **Fuera del alcance:** Tax Free (devolución de IGV a turistas, operación `2106`), que requiere inscripción del
    establecimiento, y la exportación de otros servicios o bienes.

### C8.8 Limpieza y mantenimiento

- Lista del día con habitaciones por limpiar, prioridad para las que tienen llegada, responsable (solo el nombre, sin
  necesidad de un usuario) y hora en que quedó lista.
- Bloqueo por mantenimiento con fechas. Si se cruza con una reserva, avisa y propone otra habitación.

### C8.9 Reportes del hotel

- Ocupación por día y por tipo, ingresos por hospedaje y consumos, tarifa promedio por noche vendida (ADR) e
  ingreso por habitación disponible (RevPAR). Las bloqueadas se informan por separado.
- Llegadas, salidas, huéspedes alojados, saldos pendientes, cancelaciones e inasistencias. Exportación a Excel.

---

## C9. Fuera del MVP

Venta sin internet, integración con POS bancarios o balanzas, varias sucursales o almacenes, guías de
remisión, notas de débito, Booking/Airbnb, cerraduras, restaurante con mesas, planillas, contabilidad, puntos
de fidelidad, aplicación móvil nativa y Tax Free (devolución de IGV a turistas). Dejar el diseño preparado para
sucursales, sin construirlas.

---

# D. Punto de venta: diseño técnico

> **Estado:** propuesta de la fase 0. No hay código del POS todavía.

## D1. Qué hay que resolver del código actual

| # | Hallazgo | Solución |
|---|---|---|
| 1 | Todos los miembros ven todas las empresas, y los permisos se preguntan como "¿es dueño?" | Un único punto de acceso por empresa (D3) |
| 2 | `EmisionService` solo acepta los roles `dueno` y `emisor` | Preguntar por el permiso "emitir" en **esa** empresa |
| 3 | El IGV es una constante usada en el cálculo, el XML, las anulaciones y la pantalla de venta | Guardar la tasa en cada línea (D5) |
| 4 | El sistema no maneja descuentos | Repartirlos en el precio de cada línea: el comprobante lleva el precio ya rebajado |
| 5 | `EmisionService` abre su propia transacción | Puede ejecutarse dentro de la transacción de la venta; el envío ya espera al commit |
| 6 | Nadie avisa cuando SUNAT acepta, rechaza o anula | Un evento `ComprobanteResuelto`, lanzado desde `EnvioSunat` y `AnulacionService`, que actualiza venta y stock |
| 7 | Un comprobante rechazado no se puede reutilizar | Una venta puede tener varios comprobantes, pero solo uno vigente |
| 8 | Las invitaciones no indican empresa | Agregar empresa y rol a `invitaciones` |
| 9 | El límite de usuarios cuenta al dueño | Excluirlo y separar administradores y operadores |

## D2. Estructura general

```mermaid
flowchart LR
    U[Operador o administrador] --> A{Acceso a la empresa}
    A -->|sin acceso| X[404]
    A --> V[VentaService]
    V --> C[Caja]
    V --> S[StockService]
    V --> E[EmisionService actual]
    E --> Q[Cola] --> SU[SUNAT]
    SU --> EV[ComprobanteResuelto]
    EV --> V
    EV --> S
    H[HotelService] --> V
    K[CotizacionService] --> V
    I[IngresoAlmacenService] --> S
```

**Idea central:** market, ferretería y hotel cobran por el **mismo** `VentaService`. Así, caja, stock, comprobante y
reportes funcionan igual en los tres.

## D3. Acceso por empresa

| Dónde se guarda | Valores |
|---|---|
| `cuenta_user.rol` | `dueno`, `emisor`, `lectura` (actuales) y `empresa` (nuevo) |
| `empresa_user.rol` | `admin`, `operador` |

- `User::empresasAccesibles()`: dueño, emisor y lectura, todas las de la cuenta; `empresa`, solo las asignadas.
- `User::puede($permiso, $empresa)`: única forma de consultar un permiso. Los permisos por rol están en la tabla de C4.1.
- Los módulos del POS exigen además que la empresa tenga ese tipo.

**Archivos que deben pasar por este control**

| Archivo | Qué revisar |
|---|---|
| `Livewire/Empresas/Concerns/ResuelveCuenta`, `Livewire/Catalogo/Concerns/EligeEmpresa` | Base de casi todas las pantallas |
| `Livewire/Empresas/Lista`, `Configurar`, `Whatsapp` | Lista filtrada; el administrador configura la suya |
| `Livewire/Ventas/Emitir`, `Lista`, `Anulaciones` | Empresas, comprobantes y permisos |
| `Livewire/Catalogo/Clientes`, `Productos`, `Livewire/Compras/Lista` | Empresa elegida y permisos |
| `Livewire/Cuenta/Resumen`, `PlanPagos`, `Equipo` | No mostrar datos de la cuenta al rol `empresa` |
| `AppCuentaController`, `VentaArchivoController`, `AnulacionArchivoController`, `CompraArchivoController` | PDF, XML, CDR, ZIP y Excel |
| `EmisionService`, `EquipoService`, `resources/views/app/_nav.blade.php` | Permiso de emitir, cupos y menú |

Una prueba automática recorrerá **todas** las rutas de `/app` con un usuario de otra empresa de la misma cuenta, para que
una ruta nueva sin control haga fallar la revisión.

## D4. Modelo de datos

Todas las tablas nuevas llevan `empresa_id`, fechas e índices por empresa. Dinero con 2 decimales y cantidades con 4.

**Cambios en tablas actuales**

| Tabla | Columnas nuevas | Datos existentes |
|---|---|---|
| `planes` | `max_operadores`, `permite_pos` | Mismo valor que `max_usuarios`; POS apagado |
| `invitaciones` | `empresa_id`, `rol_empresa` | Vacías |
| `empresas` | `pos_tipo`, `afectacion_defecto`, `regimen_igv`, `color`, `ticket_ancho`, `ticket_pie`, `vende_sin_stock`, `nota_interna`, `descuento_max` | `ninguno`, `10`, `general` |
| `productos` | `tipo`, `codigo_barras`, `categoria_id`, `marca`, `ubicacion`, `costo`, `stock`, `stock_minimo`, `controla_stock`, `usa_lotes`, `imagen_path` | Sin control de stock |
| `comprobantes` | `venta_id` | Vacía |
| `comprobante_items` | `tasa_igv` | 18 en gravados y 0 en los demás |

**Tablas nuevas**

| Módulo | Tabla | Contenido | Regla en la base de datos |
|---|---|---|---|
| Acceso | `empresa_user` | Usuario, empresa y rol | Único por empresa y usuario |
| Impuestos | `tasas_igv` | Régimen, IGV, IPM y desde cuándo rige | Único por régimen y fecha |
| SSCO | `ssco_sujetos` | RUC, razón social, lista, resolución y fechas | Único por RUC y lista |
| | `ssco_importaciones` | Fecha del archivo, filas y resultado | |
| Caja | `cajas` | Nombre y estado | |
| | `caja_turnos` | Usuario, apertura, cierre, esperado, contado y diferencia | Un turno abierto por caja y por usuario |
| | `caja_movimientos` | Ingresos y egresos con motivo | No se editan |
| Venta | `ventas` | Número interno, cliente, turno, origen, totales, estado y clave única del intento | Único por empresa y clave |
| | `venta_items` | Producto, presentación, cantidad, precio, descuento, afectación y costo del momento | |
| | `venta_pagos` | Medio, monto, operación y turno | |
| Productos | `categorias`, `producto_presentaciones` | Factor, código y precio de cada presentación | Código único por empresa |
| | `producto_precios` | Precio por mayor desde cierta cantidad | |
| | `producto_lotes` | Lote, vencimiento y saldo | |
| Stock | `stock_movimientos` | Tipo, cantidad, saldo, costo y origen | No se editan. Único por origen, para no descontar dos veces |
| Almacén | `proveedores`, `ingresos`, `ingreso_items` | Compra ingresada | Una compra SUNAT se ingresa una vez |
| | `proveedor_productos` | Relación entre el producto del proveedor y el propio | Único por proveedor y código |
| Ferretería | `cotizaciones`, `cotizacion_items` | Vigencia, estado y venta generada | Único por empresa y número |
| | `abonos` | Pagos de facturas al crédito | |
| Hotel | `hotel_ajustes` | Horarios, tolerancia y cargos | Uno por empresa |
| | `habitacion_tipos`, `habitaciones` | Tipo, piso, número, limpieza y servicio | Número único por empresa |
| | `tarifas` | Tipo, temporada, días y precio | |
| | `reservas`, `reserva_habitaciones` | Fechas, huésped, origen, estado y tarifa fijada | |
| | `estadias`, `estadia_huespedes` | Ingreso, salida y personas; en el huésped, no domiciliado, país, TAM, último ingreso y copia del pasaporte | |
| Facturación | `comprobantes.tipo_operacion` | `0101` venta interna (por defecto) o el código de exportación de hospedaje | Columna nueva; las líneas de exportación usan afectación `40` |
| | `habitacion_noches` | **Una fila por habitación y noche ocupada, reservada o bloqueada** | **Único por habitación y fecha** |
| | `estadia_cargos` | Noches, consumos y otros; venta que los cobró | Un cargo se cobra una sola vez |
| | `limpiezas` | Habitación, responsable y hora | |

**Por qué `habitacion_noches`:** como el hotel alquila **solo por noche**, la propia base de datos impide que dos reservas
ocupen la misma habitación en la misma fecha, aunque dos recepcionistas confirmen a la vez. La noche de salida no se
registra, así que ese día queda libre para otro huésped.

## D5. Reglas de cálculo

- **Tasa de IGV:** según el régimen de la empresa y la **fecha de emisión**. Una nota de crédito usa la tasa guardada en el
  comprobante original.
- **Descuento:** se reparte entre las líneas en proporción a su importe. La última absorbe el redondeo para que la suma
  sea exacta. El total se comprueba antes de emitir; si no coincide, no se cobra.
- **Stock:** siempre en la unidad base. Vender 2 cajas de 100 descuenta 200.
- **Costo:** promedio ponderado, recalculado en cada ingreso. La venta guarda el costo de ese momento.
- **Efectivo esperado:** apertura + ventas en efectivo + ingresos − egresos − devoluciones en efectivo. El vuelto no cuenta
  como ingreso.

## D6. Flujo de una venta

```mermaid
sequenceDiagram
    participant O as Operador
    participant V as VentaService
    participant B as Base de datos
    participant S as SUNAT
    O->>V: Cobrar (con clave única)
    V->>V: Revisa permiso, caja, cupo y stock
    V->>B: Bloquea productos en orden
    V->>B: Guarda venta, pagos, stock y comprobante
    B-->>O: Ticket
    V->>S: Envío por la cola
    S-->>V: Aceptado, rechazado o sin respuesta
```

| Situación | Comprobante | Venta | Stock y caja |
|---|---|---|---|
| SUNAT acepta | Aceptado | Cobrada | Sin cambios |
| SUNAT no responde | Error; se reintenta solo | Cobrada | Sin cambios |
| SUNAT rechaza | Rechazado | **Requiere corrección**, con aviso | Sin cambios: el producto ya se entregó |
| Se anula a tiempo | Anulado cuando SUNAT acepta | Anulada | Vuelve el stock; la devolución de dinero se registra en la caja abierta |
| Devolución parcial | Nota de crédito | Devuelta en parte | Vuelve lo que esté en buen estado |
| Doble clic | Uno solo | Una sola | Un solo descuento |
| Falta stock o cupo | No se crea | No se crea | Sin cambios |

Al corregir una venta rechazada se emite un comprobante nuevo, que usa otro número y otro cupo. La venta no se repite.

## D7. Flujo del hotel

```mermaid
stateDiagram-v2
    [*] --> Pendiente
    Pendiente --> Confirmada
    Pendiente --> Cancelada
    Confirmada --> EnEstadia: check-in
    Confirmada --> Cancelada
    Confirmada --> NoSePresento
    [*] --> EnEstadia: ingreso directo
    EnEstadia --> Finalizada: check-out
    Finalizada --> [*]
```

1. **Reservar:** se crean las noches de la habitación. Si se reservó solo un tipo, se comprueba la disponibilidad bloqueando
   ese tipo, y el número se asigna antes del ingreso.
2. **Check-in:** la habitación debe estar libre, limpia y habilitada. Se genera un cargo por cada noche.
3. **Estadía:** los consumos se agregan como cargos y descuentan stock en ese momento.
4. **Cobrar:** se eligen cargos y se genera una **venta**, que pasa por la caja y `EmisionService`. Dividir la cuenta es
   crear varias ventas con cargos distintos.
5. **Check-out:** con saldo cero, libera las noches que no se usaron y deja la habitación sucia.

**Adelantos:** cada uno es una venta con su comprobante, y la venta final cobra solo el saldo. La forma exacta de
declararlos a SUNAT se define con el contador **antes** de programar la fase 5B.

## D8. Pantallas

**Agregar empresa**

```text
┌ Agregar empresa ─────────────────────────────────────┐
│ RUC [20xxxxxxxxx] (Consultar SUNAT)                  │
│ Razón social [.....................................] │
│ ¿Qué punto de venta usará?                           │
│ ( ) Market  ( ) Ferretería  ( ) Hotel                │
│ ( ) Ninguno: solo facturador                         │
│ ¿Cómo factura?                                       │
│ ( ) Con IGV   ( ) Exonerada   ( ) Inafecta           │
│ Administrador: (•) Yo ( ) De mi equipo ( ) Invitar   │
│                          [Cancelar] [Crear empresa]  │
└──────────────────────────────────────────────────────┘
```

**Punto de venta (market y ferretería)**

```text
┌ LOGO  Mi Market      Caja 1 · abierta      Operador ─┐
│ [ Buscar o escanear...          ] │ Cliente: Varios  │
│ [Pan] [Verduras] [Bebidas] [...]  │ 2 × Arroz  9.00  │
│                                   │ 1 × Aceite 8.50  │
│  Arroz 1 kg   4.50   Stock 32     │ Descuento  0.00  │
│  Aceite 1 L   8.50   Stock 5      │ TOTAL  S/ 17.50  │
│                                   │ (Boleta)(Factura)│
│ [En espera (2)]                   │ [ COBRAR  F9 ]   │
└───────────────────────────────────┴──────────────────┘
```

**Cobro**

```text
┌ Cobrar S/ 17.50 ─────────────────┐
│ Efectivo  [20.00]                │
│ Yape [0.00]   Tarjeta [0.00]     │
│ Vuelto            S/ 2.50        │
│ [ Cobrar e imprimir ]            │
└──────────────────────────────────┘
```

**Cierre de caja**

```text
┌ Cerrar caja 1 ───────────────────────────────────┐
│ Medio        Esperado    Contado     Diferencia  │
│ Efectivo       540.00   [538.00]          -2.00  │
│ Yape           210.00   [210.00]           0.00  │
│ Tarjeta        330.00   [330.00]           0.00  │
│ Observación [................................]   │
│                         [Cancelar] [Cerrar caja] │
└──────────────────────────────────────────────────┘
```

**Compras con casillas**

```text
┌ Compras · Noviembre 2026 ────────────────────────────────┐
│ [x] Seleccionar todos (128)         Solo SSCO [ ]        │
│ [x] F001-23   Proveedor A   1,200.00   Por descargar     │
│ [x] F004-87   Proveedor B     350.00   ⚠ Lista SSCO      │
│ [ ] F010-11   Proveedor C      80.00   Descargado        │
│ 2 elegidos · usarán 2 de 480 descargas                   │
│              [Descargar seleccionados] [ZIP]             │
└──────────────────────────────────────────────────────────┘
```

**Generar habitaciones**

```text
┌ Apertura del hotel · Paso 3 de 4 ────────────────────┐
│ Pisos [3]                                            │
│ Piso 1: [8] habitaciones desde [101] Tipo [Simple]   │
│ Piso 2: [8] habitaciones desde [201] Tipo [Doble]    │
│ Piso 3: [4] habitaciones desde [301] Tipo [Suite]    │
│ Vista previa: 20 habitaciones                        │
│ 101 102 103 104 105 106 107 108 ...                  │
│                           [Atrás] [Crear las 20]     │
└──────────────────────────────────────────────────────┘
```

**Tablero del hotel**

```text
┌ Hoy: 4 llegadas · 3 salidas · 12 de 20 ocupadas ─────┐
│ PISO 1                                               │
│ ┌ 101 ─────┐ ┌ 102 ─────┐ ┌ 103 ─────┐ ┌ 104 ─────┐  │
│ │ OCUPADA  │ │ LIBRE    │ │ SUCIA    │ │ MANTEN.  │  │
│ │ Sale 18  │ │ Limpia   │ │ Llega hoy│ │ Hasta 20 │  │
│ │ S/ 80.00 │ │[Ingreso] │ │[Limpia]  │ │          │  │
│ └──────────┘ └──────────┘ └──────────┘ └──────────┘  │
└──────────────────────────────────────────────────────┘
```

En celular, el carrito pasa a una barra inferior con el total, y las tablas se muestran como tarjetas.

## D9. Fases y tiempo

El tiempo es el de trabajo de Claude, escribiendo el código y ejecutando las pruebas. **No incluye** tu revisión, las
pruebas contra SUNAT beta, las consultas al contador ni el despliegue.

| Fase | Entrega | Tiempo aproximado |
|---|---|---|
| 1. Base | Usuarios por empresa, operadores, alta, logo, IGV y registro | 30 min |
| 2. Compras | Casillas, descarga masiva y SSCO | 20 min |
| 3. POS y market | Venta, caja, ticket, productos y stock | 45 min |
| 4. Ferretería | Medidas, precio por mayor, cotizaciones, crédito y almacén | 25 min |
| 5A. Hotel: operación | Habitaciones, tarifas, tablero, estadía, limpieza, check-out y factura de exportación a no domiciliados | 40 min |
| 5B. Hotel: reservas | Calendario, reservas, adelantos, temporadas y reportes | 30 min |
| 6. Cierre | Reportes, panel, manual y preparación del despliegue | 20 min |

Orden: la fase 1 va primero. La 2 es independiente. Las fases 4 y 5 necesitan la 3.

### Fase 1: implementada (rama `feat/pos-fase-1`, commit `e157301`, sin desplegar)

| Tema | Qué quedó |
|---|---|
| Datos | Migración `2026_12_19_000001`: tablas `empresa_user` y `tasas_igv`; columnas nuevas en `planes`, `empresas`, `invitaciones` y `comprobante_items`. Solo agrega; tiene `down()`. |
| Acceso | `User::empresasAccesibles()`, `rolEnEmpresa()`, `puede()` e `idsConPermiso()`; la tabla de permisos es `Empresa::PERMISOS`. Pantallas, descargas y `EmisionService` usan esos métodos. Una empresa ajena da 404. |
| Roles | Nuevo rol de cuenta `empresa`, con `admin` u `operador` en cada empresa. `dueno`, `emisor` y `lectura` no cambian. |
| Cupos | `EquipoService::cupos()`: administradores (`max_usuarios`) y operadores (`max_operadores`, que si está vacío vale lo mismo). El dueño no ocupa lugar. `emisor` y `lectura` cuentan como operadores. Bajar de plan no quita a nadie. |
| Equipo | El dueño invita a cualquiera y cambia el acceso de cada persona por empresa. El administrador de una empresa solo ve a la gente de su empresa e invita o quita operadores. |
| Alta de empresa | Tipo de POS e IGV obligatorios, sin valor por defecto, y validados en el servidor. Si el plan no tiene `permite_pos`, solo se puede elegir "Ninguno". Administrador: yo mismo, alguien del equipo o una invitación. |
| Configuración | Secciones nuevas: "Punto de venta e IGV" (el tipo solo lo cambia el dueño; los productos se actualizan en bloque, con confirmación) y "Logo y ticket". |
| Logo | `LogoService`: revisa el contenido real del archivo (PNG, JPG o WebP, hasta 2 MB), lo vuelve a dibujar como PNG y lo guarda en el disco privado. Sale en el menú y en el PDF de ventas, no en Compras. |
| IGV por fecha | `TasaIgv::vigente()`, `Empresa::tasaIgv()` y la tasa guardada en cada línea. La nota de crédito usa la tasa del comprobante que modifica. En el panel está "Tasas de IGV"; un régimen especial solo se puede elegir si tiene una tasa cargada (hoy no hay ninguna). |
| Registro | Se inicia sesión solo con el correo. En el registro y la invitación el campo del nombre dice "Tu nombre" ("No se usa para iniciar sesión") y el acceso dice "Correo electrónico". Antes decía "Usuario" y llevaba a crear la cuenta dos veces. |
| Pruebas | `UsuariosPorEmpresaTest`, que también recorre todas las rutas GET de `/app` con un usuario de otra empresa. |

### Fase 2: implementada (rama `feat/pos-fase-1`, sin desplegar)

| Tema | Qué quedó |
|---|---|
| Casillas | Casilla por fila, casilla de la página y "Elegir los N del filtro". La selección se revisa en el servidor contra el lote de la empresa. |
| Descarga masiva | `ComprasService::descargarSeleccion()` reutiliza `encolar()`: lo ya descargado o en cola no se vuelve a pedir ni gasta cupo. Antes de empezar dice cuántos se pedirán y cuánto cupo queda; si no alcanza, ofrece "Descargar solo N". Desde el plan Intermedio (`permite_lote`). |
| Fallidos y ZIP | "Reintentar los fallidos" y "ZIP de los seleccionados" (los ids viajan en la sesión, no en la URL). Si falta el PDF dice "PDF no disponible". |
| SSCO: datos | Migración `2026_12_19_000002`: `ssco_sujetos` (único por RUC y lista) y `ssco_importaciones`. No guarda representantes ni socios. |
| SSCO: sincronización | `SscoService` y comando `sunat:ssco` (diario 06:30, `--forzar`). Usa `If-Modified-Since`, HTTPS, tiempo y tamaño máximos; lee columnas por encabezado y agrupa por RUC. Si el archivo cambió de formato, llega vacío o trae menos de la mitad, conserva la lista anterior. Quien sale queda inactivo con fecha. URL en `config/services.php` (`sunat_ssco`). |
| SSCO: pantallas | En Compras: etiqueta "Figura en la lista SSCO", filtro "Solo SSCO" y aviso del periodo. Página `app/compras/ssco` con buscador y enlaces a SUNAT. En el panel: "Listas SSCO" con el historial y un indicador rojo si la última revisión falló. Si la lista está vieja lo dice; nunca dice "RUC limpio". |
| Pendiente | El aviso SSCO en proveedores e ingreso a almacén llega con el almacén (fase 3). |
| Pruebas | `ComprasTest` (selección, límite, resumen, fallidos, ZIP, PDF faltante, SSCO) y `SscoTest` (archivos simulados, sin llamar a SUNAT). |

### Fase 3: implementada en parte (rama `feat/pos-fase-1`, commit `853d2f8`)

| Tema | Qué quedó |
|---|---|
| Datos | Migración `2026_12_19_000003`: `cajas`, `caja_turnos` (la columna única `abierta_caja_id` impide dos turnos abiertos en una caja), `caja_movimientos`, `ventas` (única por empresa y clave del intento), `venta_items`, `venta_pagos`, `stock_movimientos` (único por producto, tipo y origen), `categorias`; columnas nuevas en `productos`, `empresas` (`vende_sin_stock`, `nota_interna`, `descuento_max`) y `comprobantes.venta_id`. Solo agrega; tiene `down()`. |
| Permisos | `vender` (dueño, administrador y operador) y `administrar_pos` (dueño y administrador: sin tope de descuento y ven todas las ventas). |
| Venta | `Pos\VentaService::cobrar()`: precios del catálogo, descuento por línea y total (repartido; la última línea absorbe el redondeo), tope por rol, pago mixto con vuelto solo en efectivo, stock con bloqueo y comprobante por `EmisionService` en la misma transacción. Un doble clic devuelve la misma venta. Si falta stock, cupo o caja, no se crea nada. |
| Caja | `Pos\CajaService`: apertura con monto inicial, ingresos y egresos con motivo, esperado por medio de pago y cierre con conteo. Solo quien abrió la caja la cierra; cerrada no se edita. |
| Stock | `Pos\StockService`: kardex que no se edita, costo promedio en entradas, ajuste a lo contado. Productos con código de barras, costo, stock mínimo y botón rápido. Con ventas o kardex, "Eliminar" desactiva. |
| Pantallas | `app/pos` (buscar o escanear con el foco fijo, botones rápidos, cliente con DNI/RUC, boleta, factura o nota de venta, en espera F4, cobrar F9), `app/pos/caja`, `app/pos/ventas` y ticket de 58/80 mm con QR y hash (`app/pos/ticket/{venta}`). En la empresa: "Reglas de venta". |
| Estado de la venta | Si SUNAT rechaza el comprobante, la venta se muestra como "Requiere corrección". |
| Falta de esta fase | Lotes y vencimientos, bolsas ICBPER (necesita al contador) e importar/exportar productos en Excel. Presentaciones e ingreso a almacén llegaron en la fase 4; anulación, devolución y reportes, después (ver abajo). |
| Pruebas | `PosTest` (18 casos) y la prueba de aislamiento que recorre todas las rutas `/app`, ahora con una venta del POS. |

### Fase 4: implementada (rama `feat/pos-fase-1`, sin desplegar)

| Tema | Qué quedó |
|---|---|
| Datos | Migración `2026_12_19_000004`: `producto_presentaciones` (código de barras único por empresa), `producto_precios` (por mayor, único por producto y cantidad), `cotizaciones` (número único por empresa) y `cotizacion_items`, `abonos`, `proveedores` (único por empresa y RUC), `proveedor_productos` (único por proveedor y código), `ingresos` (`lote_item_id` único: una compra de SUNAT se ingresa una vez) e `ingreso_items`. Columnas nuevas: `productos.modelo/medida/ubicacion`, `ventas.forma_pago/saldo/cotizacion_id`, `venta_items.presentacion_id/factor`. Solo agrega; tiene `down()`. |
| Unidades | Se agregaron galón (`GLL`), metro cuadrado (`MTK`), paquete (`PK`) y docena (`DZN`) del catálogo 03. Se venden con hasta 4 decimales kilo, metro, litro, galón y metro cuadrado. |
| Presentaciones | En Productos: nombre, unidad SUNAT, cuántas unidades base contiene, código de barras y precio. El stock siempre se lleva en la unidad base (vender 2 cajas × 100 descuenta 200). El comprobante sale con la unidad y el precio de la presentación. Un código de barras no puede repetirse entre productos y presentaciones. Una presentación ya vendida no se borra: se desactiva. |
| Precio por mayor | Hasta 5 escalones "desde N unidades, precio X". `Producto::precioPara()` toma el escalón más alto alcanzado. El carrito lo marca "Precio por mayor". |
| Búsqueda | El punto de venta y Productos buscan también por marca, modelo, medida y ubicación; los resultados muestran esos datos y botones para agregar cada presentación. |
| Cotizaciones | `Pos\CotizacionService`: mismos precios, presentaciones y topes de descuento que la venta, sin revisar ni reservar stock. Se crean desde el POS ("Guardar como cotización", vigencia de 1 a 90 días). Página `app/pos/cotizaciones`: PDF (`app/pos/cotizaciones/{id}/pdf`), envío por WhatsApp con el número vinculado de la empresa, anular y "Vender". Al vender se cobra lo cotizado (las líneas salen de la base, no del navegador), se revisa el stock y se avisa si el precio de catálogo cambió. Vencida, vendida o anulada no se vende. |
| Crédito | Solo con factura: cuotas que suman el total y vencen después de hoy (botón "Repartir en cuotas mensuales"). El comprobante va con forma de pago crédito y sus cuotas. La boleta sigue al contado. Página `app/pos/creditos`: saldo por cobrar y abonos (`Pos\AbonoService`), que entran a la caja abierta de quien los registra y suman en el esperado del cierre. |
| Almacén | Página `app/almacen` (menú "Almacén", para dueño, emisor y administrador: permiso `productos`). Ingreso manual con proveedor opcional, o desde Compras con "Ingresar a almacén" en cada factura o boleta descargada: lee el XML, propone las líneas y sugiere el producto que se usó antes con ese proveedor y código (si el proveedor no manda código, se usa la descripción). Cada línea se relaciona con un producto propio y su presentación, o se crea el producto. El costo sin IGV entra al costo promedio. Muestra el aviso SSCO si el proveedor figura en la lista (no bloquea). |
| Datos de prueba | `EquipoPruebaSeeder` crea una tercera empresa, `FERRETERIA DE PRUEBA S.A.C.` (RUC ficticio 20000000095), con `admin.ferreteria` y `operador.ferreteria`, y 5 productos con marca, ubicación, presentaciones (caja de clavos, rollo de cable) y precios por mayor. |
| Pruebas | `FerreteriaTest` (19 casos) y la prueba de aislamiento, ahora con una cotización. |
| Rubro | El dueño cambia el rubro (Market, Ferretería, Hotel o Ninguno) en la empresa → "Punto de venta e IGV" mientras la empresa solo haya emitido en beta. Con el primer comprobante real (producción) el rubro queda fijo (`EmpresaService::motivoRubroFijo()`). Desde "Ninguno" siempre se puede elegir un rubro. |
| Cuentas de prueba | Migración `2026_12_19_000005`: `cuentas.prueba_pos`. Con la marca, la cuenta usa el punto de venta aunque su plan no lo incluya. Se activa en el panel: Cuentas → la cuenta → "Habilitar POS de prueba" (o "Quitar"). `EquipoPruebaSeeder` la activa y ya no pisa el rubro al volver a ejecutarse. |
| Empresa en el POS | Con más de una empresa con punto de venta, al entrar se elige primero la empresa (tarjetas con RUC, rubro, ambiente y caja abierta) y queda recordada en la sesión (`pos.empresa`). Las 6 pantallas (vender, caja, ventas, cotizaciones, créditos y almacén) muestran siempre la razón social, el RUC, el rubro y si está en beta o producción. «Cambiar de empresa» vuelve a la elección y avisa si se vacía la venta en curso. |
| Pendiente | Lotes y vencimientos, Excel de productos e ICBPER (siguen de la fase 3). El mapeo de compras no convierte unidades del proveedor: si factura por caja, se elige la presentación "caja" en la línea. |

### Anulación, devolución y reportes del POS: implementados (rama `feat/pos-fase-1`)

| Tema | Qué quedó |
|---|---|
| Datos | Migración `2026_12_29_000001`: `devoluciones` (tipo, motivo, monto, lo rebajado del saldo, reembolso con su medio y turno, si repone stock y la nota de crédito) y `devolucion_items`; columna `ventas.devuelto`. Solo agrega; tiene `down()`. |
| Quién | Dueño o administrador de la empresa (`administrar_pos`). El operador no ve la opción. |
| Cómo | En Ventas del punto de venta, «Anular o devolver»: anular toda la venta (error al vender) o devolver cantidades por línea, con motivo, medio del reembolso y la casilla «Volver los productos al stock» (desmarcar si están dañados). Muestra antes cuánto se devuelve, cuánto baja del saldo y cuánto sale de la caja. |
| SUNAT | Boleta o factura aceptada: nota de crédito electrónica en la misma transacción (`Pos\DevolucionService`), serie BC/FC de la empresa, motivo 01 (anulación) o 06 (devolución total) si se devuelve todo de una vez; 07 (por ítem) si es parcial o ya hubo devoluciones. Usa un comprobante del plan. Comprobante pendiente o con error: espera a SUNAT. Rechazado, ya anulado o nota de venta: solo se registra, sin nota. |
| Dinero | Al crédito, lo devuelto rebaja primero el saldo; solo el exceso se reembolsa. El reembolso sale de la caja abierta de quien lo registra (en efectivo, no más de lo que hay) y `CajaService::esperado()` lo resta en ese turno; los pagos de una venta anulada ya no se quitan del turno original (se contaría dos veces). |
| Stock | Se repone solo lo que la venta descontó (líneas con movimiento `venta`), en unidad base (cantidad × factor), con movimiento `devolucion` que no se repite. |
| Estado | La venta queda «Anulada» cuando se devuelve todo y «Devolución parcial» mientras tanto; la lista muestra cada devolución y su nota de crédito. La caja muestra las devoluciones pagadas del turno. |
| Reportes | Página `app/pos/reportes` (dueño y administrador; botón en el punto de venta y en Ventas). Rango de hasta 366 días, por la fecha de la venta y sin lo devuelto: venta neta, ganancia y margen (costo del momento de la venta), ticket promedio, saldo por cobrar; por producto (100 primeros), por día, por vendedor y por documento; cobrado por medio de pago (pagos + abonos − reembolsos, por la fecha en que ocurrieron). Por producto y por día se descargan en CSV para Excel (separador `;`). |
| Pruebas | `DevolucionesTest` (7 casos): anulación con nota 01, devolución parcial y el resto con 07, sin caja o sin efectivo, comprobante pendiente o rechazado, permisos, venta al crédito y la pantalla con los reportes. |

## D10. Riesgos

| Riesgo | Cómo se controla |
|---|---|
| Un usuario ve datos de otra empresa | Control único y prueba que recorre todas las rutas |
| Error de IGV, sobre todo el 01/01/2027 | Tasa por fecha, pruebas de cambio de año y validación en beta |
| Venta, caja y stock no coinciden | Una sola transacción, movimientos que no se editan y pruebas en MySQL |
| El cupo del plan se agota en plena venta | Aviso previo; los cupos se ajustarán al alinear los planes |
| SUNAT cambia el archivo de SSCO | Se conserva la última lista válida y se avisa |
| El volumen del POS satura la cola | Separar la cola de SUNAT de la de descargas y vigilar los pendientes |
| Datos personales de huéspedes | Guardar lo mínimo y limitar el acceso |

## D11. Decisiones

**Confirmadas**

- Cada empresa elige Market, Ferretería, Hotel o Ninguno. Con "Ninguno" solo usa el facturador.
- Las empresas y su tipo los define quien compró el plan.
- Intermedio: 1 administrador, 3 usuarios, 3 operadores y 3 empresas. Los demás planes siguen la misma regla.
- Los precios y cupos actuales no se cambian por ahora.
- El hotel alquila **solo por noche**.

**Pendientes, con su valor por defecto**

| Decisión | Por defecto | Se necesita antes de |
|---|---|---|
| Qué planes incluyen el POS | Apagado en todos | Publicar la fase 3 |
| Selección múltiple de compras | Desde Intermedio, como hoy | Publicar la fase 2 |
| Nota de venta interna | Apagada | Publicar la fase 3 |
| Tasa especial de hoteles y bolsas plásticas | Sin activar | Usarlas en producción; consultar al contador |
| Adelantos de reservas y registro de huéspedes | Propuesta de D7 | Empezar la fase 5B; consultar al contador |
| Máximo de habitaciones por plan | Sin límite | Publicar la fase 5A |
| Factura de exportación de hospedaje: código del catálogo 51, leyenda, TAM y alimentación | Propuesta de C8.7 | Programar esa parte de la fase 5A; consultar al contador |

---

## Fuentes externas

- [SUNAT: sujetos sin capacidad operativa](https://www.sunat.gob.pe/padronesnotificaciones/sujeSinCapacidadOperativa.html)
- [SUNAT: EIRL y sociedades cuyos titulares o socios son SSCO](https://www.sunat.gob.pe/padronesnotificaciones/relacion-ssco.html)
- [SUNAT: reducción del IGV para restaurantes y hoteles](https://emprender.sunat.gob.pe/principales-impuestos/imp-general-las-ventas-igv/reduccion-igv-para-restaurantes-hoteles)
- [El Peruano: ley que modifica la Ley 31556](https://busquedas.elperuano.pe/dispositivo/NL/2357993-3)
- [gob.pe: impuesto al consumo de las bolsas de plástico](https://www.gob.pe/7941-impuesto-al-consumo-de-las-bolsas-de-plastico-icbp)

Las normas y tasas se consultaron mediante búsqueda el 16/12/2026. Confirmarlas con el contador antes de usarlas.
