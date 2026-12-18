# Backend · Laravel API

Lee primero el `CLAUDE.md` de la raíz (stack, reglas y contrato de la API).

## Convenciones

- Laravel 11+ / PHP 8.3, solo API (sin Blade). Rutas en `routes/api.php`, todas bajo `auth:sanctum` salvo registro, login y recuperación de contraseña.
- Estructura: `app/Http/Controllers/Api/*`, validación en `FormRequest`, respuestas con `JsonResource`, autorización con `Policy` por modelo.
- Lógica que no es CRUD trivial (expandir recurrencias, estadísticas del año) en clases de `app/Services/`, con tests unitarios.
- Modelos con el trait `HasUuids`. Claves primarias `uuid`.
- Tests con Pest (o PHPUnit si ya está instalado) contra **PostgreSQL**, no SQLite: el esquema usa `citext`, arrays y RLS. Base de datos de test separada (`planificador_test`) en `.env.testing`.
- Formatea con `./vendor/bin/pint` antes de terminar.

## Autenticación con Sanctum (tokens de API)

- `php artisan install:api` instala Sanctum y crea la migración `personal_access_tokens`.
- **Cambia `$table->morphs('tokenable')` por `$table->uuidMorphs('tokenable')`** en esa migración: los usuarios tienen id UUID y la versión por defecto usa enteros.
- Login y registro devuelven `$user->createToken($deviceName)->plainTextToken`. Logout: `$request->user()->currentAccessToken()->delete()`.
- El frontend guarda el token y lo envía como `Authorization: Bearer`. No uses el modo SPA de Sanctum (cookies/CSRF): aunque hoy web y API comparten dominio, el frontend debe poder vivir en otro.
- `SESSION_DRIVER=array` en `.env`: la API no usa sesiones de Laravel.
- CORS (`config/cors.php`): permite solo el origen del frontend (`FRONTEND_URL`), `supports_credentials = false`.
- Limita intentos de login y de recuperación con `throttle` (p. ej. 5 por minuto).

## Base de datos

`docs/db/schema.sql` es el **diseño de referencia**. La fuente de verdad son las **migraciones de Laravel**, que deben reproducirlo con estos ajustes para que encaje con Laravel y Sanctum:

| En `schema.sql` | En las migraciones | Motivo |
|---|---|---|
| `users.password_hash` | `users.password` | Es la columna que usan `Auth`, `Hash` y el cast `hashed` de Laravel. |
| tabla `sessions` propia | **no se crea** | Las sesiones de login son los tokens de `personal_access_tokens` (Sanctum). Borra también la migración `sessions` por defecto de Laravel. |
| tabla `password_reset_tokens` propia (`id`, `user_id`, `token_hash`) | la de Laravel (`email` PK, `token`, `created_at`) | Así funciona el `Password` broker sin código propio (`Password::sendResetLink` / `Password::reset`). El token ya se guarda hasheado. |
| trigger `create_default_categories` | **sin trigger**: se crean en código al registrarse (`CreateDefaultCategories` en el flujo de registro, dentro de la misma transacción) | Con RLS activo el trigger falla porque aún no hay `app.user_id`, y en código se puede testear. |
| `email citext`, `ON DELETE SET NULL (category_id)`, arrays, `CHECK`, políticas RLS | `DB::statement(...)` dentro de la migración | El Schema Builder de Laravel no los soporta. |

Mantén igual el resto: UUID, `citext`, la FK compuesta `(user_id, category_id)` → `categories(user_id, id)`, los `CHECK`, los índices y los colores por defecto:

| Categoría | Color | position |
|---|---|---|
| Fijo | `#C9CDF2` | 1 |
| Urgente | `#EB775A` | 2 |
| Importante | `#8DC63F` | 3 |
| Nueva | `#F4B942` | 4 |

`recurrence_days` es `smallint[]`: crea un cast propio (`App\Casts\PgSmallintArray`) que convierta entre `{1,3,5}` y `[1,3,5]`.

## Aislamiento multitenant (dos capas)

