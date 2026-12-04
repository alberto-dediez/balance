# Detalle de una copia de seguridad del sistema — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Revisión:** `review.md` · **Implementado:** 2026-12-04 · **Bounded Context:** `Library` (con un ajuste de plantillas en `Security`)
- **Estado del código documentado:** árbol de trabajo del 2026-12-04, sin commitear, incluidas las correcciones A1, B1 y B2 de la revisión.

## Qué hace y por qué

La pantalla «Copias de seguridad» solo mostraba contadores y, como tooltip del estado, el primer fallo de cada pasada. El resto de fallos, el destino y las purgas solo estaban en el log y en la salida de consola.

Ahora cada fila del listado tiene la acción «Detalles», que abre `admin_system_backups_show`. Para alimentarla, el agregado `SystemBackup` persiste además:

- todos los fallos de la pasada como entidades hijas `SystemBackupFailure` (hasta 100);
- el driver y la ubicación del almacén en el momento de iniciar la copia;
- los contadores de volcados y de copias de ficheros purgados en la pasada.

El mensaje de cada fallo encadena además las excepciones anteriores, de modo que la causa real (por ejemplo, el error HTTP de OVH detrás de `Unable to store media file`) queda guardada. Las justificaciones están en «Decisiones tomadas» de `plan.md`.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Dominio | `src/Library/Domain/Model/SystemBackup/SystemBackup.php` | Destino, purgas, fallos hijos, `recordPurge()`, nuevas firmas de `start`/`complete`/`fail` | modificado |
| Dominio | `src/Library/Domain/Model/SystemBackup/SystemBackupFailure.php` | Entidad hija (posición, origen, mensaje), `PHASES`, `isPhase()` | nuevo |
| Dominio | `src/Library/Domain/Model/SystemBackup/BackupFailure.php` | Value object `subject` + `message` que usa el servicio | nuevo |
| Dominio | `src/Library/Domain/Model/SystemBackup/BackupDestination.php` | Puerto: `driver()`, `location()` | nuevo |
| Dominio | `src/Library/Domain/Model/SystemBackup/SystemBackupPurgeFinished.php` | Evento `systemBackupPurgeFinished` | nuevo |
| Dominio | `src/Library/Domain/Model/SystemBackup/SystemBackupNotFoundException.php` | Copia inexistente | nuevo |
| Dominio | `SystemBackupStarted.php`, `SystemBackupCompleted.php`, `SystemBackupFailed.php` | Destino (`Started`) y `failures` (`Completed`, `Failed`) en el payload | modificado |
| Aplicación | `src/Library/Application/SystemBackup/View/` (`Request`, `Response`, `Service`) | Caso de uso de lectura | nuevo |
| Aplicación | `src/Library/Application/SystemBackup/Run/RunSystemBackupService.php` | Guarda destino, fallos con causa y purgas | modificado |
| Persistencia | `.../Persistence/Doctrine/Mapping/SystemBackup.SystemBackup.orm.xml` | Cuatro campos y `one-to-many failures` | modificado |
| Persistencia | `.../Persistence/Doctrine/Mapping/SystemBackup.SystemBackupFailure.orm.xml` | Tabla `system_backup_failures` | nuevo |
| Persistencia | `migrations/Version20261204092121.php` | Migración | nuevo |
| Infraestructura | `src/Library/Infrastructure/SystemBackup/ConfiguredBackupDestination.php` | Adaptador de `BackupDestination` | nuevo |
| Infraestructura | `src/Library/Infrastructure/UI/Web/Admin/SystemBackup/ShowController.php` | Ruta del detalle | nuevo |
| Infraestructura | `src/Library/Infrastructure/Symfony/DependencyInjection/services.yaml` | Cableado del destino (líneas 228-234 y `when@test` 368-372) | modificado |
| Plantillas | `templates/library/admin/system-backups/show.html.twig` | Pantalla de detalle | nuevo |
| Plantillas | `templates/library/admin/system-backups/list.html.twig` | Columna con la acción «Detalles» | modificado |
| Plantillas | `templates/library/admin/system-backups/_status_badge.html.twig` | Se quita el `title` con el error | modificado |
| Plantillas | `templates/security/admin/events/detail/library.systemBackupCompleted.html.twig`, `library.systemBackupFailed.html.twig` | Resumen legible en «Registro» | nuevo |
| Plantillas | `templates/security/admin/events/detail/default.html.twig` | Los valores iterables se pintan como su número de elementos | modificado |
| Traducciones | `translations/messages+intl-icu.{es,en}.xlf` | Etiquetas y avisos nuevos | modificado |
| Documentación | `docs/copia-de-seguridad.md` | Párrafo sobre el detalle | modificado |

