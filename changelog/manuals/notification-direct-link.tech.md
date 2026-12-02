# Enlace directo en las notificaciones internas — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-11-30 · **Bounded Contexts:** `Notifications`
- **Revisión:** `review.md` (misma carpeta), 0 hallazgos abiertos tras la revisión 2.

## Qué hace y por qué

Una notificación interna cuyo cuerpo contiene un enlace a una pantalla de la plataforma ofrece un botón **«Ir al enlace»** en la campana de la barra superior y en «Mis notificaciones». Al pulsarlo se visita la ruta `notification_open`, que marca la notificación como leída (si quien pulsa es el destinatario) y redirige al destino.

`Notification` no tiene campo de enlace: solo guarda `subject` y `body`, y el cuerpo es el HTML ya renderizado (`src/Notifications/Infrastructure/Notification/DispatchingSystemNotifier.php:45-47`). El enlace se **deduce del primer `<a href>` del cuerpo**, en el momento de pintar y otra vez al abrir. Por eso no hay migración, no cambia el puerto `SystemNotifier` / `SystemNotification`, no se toca ningún notifier y las notificaciones ya guardadas obtienen el botón sin backfill. La alternativa descartada (campo `link` propio) está en la tabla *Decisiones tomadas* de `plan.md`.

Solo se aceptan destinos internos, así que `notification_open` no sirve como redirección abierta aunque un administrador escriba un enlace externo en una notificación manual.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Aplicación | `src/Notifications/Application/Notification/Link/NotificationLinkExtractor.php` | Extrae y valida el enlace de un cuerpo HTML. PHP puro, sin dependencias | Nuevo |
| UI Web | `src/Notifications/Infrastructure/UI/Web/User/Notification/OpenController.php` | Ruta `notification_open`: autoriza, marca como leída y redirige | Nuevo |
| Twig | `src/Notifications/Infrastructure/Symfony/Twig/NotificationExtension.php` | Filtro `notification_link` | Nuevo |
| Configuración | `src/Notifications/Infrastructure/Symfony/DependencyInjection/services.yaml` (líneas 48-50) | `$internalNotificationsEnabled` de `OpenController` | Modificado |
| Plantilla | `templates/components/List/Action/Open.html.twig` | Acción de fila genérica `List:Action:Open` | Nuevo |
| Plantilla | `templates/components/Topbar/Notifications.html.twig` (líneas 43-50) | Icono «Ir al enlace» por notificación en la campana | Modificado |
| Plantilla | `templates/notifications/user/list.html.twig` (líneas 46-48) | Acción de fila en «Mis notificaciones» | Modificado |
| Estilos | `assets/styles/components/_topbar-notifications.scss` | `.topbar-notifications__body` pasa de 190px a 160px | Modificado |
| Icono | `assets/icons/solar/link-round-angle-line-duotone.svg` | Importado con `make icon-import` | Nuevo |
| Traducciones | `translations/messages+intl-icu.es.xlf`, `translations/messages+intl-icu.en.xlf` | Clave `Ir al enlace` (EN: «Go to link») | Modificado |
| Tests | Ver sección *Tests* | | |

No cambian el dominio, `NotificationAuthorizer`, `MarkNotificationAsReadService`, `ShowController`, `WidgetController`, los controladores Stimulus ni ninguna plantilla `*.notification.html.twig`.

## Modelo de dominio

Sin cambios. La funcionalidad se apoya en `Notification::markAsRead()` (`src/Notifications/Domain/Model/Notification/Notification.php:156-168`), que es idempotente: si `readAt` ya está informado no publica nada; si no, publica `NotificationRead`. Abrir varias veces una notificación genera un solo evento.

### Reglas del extractor

`NotificationLinkExtractor::extract(string $body, string $host): ?string`

