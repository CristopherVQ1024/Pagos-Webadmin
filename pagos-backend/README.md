# pagos-backend

API de un portal de pagos multiempresa. Cada empresa se registra, conecta sus propias llaves de pasarela y cobra con enlaces de pago. PHP 8.3 o superior, Slim 4, Eloquent y MySQL.

Estado de las fases del plan: 1 a 4 hechas (esqueleto, sesión, empresa, usuarios, auditoría, contrato de pasarelas Culqi y Niubiz y conexión de credenciales). Después se sumaron PayPal, cobros, checkout público y webhooks. Las devoluciones vienen en la fase siguiente y sus tablas ya están en `db/schema.sql`.

## Decisiones que conviene recordar

- Los montos viajan y se guardan en céntimos enteros (`INT UNSIGNED`), no en `DECIMAL`. Culqi ya trabaja en céntimos y así no aparecen decimales en PHP ni en el front. Solo se pasa a decimal en el borde de Niubiz.
- Ingreso con correo y clave. El JWT es HS256 propio, dura 24 horas y se puede renovar en `/auth/renovar`.
- `ID_EMPRESA` y el rol salen siempre de la base a partir del token, nunca del cliente.
- Las llaves de las pasarelas se guardan cifradas con AES-256-GCM, atadas a empresa, pasarela y ambiente. La llave de cifrado vive solo en el `.env`.
- Una conexión solo se guarda si la pasarela acepta las llaves. Si las rechaza da 422 y si no responde 502, y en ambos casos no queda nada guardado.
- Con `PAGOS_MODO=simulado` cada pasarela real queda envuelta por una simulada que valida el formato pero no sale a la red y no cobra en producción.
- Sin `.env` completo, o con `PAGOS_LLAVE_CIFRADO` que no mida 32 bytes en base64, la API no arranca.

## Local

MySQL es el contenedor Docker `mysql` de la laptop. Solo se levanta cuando se necesita.

```fish
docker compose -f /home/cristopher/Docker/dev/compose.yml up -d mysql
composer install
scripts/dev.sh preparar
scripts/dev.sh servir
```

`preparar` crea las bases `pagos`, `pagos_test` y `pagos_e2e`, el usuario de MySQL, el `.env` con un `JWT_SECRET` y una `PAGOS_LLAVE_CIFRADO` aleatorios, y aplica `db/schema.sql`. Se puede repetir sin problema. `servir` publica la API en `http://localhost:8000`, o en el puerto de la variable `PUERTO`.

```fish
scripts/dev.sh probar
scripts/dev.sh e2e
docker compose -f /home/cristopher/Docker/dev/compose.yml stop mysql
```

`e2e` recrea `pagos_e2e` y sirve la API en `127.0.0.1:8001` en modo simulado, para las pruebas de extremo a extremo del front.

Cambiar la clave de un usuario sin pasar por la API, por ejemplo si olvidó la suya:

```fish
read -s -P 'Clave nueva: ' clave; echo $clave | php scripts/cambiar-clave.php correo@empresa.pe
```

## Variables de entorno