## Modelo de dominio

### `SystemBackup`

Campos nuevos: `storageDriver` y `storageLocation` (nulos en copias antiguas), `dumpsPurged` y `filesPurged` (0 por defecto) y la colección `failures` (`SystemBackup.php:45-49`). `failures()` la devuelve ordenada por posición (`:160-167`).

Límites (`SystemBackup.php:16-24`):

| Constante | Valor | Se aplica a |
|---|---|---|
| `MAX_FAILURES` | 100 | Número de fallos por copia |
| `MAX_ERROR_LENGTH` | 1000 | `error` y mensaje de cada fallo |
| `MAX_SUBJECT_LENGTH` | 1024 | Origen de cada fallo |
| `MAX_STORAGE_DRIVER_LENGTH` | 20 | Driver |
| `MAX_STORAGE_LOCATION_LENGTH` | 512 | Ubicación |

Los recortes se hacen antes de publicar el evento (`:59-64`, `:386-400`), así que el payload y las columnas coinciden. Recortar el destino evita que una configuración muy larga haga fallar el `INSERT` inicial, que está fuera del `try` del servicio (hallazgo B2).

### Invariantes

- `count(failures) <= MAX_FAILURES`. Se aplica al normalizar (`:393`) y al añadir (`:368-370`).
- Las posiciones son 1..N por orden de aparición (`:372-377`).
- `complete()`: el estado es `CompletedWithErrors` si `filesFailed > 0` o hay algún fallo; `error` es `"origen: mensaje"` del primero (`:205-209`).
- `fail()`: `error` es el mensaje de la excepción (sin prefijo de origen) y `failures` lleva todos los de la pasada (`:227-248`).
- `reportPurgeFailure()` solo desde `Completed`/`CompletedWithErrors`. Añade una hija `purge` si cabe y conserva el primer `error` (`:266-277`, `:337-342`).
- `recordPurge()` lanza `\DomainException` si la copia está `Running` o algún contador es negativo; sustituye los valores (`:279-294`, `:344-348`).

### Origen de un fallo

`SystemBackupFailure::PHASES` (`SystemBackupFailure.php:12`) decide si el origen es una fase, que la plantilla traduce, o una ruta, que se muestra tal cual.

| `subject` | En pantalla | Se registra cuando |
|---|---|---|
| `configuration` | Configuración | Plataforma o clave de cifrado no válidas (`RunSystemBackupService.php:100-105`) |
| `database` | Base de datos | Falla el volcado, su cifrado o su subida (`:110-114`) |
| `secrets` | Secretos | Fallan los secretos (`:328-332`) |
| `purge` | Purga | Falla la purga final (`:407-413`) |
| `files` | Ficheros | Fallo general de la fase de ficheros (`:202-204`) |
| ruta | `<code>ruta</code>` | Fichero o carpeta ilegible (`:192-197`, `:244-246`) o purga de un excluido (`:304-307`) |

Solo los fallos de fichero y de carpeta incrementan `filesFailed`. Los de `secrets`, `purge`, `files` y la purga de excluidos no.

### Eventos

| Evento | Cambio en el payload | Eventos antiguos |
|---|---|---|
| `systemBackupStarted` | `storageDriver`, `storageLocation` | `?? null` |
| `systemBackupCompleted` | `failures: list<{subject, message}>` | `?? []` |
| `systemBackupFailed` | `failures` | `?? []` |
| `systemBackupPurgeFinished` (nuevo) | `systemBackupId`, `dumpsPurged`, `filesPurged` | `?? 0` |