1. Busca el primer `<a>` que tenga un `href` entrecomillado, con comillas dobles o simples (línea 11). El lookbehind `(?<![\w:-])` evita confundir `data-href` o `xlink:href` con `href`. Un `<a>` sin `href` se salta.
2. Decodifica las entidades HTML y recorta espacios (línea 15).
3. Rechaza el valor vacío y cualquiera que contenga espacios, caracteres de control o `\` (línea 17).
4. Si empieza por `/`, lo acepta salvo que sea relativo al protocolo (`//host`) (líneas 21-22).
5. En otro caso exige esquema `http` o `https` y que el host coincida con `$host`, sin distinguir mayúsculas; no compara puerto ni esquema (líneas 25-37). Con `$host` vacío ninguna URL absoluta pasa.

Solo cuenta el **primer** enlace: si no es un destino permitido, el resultado es `null` aunque haya otro válido después.

| Cuerpo (host `app.test`) | Resultado |
|---|---|
| `<a href="/es/imports/users/1">` | `/es/imports/users/1` |
| `<a href="http://APP.TEST:8080/es/x">` | la misma URL |
| `<a href="https://otro.com/x">A</a> <a href="/es/x">B</a>` | `null` |
| `<a href="https://sub.app.test/x">` | `null` (el subdominio es otro host) |
| `//otro.com`, `/\otro.com`, `javascript:…`, `mailto:…`, `#x`, `es/x` | `null` |
| Texto plano `https://app.test/es/x` sin `<a>` | `null` |

### Limitaciones de la expresión regular

No es un analizador de HTML (`ext-dom` no está declarada en `composer.json`; ver `plan.md`). Comprobado ejecutando la clase:

- Un `href` sin comillas no se reconoce: ese `<a>` se salta y cuenta el siguiente.
- El texto `href='…'` escrito dentro de otro atributo se toma como enlace: `<a title="href='/es/x'" href="/es/y">` devuelve `/es/x`. Quedó fuera de la corrección B2 de `review.md`.
- Un `>` dentro de un atributo anterior al `href` hace que ese `<a>` se ignore.
- Un `<a>` dentro de un comentario HTML también cuenta.

En todos los casos el valor capturado pasa por las mismas validaciones de destino interno: el efecto posible es un destino equivocado dentro de la plataforma o la falta del botón.

## Flujo de una operación

### Pintado del botón

```mermaid
sequenceDiagram
    participant T as Plantilla Twig
    participant E as NotificationExtension
    participant X as NotificationLinkExtractor
    T->>E: notification | notification_link
    E->>X: extract(body, host de la petición actual o '')
    X-->>T: destino o null
    Note over T: Si hay destino, enlace a notification_open con _token
```

- `NotificationExtension::link()` (`NotificationExtension.php:30-36`) toma el host de `RequestStack`; sin petición (CLI, worker) usa `''`, de modo que solo se reconocen rutas relativas.
- La plantilla no usa el valor devuelto como `href`: siempre enlaza a `notification_open` con `_token = csrf_token('mark_as_read')`.
- Campana: el icono va entre el enlace de la fila (`notification_show`) y «Marcar como leída». Es navegación normal, sin Stimulus. Lleva el atributo `data-notifications-open`, que hoy no consume ningún script ni test.
- El refresco en vivo (`notifications_widget`) renderiza el mismo componente `Topbar:Notifications` (`templates/notifications/user/widget.html.twig`), así que incluye el icono sin cambios en JavaScript.
- Listado: orden de acciones de fila *Detalles, Ir al enlace, Marcar como leída / no leída, Eliminar*. Aparece en leídas y no leídas. La campana, en cambio, solo muestra las 5 últimas sin leer (`Infrastructure/UI/Web/Component/Topbar/Notifications.php:44-47`).

### Apertura (`GET /{_locale}/notifications/{id}/open`)

La ruta se carga por atributo bajo `%app.admin_prefix%/{_locale}` (`config/routes.yaml`, bloque `notifications-web`).

