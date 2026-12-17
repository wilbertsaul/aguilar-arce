# BYT SOLUTION / Aguilar & Arce

## Cómo probar descarga SUNAT (`/descarga-sunat`)

La página tiene dos pestañas reales:

- **Consulta individual**: un comprobante por RUC emisor + serie + correlativo (SOL + json.pe).
- **Listado por mes**: lista la propuesta del Registro de Compras (RCE) de SIRE, 10 por página; 2 comprobantes habilitados y 1 descarga de muestra por listado.

### Requisitos

1. `.env` con `JSONPE_API_KEY` (y `APP_KEY`). No poner credenciales SOL ni de API SUNAT en `.env`, seeders ni código.
2. Cola en marcha: el listado se procesa en segundo plano (SUNAT puede tardar hasta ~2,5 min).
   ```
   php artisan queue:work
   ```
   (`composer dev` ya levanta `queue:listen`.)
3. `php artisan serve` (o Laragon) y `npm run dev` / `npm run build`.

### Prueba manual (la hace el responsable, con sus propias credenciales)

1. Abrir `http://127.0.0.1:8000/descarga-sunat` → pestaña **Listado por mes (real)**.
2. Marcar "Ya tengo mi Client ID y Client Secret" e ingresar RUC, usuario SOL, clave SOL, Client ID, Client Secret y el período.
3. Esperar el listado. Revisar paginación (10 por página) y que solo 2 filas tengan "Descargar muestra".
4. Descargar una muestra: el ZIP trae el XML, el CDR (si SUNAT lo incluyó) y el PDF generado desde el XML (`SERIE-NUMERO.pdf`). El segundo intento debe bloquearse.
5. Para repetir el mismo día con el mismo RUC hay que limpiar los cupos: `php artisan cache:clear` (solo en local).

### Cupos y créditos

| Concepto | Valor | Configuración |
|---|---|---|
| Cupo global diario (individual + listados) | 10 | `CONSULTAS_SUNAT_GLOBAL_DIA` |
| Listados por IP + RUC al día | 1 | `CONSULTAS_SUNAT_PREVIEW_POR_IP_RUC_DIA` |
| Consultas individuales por IP al día | 1 | `CONSULTAS_SUNAT_POR_IP_DIA` |
| Créditos json.pe por comprobante nuevo | 10 (solo `/sunat/xml`) | `JSONPE_COSTO_XML` |

- Listar con SIRE no gasta créditos de json.pe. Un comprobante en caché cuesta 0.
- El PDF se genera localmente desde el XML (dompdf); los flujos públicos no llaman a `/sunat/pdf`.
- Un listado con credenciales inválidas o sin comprobantes no descuenta cupo.
- Las credenciales del flujo público no se guardan en la base de datos: viven cifradas en caché (TTL `CONSULTAS_SUNAT_PREVIEW_TTL_MINUTOS`, 120) y se borran al usar la muestra.

### Tests automáticos

```
php artisan test --filter=DescargaSunatListadoTest
```

Usan `Http::fake()`: nunca llaman a SUNAT ni a json.pe reales.

### Usuario de prueba (solo local)

Cuenta **sin límites** para probar el portal sin gastar créditos de cliente. Define en tu `.env` local
`USUARIO_PRUEBA_EMAIL` y `USUARIO_PRUEBA_PASSWORD` (mínimo 8 caracteres) y ejecuta:

```
php artisan db:seed --class=UsuarioPruebaSeeder
```

El seeder se niega a correr con `APP_ENV=production` y no está en `DatabaseSeeder`.

### Equipo de prueba por roles (solo local)

Para revisar lo que ve cada rol (dueño, administrador y operador de empresa, emisor y solo lectura):

```
php artisan db:seed --class=EquipoPruebaSeeder
```

Crea la cuenta "Grupo de prueba POS" (plan Intermedio) con tres empresas en beta listas para emitir
(BODEGA PRUEBA, con punto de venta Market y productos con stock; HOSTAL PRUEBA; y FERRETERIA PRUEBA, con presentaciones,
precios por mayor y ubicaciones) y estos usuarios, todos con la contraseña de `USUARIO_PRUEBA_PASSWORD`:

| Usuario | Rol |
|---|---|
| `dueno@prueba.test` | Dueño de la cuenta |
| `admin.bodega@prueba.test` | Administrador de BODEGA PRUEBA |
| `operador.bodega@prueba.test` | Operador de BODEGA PRUEBA |
| `admin.hostal@prueba.test` | Administrador de HOSTAL PRUEBA |
| `operador.hostal@prueba.test` | Operador de HOSTAL PRUEBA |
| `admin.ferreteria@prueba.test` | Administrador de FERRETERIA PRUEBA |
| `operador.ferreteria@prueba.test` | Operador de FERRETERIA PRUEBA |
| `emisor@prueba.test` | Emisor (todas las empresas) |
| `lectura@prueba.test` | Solo lectura (todas las empresas) |

El dominio se cambia con `EQUIPO_PRUEBA_DOMINIO`. Se puede volver a ejecutar: deja los roles como en la tabla.
No corre en producción.

## Sistema de facturación: empresas (fase 3)