Los constructores de `Started`, `Completed` y `Failed` exigen los parámetros nuevos (sin valor por defecto).

## Flujo de una operación

### Ejecutar una pasada

```mermaid
sequenceDiagram
    participant S as RunSystemBackupService
    participant D as BackupDestination
    participant B as SystemBackup
    S->>D: driver(), location()
    S->>B: start(id, now, driver, ubicación)
    S->>S: ficheros, secretos, volcado (acumula BackupFailure)
    alt configuración o volcado fallan
        S->>B: fail(error, failures, contadores)
    else
        S->>B: complete(..., failures)
        S->>S: purge() si retentionDays > 0
        S->>B: reportPurgeFailure() si la purga lanza
    end
    S->>B: recordPurge() si dumpsPurged + filesPurged > 0
```

- `recordFailure()` (`RunSystemBackupService.php:471-479`) añade un `BackupFailure` con `describe($exception)` y escribe la excepción completa en el log.
- `describe()` (`:481-501`) recorre hasta 5 niveles de `getPrevious()`, colapsa los espacios en blanco, descarta vacíos y repetidos consecutivos y une con ` ← `. Si no queda ningún mensaje, usa el nombre corto de la clase. No incluye trazas.
- `recordPurge()` (`:442-451`) se llama tanto en la rama de éxito (`:135`) como en `fail()` (`:432`), porque los excluidos se purgan durante la fase de ficheros.
- La consola sigue recibiendo `list<string>` con formato `origen: mensaje` (`:552`), así que `RunSystemBackupCommand` no cambió.
- Cada escritura sobre la copia la recarga antes con `load($id)`, porque `UnitOfWorkReleaser::release()` desconecta las instancias anteriores.

### Ver el detalle

1. `GET /admin/system-backups/{systemBackupId}` (con el prefijo de administración y el idioma que añade la importación de rutas) → `ShowController` (`ShowController.php:18-35`), `#[IsGranted('ROLE_SUPER_ADMIN')]`.
2. `ViewSystemBackupService` (`ViewSystemBackupService.php:17-28`) busca la copia; si no existe lanza `SystemBackupNotFoundException`; después autoriza con `Action::View`.
3. El controlador traduce `SystemBackupNotFoundException` a 404 y `UnauthorizedActionException` a 403. Un id mal formado no se valida: no se encuentra y da 404.
4. `show.html.twig` pinta:
   - aviso «La copia está en curso» si el estado es `Running` (`:15-17`);
   - tarjeta con las columnas «Ejecución» y «Contenido» (`:19-82`);
   - tarjeta «Errores» solo si hay fallos hijos o `error` (`:84-121`). Con fallos, tabla `#`/«Origen»/«Mensaje» y aviso si hay `MAX_FAILURES` o más (`:113-115`); sin fallos pero con `error` (copia anterior a este cambio), el `error` en un aviso (`:116-118`).

Las fechas se pintan en la zona horaria de la petición (`src/Shared/Infrastructure/Timezone/RequestTimezoneSetter.php`).

La entrada de menú «Copias de seguridad» queda activa en el detalle sin cambios en `NodeLister`, porque la ruta empieza por el destino de la entrada seguido de `/`.

### Registro de eventos

`SystemBackupCompleted` y `SystemBackupFailed` llevan ahora un array en el payload, y la plantilla por defecto del Registro concatenaba cada valor como cadena. Se resolvió con dos plantillas propias y haciendo que `default.html.twig` pinte `v | length` para cualquier iterable.

**Regla para eventos nuevos:** si el payload lleva arrays, crear `templates/security/admin/events/detail/<contexto>.<evento>.html.twig`; la plantilla por defecto solo enseña el número de elementos.

## Autorización y ámbito

| Quién | Listado y detalle | Resumen en «Registro» |
|---|---|---|
| `SuperAdmin` | Sí | Sí |
| `Admin` | No (403) | Sí (`admin_events` exige `ROLE_ADMIN`) |
| `Owner` / `User` | No | No |