1. `CsrfProtectedListener` (`src/Shared/Infrastructure/Symfony/Event/CsrfProtectedListener.php:21-31`) valida `_token` antes de entrar en el controlador; si falla, 403.
2. `internalNotificationsEnabled` a `false`: 404 (`OpenController.php:42-44`).
3. `NotificationRepository::find()`; si no existe, 404 (`:48-52`).
4. `denyUnlessCanDoThat(View)` y, solo si `canDoThat(Edit)`, `MarkNotificationAsReadService` (`:54-59`). `UnauthorizedActionException` se traduce a 403 y `NotificationNotFoundException` a 404 (`:60-64`).
5. `extract($notification->body(), $request->getHost())` (`:66`).
6. `null`: redirección a `notification_show`; en otro caso `RedirectResponse` 302 al destino (`:68-72`). No añade mensaje flash.

La notificación se marca como leída **antes** de saber si el destino responde: si la pantalla de destino devuelve 403 o 404, queda leída igualmente.

El destino sale siempre del cuerpo guardado, nunca de la petición.

No hay caso de uso propio: el controlador orquesta authorizer, servicio de lectura y extractor, igual que `ShowController`.

## Autorización y ámbito

| Quién abre | Resultado | Marca como leída |
|---|---|---|
| Destinatario | Redirige al destino | Sí |
| `Admin` / `SuperAdmin` sobre la de otro usuario | Redirige al destino | No |
| Otro usuario sin rol de administración | 403 | No |
| Sin `_token` válido | 403 | No |
| Notificación inexistente | 404 | — |
| Notificaciones internas desactivadas | 404 | — |

- Reglas en `NotificationAuthorizer` (`canView` líneas 19-29: destinatario o administración; `canEdit` líneas 36-41: solo destinatario).
- `#[IsGranted('ROLE_USER')]` y `#[CsrfProtected('mark_as_read')]` (`OpenController.php:26-29`). Se reutiliza el id `mark_as_read` porque el efecto es ese; ya figura en `stateless_token_ids` (`config/packages/csrf.yaml`).
- La autorización del **destino** la aplica su propio controlador.

## Persistencia y migración

Sin cambios de esquema, sin migración y sin backfill.

## Configuración y operación

| Elemento | Efecto en esta funcionalidad |
|---|---|
| `INTERNAL_NOTIFICATIONS_ENABLED` | A `false` no hay campana y `notification_open` responde 404 |
| `LIVE_NOTIFICATIONS_ENABLED`, `LIVE_NOTIFICATIONS_POLLING_SECONDS` | Cada cuánto se repinta la campana tras abrir un destino que no recarga la página |
| `BASE_URL` (`router.default_uri`, `config/packages/framework.yaml:18`) | Host de las URLs generadas con `url()` fuera de una petición web. Si no coincide con el host con el que se navega, esos enlaces absolutos no ofrecen botón |
| `TRUSTED_PROXIES` (`config/packages/framework.yaml:4`) | Determina `Request::getHost()` tras un proxy. Mal configurado, afecta a los enlaces absolutos; los relativos funcionan siempre |
| `ADMIN_PREFIX` | El `href` guardado es literal: cambiar el prefijo no reescribe los cuerpos de notificaciones ya almacenadas |

Sin comandos de consola, colas, tareas programadas ni correos nuevos. Tras actualizar el SCSS hay que compilar con `make develop`.

Avisos de Hydra cuyo cuerpo lleva enlace, todos con `path()`:

| Asunto | Plantilla | Ruta |
|---|---|---|
| Exportación finalizada | `templates/data_exchange/notification/exportation-executed.notification.html.twig:3` | `export_download` |
| Importación de {file} finalizada | `templates/data_exchange/notification/executed.notification.html.twig:3` | `import_view` |
| Nueva novedad: {title} | `templates/changelog/announcements/published.notification.html.twig:2` | `announcements_show` |

El resto de plantillas `*.notification.html.twig` (fallo de exportación, alta de usuario, avisos del almacén y de la copia de seguridad de la biblioteca) no llevan enlace.