Ver `.env.example`. Las obligatorias son `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `JWT_SECRET` (32 caracteres o más), `PAGOS_LLAVE_CIFRADO` (`openssl rand -base64 32`), `PAGOS_URL_PUBLICA`, `API_URL_PUBLICA` y `PAGOS_MODO` (`simulado` o `real`).

- `CORS_ORIGINS`: orígenes permitidos, separados por coma y sin espacios.
- `TRUSTED_PROXIES`: IPs de los proxies de los que se acepta `X-Forwarded-For`. Vacío si no hay proxy, porque los límites de intentos usan la IP del cliente.
- `APP_BASE_PATH`: carpeta donde se publica la API, vacío si va en la raíz.
- `CULQI_API_URL`, `CULQI_CHECKOUT_JS`, `NIUBIZ_URL_PRUEBAS`, `NIUBIZ_URL_PRODUCCION`, `NIUBIZ_JS_PRUEBAS`, `NIUBIZ_JS_PRODUCCION`, `PAYPAL_API_PRUEBAS`, `PAYPAL_API_PRODUCCION`, `PAYPAL_JS_PRUEBAS`, `PAYPAL_JS_PRODUCCION`: direcciones de las pasarelas. Los valores por defecto de `.env.example` son los verificados el 2026-12-04, y un `.env` creado antes de esa fecha puede traer direcciones anteriores que hay que revisar.
- `PAGOS_HTTP_TIMEOUT`: segundos de espera máxima a una pasarela, 20 por defecto.

## Estructura

```
public/index.php        entrada y manejador global de errores
src/Routes              un archivo por recurso
src/Controllers         toman datos del request y llaman al servicio
src/Services            validan, aplican reglas y dan formato
src/Services/Pasarelas  contrato Pasarela, Culqi, Niubiz, PayPal, simulada, cliente HTTP y catálogo
src/Models              una clase por tabla
src/Middleware          auth.php y cors.php
src/Support             ApiError, Validar, Cifrado, Limite, Redactar, Despues
db/schema.sql           instalación desde cero, se puede aplicar varias veces
scripts/dev.sh          preparar, servir, probar, e2e
scripts/cambiar-clave.php
tests/                  unidad.php con tests/unidad, run.php con tests/casos y tests/falsos
```

## Tablas

| Tabla | Para qué |
|---|---|
| `T_EMPRESAS` | Empresa, slug fijo, RUC, correo y ambiente activo |
| `T_USUARIOS` | Usuarios con rol `admin` u `operador` |
| `T_TOKEN_BLACKLIST` | Hash de los tokens cerrados con logout |
| `T_CREDENCIALES` | Llaves por empresa, pasarela y ambiente, con el secreto cifrado |
| `T_PAGOS` | Cobro que crea la empresa |
| `T_PAGO_INTENTOS` | Cada intento de pago del cliente |
| `T_DEVOLUCIONES` | Devoluciones totales |
| `T_WEBHOOK_EVENTOS` | Idempotencia de webhooks |
| `T_LIMITES` | Ventanas de intentos para login, registro y rutas públicas |
| `T_AUDITORIA` | Acciones de cada empresa, solo con nombres de campos y nunca valores de llaves |

## API

Éxito: `{"status": true, ...}`. Error: `{"status": false, "error": "texto"}`. Los 401 llevan además `codigo`: `sin_token`, `sesion_vencida`, `token_invalido`, `sesion_cerrada` o `usuario_no_disponible`. Las fechas van como `AAAA-MM-DD HH:MM:SS` en hora de Lima.

| Método y ruta | Acceso | Cuerpo | Respuesta |
|---|---|---|---|
| GET /ping | pública | | `{status}` |
| POST /auth/registro | pública, 5 por IP por hora | `{empresa, ruc?, nombre, correo, clave}` | 201 `{token, expira, usuario}`. Correo repetido 409, límite 429 |
| POST /auth/login | pública, 5 fallos por correo y 30 por IP en 15 min | `{correo, clave}` | 200 `{token, expira, usuario}`. Fallo 422, límite 429 |
| GET /auth/me | sesión | | `{usuario}` |
| POST /auth/renovar | sesión | | `{token, expira, usuario}` |
| POST /auth/logout | sesión | | `{}` |
| PUT /auth/clave | sesión | `{actual, nueva}` | `{}` |
| GET /empresa | sesión | | `{empresa}` |
| PUT /empresa | admin | `{nombre?, ruc?, correo?}` | `{empresa}` |
| PUT /empresa/ambiente | admin | `{ambiente}` | `{empresa}`. Para `produccion` exige una credencial activa y válida, si no 422 |
| GET /usuarios | admin | query `limit`, `antes_de` | `{usuarios}` |
| POST /usuarios | admin | `{correo, nombre, rol, clave}` | 201 `{usuario}`. Correo repetido 409 |
| PUT /usuarios/{id} | admin | `{nombre?, rol?, clave?}` | `{usuario}` |
| DELETE /usuarios/{id} | admin | | `{}`. Desactiva, no borra |
| GET /pasarelas | sesión | | `{modo, pasarelas:[PasarelaInfo]}` |
| PUT /pasarelas/{pasarela}/{ambiente} | admin | `{valores:{campo: valor}}` | `{conexion}`. Llaves rechazadas 422, pasarela caída 502, y en ambos casos no se guarda. Los campos secretos que no se envían se conservan |
| POST /pasarelas/{pasarela}/{ambiente}/validar | admin | | `{conexion}` |
| PUT /pasarelas/{pasarela}/{ambiente}/activa | admin | `{activa: bool}` | `{conexion}`. Activar una conexión inválida da 422 |
| DELETE /pasarelas/{pasarela}/{ambiente} | admin | | `{}`. Borra el secreto y deja la conexión inactiva |
| POST /webhooks/{pasarela}/{clave} | pública, 300 por IP por minuto | el aviso de la pasarela | `{estado}`: `procesado`, `ignorado` o `error`. Repetido 200 con `repetido: true`, clave o pasarela sin webhook 404, aviso no reconocido 400, sin poder consultar a la pasarela 503 para que reintente |

`usuario` de sesión: `{id, correo, nombre, rol, empresa}`. `empresa`: `{id, nombre, slug, ruc, correo, ambiente}`. `usuario` de la lista: `{id, correo, nombre, rol, activo, ultimo_acceso}`.

`PasarelaInfo`: `{id, nombre, flujo, capacidades, campos, guia, conexiones:{pruebas, produccion}}`. `conexion`: `{activa, validacion, validacion_detalle, validada_en, publico, pistas, webhook_url, monedas, actualizada_en}`. Los secretos nunca salen, solo `pistas`, y `webhook_url` solo existe si la pasarela tiene webhook. Las rutas son `{pasarela:[a-z]+}` y `{ambiente:pruebas|produccion}`.

Webhooks: la `clave` es la de la credencial (`webhook_url` de la conexión), así que el aviso queda atado a una empresa, pasarela y ambiente. El cuerpo del aviso no se cree: solo aporta el id del evento y la referencia del cargo. El estado se pide a la pasarela con `consultar` usando las llaves de esa credencial, y el intento sale de esa respuesta (metadata de Culqi, `custom_id` de PayPal) o de la referencia ya guardada, siempre dentro de la misma credencial. Solo `aprobado` y `rechazado` cambian el cobro, y pasan por `ConciliacionService` con origen `webhook`. Cada evento se guarda una vez en `T_WEBHOOK_EVENTOS` (sin el cuerpo) y un repetido no se vuelve a procesar salvo que haya quedado en `error`. Sirve sobre todo para el cobro que quedó `desconocido` porque la respuesta de la pasarela no llegó: el aviso lo deja pagado y quita la marca de revisión. Niubiz no tiene webhook.

Reglas de usuarios: nadie cambia su propio rol ni se desactiva a sí mismo (403), la clave propia se cambia con `PUT /auth/clave`, y siempre queda al menos un admin (409). Un usuario desactivado pierde la sesión de inmediato.

## Pruebas

`scripts/dev.sh probar` corre `tests/unidad.php`, sin base de datos, y después `tests/run.php`. Este último recrea `pagos_test`, aplica el esquema dos veces, levanta la API con `php -S` sobre una copia temporal y recorre todo por HTTP. En cada respuesta comprueba que no aparezcan los secretos de prueba ni un hash de clave. Nunca toca la base `pagos`.

`tests/unidad.php` carga además `tests/unidad/pasarelas.php`, `culqi.php`, `niubiz.php` y `paypal.php`, que usan un cliente HTTP falso con respuestas en cola: montos en céntimos, estados de cobro, respuestas vacías o mal formadas sin excepciones, caída de red al cobrar (desconocido), webhooks y la pasarela simulada.

`tests/run.php` levanta la API real contra Culqi y Niubiz falsos (`tests/falsos`, puertos 8095 y 8096, con las formas de respuesta verificadas) con `PAGOS_HTTP_TIMEOUT=2`, y una segunda API en modo simulado en el puerto 8098. Revisa además que los logs no contengan llaves.

Casos actuales: `webhooks` (cobro desconocido que el aviso deja pagado, repetidos, eventos ajenos, cargo desconocido 503 y reintento, claves inválidas 404 y avisos mal formados 400), `sesion` (ping, CORS, 401, arranque sin llave, registro, login, límites 429, renovar, logout y clave), `empresa` (edición, 403 de operador y ambiente), `usuarios` (CRUD, aislamiento por empresa, 403 y último admin) y `pasarelas` (formato, llaves inválidas 422, pasarela caída 502, secreto cifrado, actualizar solo lo público, Niubiz con PEN y USD, desconectar, aislamiento entre empresas, modo simulado, auditoría y logs sin secretos).

## Integraciones: verificado el 2026-12-04

Revisado contra la documentación oficial: [Culqi](https://docs.culqi.com/llms.txt), [referencia de Culqi](https://apidocs.culqi.com/) y [Niubiz](https://desarrolladores.niubiz.com.pe/llms.txt). Los datos públicos de pruebas de Niubiz se probaron en vivo en su sandbox, sin guardarlos en el código.

Confirmado:
- Culqi, flujo con token: `POST /charges` con `Authorization: Bearer sk_...`, `amount` en céntimos y `source_id`. Aprobado responde 201 con `outcome.type` `venta_exitosa`, rechazo de tarjeta responde 402 con `type: card_error`, y 200 con `action_code: REVIEW` pide 3DS. Las llaves se validan con `GET /events?limit=1`, que da 401 con una llave inválida. Referencia: [llaves](https://docs.culqi.com/es/documentacion/pagos-online/llaves), [cargo único](https://docs.culqi.com/es/documentacion/pagos-online/cargo-unico/resumen) y [webhooks](https://docs.culqi.com/es/documentacion/pagos-online/webhooks/).
- Culqi, webhook: el campo `data` llega como texto JSON, se decodifica y se lee `data.id` del cargo. Las devoluciones usan `POST /refunds` con `charge_id`, `amount` y un `reason` de lista fija.
- Niubiz, flujo con retorno: token de acceso con `GET /api.security/v1/security` y Basic, sesión con `POST /api.ecommerce/v2/ecommerce/token/session/{merchantId}`, formulario con `VisanetCheckout.configure` y autorización con `POST /api.authorization/v3/authorization/ecommerce/{merchantId}` enviando `transactionToken`. Se aprueba solo con `STATUS` igual a `Authorized` y `ACTION_CODE` 000 o 010.
- Niubiz maneja un código de comercio por moneda y el monto va como decimal, por eso la conversión de céntimos ocurre solo en ese borde.

Cambios frente al plan:
- Niubiz sandbox es `https://apisandbox.vnforappstest.com` y su script es `https://static-content-qas.vnforapps.com/env/sandbox/js/checkout.js`. Las direcciones del plan ya no sirven.
- El token de acceso de Niubiz se consume al usarse. Se pide uno nuevo antes de cada llamada.
- La sesión de Niubiz dura unos 15 minutos y no 20.
- Mínimos de Culqi: S/ 6.00 y US$ 3.00 (600 y 300 céntimos). El plan decía 300 y 100.
- El script de Culqi es `https://js.culqi.com/checkout-js` y no la ruta anterior de `checkout.culqi.com`.
- Niubiz sí tiene API de devolución y de anulación, pero no está integrada: `devolucion` queda en falso y la devolución se registra como externa.