1. **Aplicación (obligatoria)**: consulta siempre a través de la relación del usuario (`$request->user()->tasks()`), nunca `Task::find($id)` suelto. Las `Policy` comprueban `user_id`. Un recurso de otro usuario responde **404**, no 403.
2. **RLS en PostgreSQL (refuerzo)**: las políticas usan `current_setting('app.user_id', true)`. Para que funcionen:
   - La app se conecta con un rol **que no es el propietario de las tablas** (`planificador_app`), o se añade `ALTER TABLE ... FORCE ROW LEVEL SECURITY`. Si no, el propietario se salta RLS y la capa no protege nada.
   - Un middleware `SetTenantContext`, después de `auth:sanctum`, ejecuta `SELECT set_config('app.user_id', ?, false)` con el id del usuario y lo vacía al terminar la petición (`terminate`). No uses conexiones persistentes de PDO.
   - Las migraciones se ejecutan con el rol propietario (`DB_MIGRATION_*` o conexión `pgsql_owner`).
   - Si RLS da problemas al empezar, déjala desactivada en local y actívala antes de desplegar, pero la capa 1 siempre va.

## Recurrencias

- La tabla `tasks` guarda la tarea "plantilla". `GET /api/occurrences?from&to` la expande en el rango: `daily`, `weekly` (con `recurrence_days`, 1 = lunes … 7 = domingo), `monthly` (mismo día del mes; si no existe, se omite), `yearly`, hasta `recurrence_until`.
- Aplica `task_exceptions`: `is_skipped` quita la ocurrencia, `is_completed` la marca hecha solo ese día.
- Respuesta de cada ocurrencia: `{ task_id, date, start_time, end_time, title, notes, category_id, is_completed, is_recurring }`, ordenada por fecha y hora (las de todo el día primero).
- Rango máximo: 400 días (la vista Año usa `/api/stats/days`).

## Avisos y notificaciones push

- `task_reminders` guarda los avisos de cada tarea (`amount` + `unit`); se escriben con `Task::syncReminders`, que conserva las filas que no cambian (su `created_at` evita avisos atrasados).
- `reminders:send` (cada minuto, contenedor `scheduler`): `DueReminders` busca los avisos cuyo momento cae en los últimos 10 minutos, en la zona horaria de cada usuario y sobre las ocurrencias ya expandidas por `OccurrenceExpander` (saltadas, movidas y completadas incluidas). Las tareas de todo el día cuentan desde las 09:00. No salta un aviso cuyo momento es anterior a su creación o a la última edición de la tarea.
- `reminder_deliveries` (único por aviso + fecha original + momento) evita enviarlo dos veces; se purga a los 7 días con `model:prune`.
- El envío va a la cola (`SendPushNotification` → `WebPushSender`, librería `minishlink/web-push`). Las suscripciones que el servicio de push da por caducadas (404/410) se borran.
- Claves VAPID en `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` / `VAPID_SUBJECT`. Las crea `scripts/vapid-keys.sh` si faltan (lo llaman `make up` y `deploy.sh`; también `php artisan push:vapid`). **No las cambies** una vez en producción: invalidan todas las suscripciones. Sin `VAPID_SUBJECT` se usa `APP_URL` si es https, o `mailto:` + `MAIL_FROM_ADDRESS`.
- En los tests se usa `Queue::fake()` y se simula `WebPushSender` (nunca se llama a un servicio de push real).

## Despliegue (VPS de DigitalOcean)

Docker Compose en un droplet (ver `README.md`): Caddy termina HTTPS y pasa a nginx, que sirve la SPA y manda `/api` a php-fpm.
- La imagen `production` del `Dockerfile` arranca con `entrypoint.sh`: `migrate --force` (solo el contenedor `php`, `RUN_MIGRATIONS=true`) y `php artisan optimize` si `APP_ENV=production`.
- `bootstrap/app.php` confía en `X-Forwarded-*` solo desde IPs privadas (la red de Docker), para que `request()->ip()` sea la del usuario y los `throttle` vayan por persona. Si algún día hay otro proxy delante (p. ej. Cloudflare con la nube naranja), hay que revisar esa lista.
- Variables de entorno: el contenedor solo ve las que declara `docker-compose.yml` (`x-php-environment`); una variable nueva en `.env` hay que añadirla también allí.
- `APP_DEBUG=false` siempre en el servidor. No toques configuración de servidor sin pedirlo.