**Destinos que son una descarga** (`export_download`, respuesta `attachment`): el navegador descarga el fichero y se queda en la página. La notificación ya está leída en el servidor, pero la campana la muestra hasta el siguiente repintado y la fila del listado hasta recargar. Si la exportación ha caducado o el fichero ya no existe, `DownloadExportationService` lanza `NotExportedException` y la respuesta es 404.

## Cómo extenderlo

**Dar enlace directo a un aviso nuevo.** No hay que tocar `Notifications`:

1. En la plantilla `*.notification.html.twig`, escribir el destino como `<a href="{{ path('...') }}">`, con comillas.
2. Que sea el **primer** `<a href>` del cuerpo.
3. Preferir `path()`. Con `url()` el host debe coincidir con el de navegación.
4. Enlazar a pantallas o descargas, no a acciones con efectos: `notification_open` redirige al `href` tal cual está guardado y no le añade ningún token.

**Usar el enlace desde otro sitio** (p. ej. la herramienta `list_my_notifications` del asistente, hoy fuera de alcance): inyectar `NotificationLinkExtractor` y pasarle el host. Sin petición web, pasar `''` o el host que corresponda.

**Reutilizar `List:Action:Open`.** Solo tiene la prop `path`, reenvía los atributos extra al `<a>` y no añade token: quien lo usa pasa la URL completa y condiciona su aparición.

**Admitir otros destinos** (otros dominios, subdominios): cambiar las reglas del extractor y su `@dataProvider`. Es la única barrera contra una redirección abierta desde cuerpos escritos a mano (`SendNotificationType.php:75`, un `TextareaType` libre que se guarda sin transformar).

## Tests

| Fichero | Cubre |
|---|---|
| `tests/Unit/Notifications/Application/Notification/Link/NotificationLinkExtractorTest.php` | 19 casos de extracción y validación |
| `tests/Unit/Notifications/Infrastructure/Symfony/Twig/NotificationExtensionTest.php` | Host de la petición actual y ausencia de petición (4 tests) |
| `tests/Acceptance/Notifications/notification-open.feature` | 8 escenarios: destino, sin enlace, enlace externo, sin token, otro usuario, administrador, inexistente, ya leída |
| `tests/Acceptance/Notifications/notification-widget.feature` | 3 escenarios nuevos: la campana ofrece el icono solo con enlace interno |
| `tests/Acceptance/Notifications/notification-list.feature` | 1 escenario nuevo: acción en el listado, también en leídas |

Paso Behat nuevo en `NotificationsContext.php:60`: `notification with id … for user … linking to … exists`. Los escenarios de apertura usan `/health-check` como destino porque se queda en la raíz con cualquier `ADMIN_PREFIX`: el `href` guardado es literal, mientras que la ruta esperada de la redirección pasa por `AcceptanceClient::resolvePath()`.

```bash
make test-unit options="--filter NotificationLinkExtractorTest"
make test-unit options="--filter NotificationExtensionTest"
make test-acceptance options="tests/Acceptance/Notifications"
```

Huecos de cobertura: no hay escenario de `notification_open` con las notificaciones internas desactivadas, y el enlace absoluto con el host propio solo se prueba en unitarios.

## Desviaciones y deuda

- El proveedor de datos del test usa la anotación `@dataProvider` y no el atributo `#[DataProvider]`: el proyecto usa PHPUnit 9 (`plan.md`, *Implementación*).
- La expresión regular difiere de la escrita en `plan.md` (*Aplicación → Secuencia*, paso 1): `\bhref` pasó a `(?<![\w:-])href` por el hallazgo B2 de `review.md`. El plan no se ha actualizado en ese punto.
- Revisión posterior: se añadió el escenario del administrador (B1). Sin hallazgos abiertos.
- Limitaciones aceptadas: las de la expresión regular y el repintado diferido con destinos de descarga, descritas arriba.