PayPal, revisado el 2026-12-04 contra [Orders v2](https://developer.paypal.com/api/orders/v2/), [Payments v2](https://developer.paypal.com/api/payments/v2/), el [SDK web v6](https://developer.paypal.com/sdk/js/set-up) y las [monedas](https://developer.paypal.com/api/rest/reference/currency-codes/):
- PayPal no acepta soles. `monedas` devuelve solo `USD` y el mínimo propio es US$ 1.00 (100 céntimos), elegido por nosotros y no por PayPal.
- Llaves: `client_id` público y `client_secret` secreto. Se validan pidiendo `POST /v1/oauth2/token` con Basic, y un 400, 401 o 403 se toma como llave rechazada.
- Flujo `token`: `prepararCheckout` crea la orden con `intent: CAPTURE`, `custom_id` igual al id del intento, `invoice_id` `codigo-intento` y `PayPal-Request-Id`. El front la abre con el SDK v6 y envía el id de la orden como `token` a `/confirmar`. Si PayPal vuelve navegando, llega como `?token=` al retorno, que ya lo acepta.
- `confirmarCobro` primero consulta la orden y solo captura si su `custom_id` es el del intento y está `APPROVED`. Si ya está `COMPLETED`, lee la captura sin capturar de nuevo. La referencia que se guarda es el id de la captura, no el de la orden.
- Captura `COMPLETED` es aprobado, `DECLINED` o `FAILED` es rechazo, y `PENDING` queda desconocido para revisar. Un 422 con `INSTRUMENT_DECLINED`, `TRANSACTION_REFUSED` o `PAYER_CANNOT_PAY` es rechazo.
- `consultar` usa `GET /v2/payments/captures/{id}` y `devolver` usa `POST /v2/payments/captures/{id}/refund` por el total.
- El webhook no verifica la firma de PayPal: igual que con Culqi, el evento `PAYMENT.CAPTURE.*` solo avisa y el estado se confirma con `consultar`.

Sin confirmar, queda como supuesto:
- PayPal solo se probó con un cliente HTTP falso. No se hizo un cobro en su sandbox ni se probó el SDK v6 en el navegador, porque aún no existe la página pública de pago.
- No se verificó un cobro real aprobado de Culqi ni la forma exacta de un rechazo 3DS en producción, solo la documentación.
- La clave de transacción de Niubiz en sandbox no valida a quién pertenece el código de comercio, así que la validación de un código ajeno solo se comprueba en producción.
- Niubiz no tiene consulta de ventas documentada para Pago Web. El endpoint de consulta que responde en sandbox no figura en la documentación leída y no se usa. `consultar` responde desconocido.
- El 3DS real de Culqi exige `device_finger_print_id` en el cargo. Se resuelve en la fase del checkout público.
- Los códigos de rechazo de Niubiz distintos de 000 y 010 se tratan como rechazo sin distinguir su causa.

## Despliegue en cPanel por FTP

1. Importar `db/schema.sql`, con copia de la base si ya tiene datos.
2. `composer install --no-dev` en local.
3. Subir `.htaccess`, `public/`, `src/`, `vendor/` y `storage/` con permiso de escritura.
4. Crear el `.env` en el servidor con `APP_ENV=production`, un `JWT_SECRET` y un `PAGOS_LLAVE_CIFRADO` propios. Con permisos 600 y fuera de los respaldos de la base.
5. Comprobar `/ping`, que `/auth/me` dé 401 y que `/.env`, `/composer.json`, `/vendor/autoload.php`, `/src/Helpers/response.php` y `/storage/php.log` den 403 o 404.