- Doble control en el detalle: `#[IsGranted('ROLE_SUPER_ADMIN')]` y `SystemBackupAuthorizer::canView` (`SystemBackupAuthorizer.php:19-22`), que usa `userHasRole()` y por tanto el rol efectivo: al suplantar una cuenta se pierde el acceso.
- La acción de fila se muestra solo con `is_authorized('view')` (`list.html.twig`).
- **Atención:** el mensaje de error no queda limitado a `SuperAdmin`. La plantilla `library.systemBackupFailed.html.twig` muestra `error`, y `default.html.twig` muestra el de `systemBackupPurgeFailed`, a cualquier `Admin` que abra el Registro. Con la causa encadenada ese texto puede incluir URL del almacén (bucket, clave, `uploadId`). Los `Admin` ya veían `error` antes; lo nuevo es la causa. El apartado «Riesgos» de `plan.md` afirma que solo lo ve `SuperAdmin`.

## Persistencia y migración

Migración: `migrations/Version20261204092121.php` (creada; hay que aplicarla con `make migrate` en cada entorno antes de usar el código nuevo).

| Tabla | Cambio |
|---|---|
| `system_backups` | `storage_driver VARCHAR(20) NULL`, `storage_location VARCHAR(512) NULL`, `dumps_purged INT NOT NULL DEFAULT 0`, `files_purged INT NOT NULL DEFAULT 0` |
| `system_backup_failures` (nueva) | `id`, `system_backup_id VARCHAR(36)` (FK `ON DELETE CASCADE`), `position`, `subject VARCHAR(1024)`, `message VARCHAR(1000)`; índice `IDX_system_backup_failures_backup (system_backup_id, position)` |

- La relación es `one-to-many` con `cascade-persist`, `cascade-remove`, `orphan-removal`, `order-by position` y `fetch="EXTRA_LAZY"`. Los repositorios no cambiaron.
- Sin backfill. Una copia anterior queda con destino nulo, purgas a 0 (aunque hubiera purgado) y sin fallos hijos.
- `recorded_events.payload` es `LONGTEXT`, suficiente para el peor caso de 100 fallos.

## Configuración y operación

No hay variables de entorno nuevas. `ConfiguredBackupDestination` recibe `app.system_backup_storage` y el mismo mapa de ubicaciones que `SystemBackupStorageFactory` (`services.yaml:228-234`):

| Driver | Ubicación guardada |
|---|---|
| `local` | `SYSTEM_BACKUP_DIR` (por defecto `var/backups/system`, ruta absoluta) |
| `ovh` | `bucket/prefijo`, o solo `bucket` sin prefijo |
| `google_drive` | Identificador de la carpeta |

El mapa está duplicado en `services.yaml`: si se cambia el de la factoría hay que cambiar también este. `location()` recorta espacios y la barra final (`ConfiguredBackupDestination.php:19-22`).

La pasada sigue programada a diario a las 04:30 UTC (`library:run-system-backup`, `CommandSchedule`) y se lanza a mano con `make sf c="library:system-backup:run"`. El aviso a los `SuperAdmin` (`SystemBackupFailedNotifier`) no cambió: usa `error`, que ahora incluye la causa, y sigue enlazando al listado, no al detalle.

## Cómo extenderlo

**Añadir una fase de fallo nueva**

1. Llamar a `recordFailure('<fase>', $exception)` en `RunSystemBackupService`.
2. Añadir la clave a `SystemBackupFailure::PHASES`.
3. Añadir su etiqueta a `phase_labels` en `show.html.twig:11`. Si falta, la plantilla falla al buscar la clave.
4. `make translation` y traducir.

**Añadir un driver de almacenamiento**

1. Añadirlo al registro y a los mapas de `SystemBackupStorageFactory` y `ConfiguredBackupDestination` en `services.yaml`.
2. Añadir su etiqueta a `storage_labels` en `show.html.twig:10` (si falta, se muestra la clave). Comprobar que no supera 20 caracteres.