- `/app/empresas`: alta por RUC (dígito verificador; la consulta al padrón usa 1 consulta DNI/RUC del
  plan, gratis si ya está en caché) y configuración por secciones: datos y domicilio, certificado
  (.pfx/.p12/PEM; la contraseña solo abre el archivo y no se guarda), clave SOL principal y secundaria,
  API SUNAT (opcional, para Compras), series y revisión.
- Claves SOL y API cifradas con `APP_KEY`; el certificado se guarda como PEM en `storage/app/private/certificados`.
  **No cambies `APP_KEY` en producción** o las claves guardadas dejan de poder leerse.
- Para probar en beta sin datos reales: botones "Usar certificado de prueba" (autofirmado) y
  "Usar usuario de pruebas de SUNAT" (MODDATOS). Ninguno de los dos se acepta en producción.
- Pasar a producción exige certificado y SOL reales y un comprobante aceptado en beta (fase 4).
- `config/openssl.cnf` es la configuración mínima con la que PHP genera el certificado de prueba.

## Sistema de facturación: cuentas, planes y pagos (fase 2)

Diseño completo en `docs/diseno-facturacion.md`.

- `/planes` → `/registro` → verificación de correo → `/app/plan` (pago) → `/app`.
- Planes iniciales: `php artisan db:seed --class=PlanFacturacionSeeder` (editables en `/admin` → Planes, tipo *Facturación*).
- Pagos con **Culqi Checkout Custom** (`https://js.culqi.com/checkout-js`): el navegador obtiene un token
  y el servidor crea el cargo en `POST /v2/charges`; si Culqi lo aprueba, el plan se activa en el mismo
  request. El webhook `/webhooks/culqi` no activa nada. Yape solo hasta S/ 2,000 (por encima, solo tarjeta).
- Configurar `CULQI_PUBLIC_KEY` y `CULQI_SECRET` (prueba: `pk_test_…` / `sk_test_…`). Sin ellas, el botón de
  pago muestra "pagos no disponibles".
- Pedido en estado **procesando** = Culqi no respondió: revisar el cargo en el panel de Culqi antes de activar a mano.
- Vencimientos y recordatorios (7 días y 1 día antes) necesitan el scheduler:
  `php artisan schedule:work` (o cron con `schedule:run`) y un servidor de correo (`MAIL_*`).

---

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Sistema de facturación: ventas (fase 4)

- `/app/ventas` lista los comprobantes con su estado SUNAT y descarga PDF, XML y CDR; `/app/ventas/nueva` emite boletas y facturas (contado o crédito con cuotas). La nota de crédito se abre desde un comprobante aceptado.
- Al emitir se consume 1 comprobante del plan y se reserva el correlativo en la misma transacción; si la validación falla no se gasta nada. Un rechazo de SUNAT no devuelve el cupo.
- El envío va por la cola (`EnviarComprobante`). Sin respuesta de SUNAT o con error de clave SOL queda en `error` y se reintenta con el mismo número; `facturacion:reintentar` corre cada 10 minutos. Los rechazados no se reintentan.
- **Producción necesita un worker de cola** (`php artisan queue:work`) además del scheduler; sin worker los comprobantes quedan en `pendiente` hasta el reintento programado.
- XML firmado y CDR se guardan en `storage/app/private/facturacion/{empresa}/{ambiente}/{AAAA-MM}`. El PDF se genera desde el XML.
- La primera emisión aceptada en beta marca la empresa como lista para pasar a producción.
- Pendiente (fase 4b): catálogo de productos, resumen diario y comunicación de baja, envío por correo/WhatsApp.

## Sistema de facturación: prueba gratuita

- Plan `fact-prueba` (lo crea `PlanFacturacionSeeder`): 15 días, 1 empresa, 1 usuario, 20 comprobantes, 10 consultas DNI/RUC y 20 descargas de compras. Los cupos valen para toda la prueba, aunque cambie el mes.
- Se elige en `/planes` ("Empezar prueba gratis") y empieza al verificar el correo. Una cuenta que aún no tuvo plan también puede empezarla desde `/app/plan`.
- Solo emite en beta: con la prueba vigente la empresa no puede pasar a producción.
- Una prueba por DNI/RUC de facturación (`pruebas_gratis` guarda un hash del documento y sobrevive al borrado de la cuenta). El RUC de la empresa ya es único en todo el sistema.
- No se paga ni se renueva. Al pagar un plan durante la prueba, el plan empieza ese día con sus cupos completos.

## Sistema de facturación: envío por WhatsApp

Cada empresa vincula su propio número escaneando un QR (Empresas → Configurar → WhatsApp). Usa un servidor [WAHA](https://waha.devlike.pro) propio de este proyecto: una sesión por empresa.

- Configuración: `WHATSAPP_BASE_URL` y `WHATSAPP_API_KEY` en `.env` (vacíos = función desactivada). `WHATSAPP_POR_MINUTO` limita los mensajes por empresa.
- Solo para planes con `permite_whatsapp` (Intermedio y Avanzado; no la prueba gratuita).
- Envío manual: botón **WhatsApp** en Ventas, para comprobantes aceptados.
- Envío automático: al aceptarse un comprobante con celular del cliente, si la empresa tiene activo el envío automático (job `EnviarComprobanteWhatsapp`, necesita `queue:work`).
- Las pruebas simulan WAHA con `Http::fake`; no se conectan a ningún servidor.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