**Mostrar un dato nuevo de la pasada**

1. Añadirlo al evento correspondiente (con `?? valor` en `rebuildFromPayload`) y al `apply*`.
2. Mapearlo y escribir la migración.
3. Pintarlo en `show.html.twig`.

**Trampas conocidas**

- Las hijas se crean en los `apply*`; hay que operar sobre la instancia recargada tras cada `release()`.
- El fallo que provoca `fail()` ya está en la lista (`recordFailure` se llama antes): no añadirlo otra vez.

## Tests

| Fichero | Qué cubre |
|---|---|
| `tests/Unit/Library/Domain/Model/SystemBackup/SystemBackupTest.php` | Destino y recortes, posiciones, tope de 100, fallo de purga, `recordPurge` |
| `.../SystemBackupFailureTest.php`, `.../BackupFailureTest.php` | `isPhase()` y `__toString()` |
| `.../SystemBackupRepositoryTest.php` | `testPersistsTheFailures` (solo InMemory) |
| `tests/Unit/Library/Application/SystemBackup/Run/RunSystemBackupServiceTest.php` | Destino, fallos, contadores de purga, encadenado de causas |
| `tests/Unit/Library/Application/SystemBackup/View/ViewSystemBackupServiceTest.php` | Autorización y no encontrada |
| `tests/Unit/Library/Infrastructure/SystemBackup/ConfiguredBackupDestinationTest.php` | Ubicación por driver |
| `tests/Acceptance/Library/system-backup-show.feature` | Detalle con errores, copia antigua, sin errores, pasada real, en curso, 100 fallos, 403 y 404 |
| `tests/Acceptance/Library/system-backup-list.feature` | Enlace «Detalles» de una fila concreta |
| `tests/Acceptance/Library/system-backup-run.feature` | Resumen en «Registro» de una copia completada y de una fallida |

```bash
make test-unit options="--filter SystemBackup"
make test-unit options="--filter ConfiguredBackupDestinationTest"
make test-unit options="--filter BackupFailureTest"
make test-acceptance options="tests/Acceptance/Library/system-backup-show.feature"
make test-acceptance options="tests/Acceptance/Library/system-backup-run.feature"
```

En Behat, los escenarios del Registro visitan una página antes de ejecutar el comando porque los suscriptores se registran en la primera petición.

**Hueco:** ningún test ejercita la persistencia Doctrine de las hijas (hallazgo B3, aplazado).

## Desviaciones y deuda

Declarado en `## Implementación` de `plan.md`:

- La purga fallida llama a `reportPurgeFailure(self::describe($exception))`, para que también lleve la causa.
- `SystemBackupMother` admite un id opcional.
- `testPersistsTheFailures` solo corre contra el repositorio InMemory.
- El escenario Behat de la pasada real usa un fallo de purga.
- `RunSystemBackupService::load()` lanza `SystemBackupException` en lugar de `SystemBackupNotFoundException`.

Abierto en `review.md`:

- **B3 (bajo, aplazado):** verificar a mano en MySQL la primera pasada real con un fallo forzado, comprobando las posiciones de la tabla de errores.

Observado al documentar y no recogido en `plan.md` ni en `review.md`:

- **«Secretos: No copiados» en toda copia `Failed`.** `fail()` no recibe `secretsPath` (`SystemBackup.php:227-248`), aunque los secretos se suben antes del volcado (`RunSystemBackupService.php:107-114`). Si falla el volcado, el fichero de secretos queda en el almacén y el detalle dice que no se copió; solo un fallo `secrets` en la tabla de errores indica que de verdad no se copió. Ese fichero tampoco entra en la purga, que parte de las copias con volcado.
- **Eventos anteriores en «Registro».** Los `systemBackupCompleted`/`systemBackupFailed` grabados antes de este cambio no tienen `failures`, así que su resumen dice «0 errores registrados» aunque la copia tuviera errores.
- **Mensaje visible para `Admin`:** ver «Autorización y ámbito».
