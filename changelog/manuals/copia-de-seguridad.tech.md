# Copia de seguridad del sistema — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-11-30 · **Bounded Contexts:** `Library`, `Shared` (`CommandSchedule`, menú)
- **Revisión:** `review.md` (misma carpeta), 0 hallazgos abiertos tras la revisión 3. Este manual describe el código con las correcciones M1, M2, B1 y B2 aplicadas.
- **Guía de operación y recuperación:** `docs/copia-de-seguridad.md`

## Qué hace y por qué

La biblioteca ya tenía copia (`library:backup:run`) y el código está en GitHub, pero la base de datos y los ficheros que viven en disco fuera de la biblioteca no tenían ninguna copia gestionada por la plataforma. Esta funcionalidad añade una pasada diaria que sube a un almacén propio, cifrado: los ficheros nuevos o modificados de las carpetas configuradas, un fichero con los secretos imprescindibles y un volcado de la base de datos. Después purga lo caducado y, si algo falla, avisa a los `SuperAdmin`.

Cada pasada es un agregado `SystemBackup` con su estado, visible en la pantalla «Copias de seguridad» (solo lectura, solo `SuperAdmin`). La recuperación es por consola: un comando descifra y otro repone en disco los ficheros que faltan; el volcado se importa a mano.

Se reutiliza el puerto `MediaStorage` con instancias propias de sus adaptadores (disco, OVH, Google Drive). Las decisiones y su justificación están en la tabla *Decisiones tomadas* de `plan.md`.

## Mapa de piezas

Todas las rutas son relativas a la raíz del proyecto.

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Dominio | `src/Library/Domain/Model/SystemBackup/SystemBackup.php` | Agregado de una pasada (`AggregateRoot`) | Nuevo |
| Dominio | `…/SystemBackup/SystemBackupId.php`, `SystemBackupStatus.php`, `SystemBackupFilter.php`, `SystemBackupRepository.php` | Identificador, estados con `badgeColor()`, filtro y puerto de persistencia | Nuevo |
| Dominio | `…/SystemBackup/SystemBackupStarted.php`, `SystemBackupCompleted.php`, `SystemBackupFailed.php`, `SystemBackupDumpPurged.php`, `SystemBackupPurgeFailed.php` | Eventos de dominio | Nuevo |
| Dominio | `…/SystemBackup/SystemBackupFile.php`, `SystemBackupFileRepository.php` | Entidad plana de un fichero copiado y su puerto | Nuevo |
| Dominio | `…/SystemBackup/BackupSourceFile.php`, `BackupSourceFiles.php`, `DatabaseDumper.php`, `BackupCipher.php`, `BackupSecrets.php`, `SystemBackupException.php` | Value object, puertos y excepción | Nuevo |
| Aplicación | `src/Library/Application/SystemBackup/Run/` | `RunSystemBackupService` (`CommandHandler`), request `TimedCommand` y response | Nuevo |
| Aplicación | `src/Library/Application/SystemBackup/Extract/` | Descarga y descifra | Nuevo |
| Aplicación | `src/Library/Application/SystemBackup/RestoreFiles/` | Repone ficheros en disco | Nuevo |
| Aplicación | `src/Library/Application/SystemBackup/List/` | Listado autorizado | Nuevo |
| Aplicación | `src/Library/Application/SystemBackup/SystemBackupAuthorizer.php`, `SystemBackupPaths.php`, `SystemBackupRetentionPolicy.php` | Autorización, rutas en el almacén y retención | Nuevo |
| Infraestructura | `src/Library/Infrastructure/SystemBackup/FilesystemBackupSourceFiles.php` | Recorre, comprueba y escribe las carpetas de origen | Nuevo |
| Infraestructura | `…/SystemBackup/MysqldumpDatabaseDumper.php`, `SodiumBackupCipher.php`, `EnvironmentBackupSecrets.php` | Volcado, cifrado y secretos | Nuevo |
| Infraestructura | `…/SystemBackup/InMemoryDatabaseDumper.php`, `InMemoryBackupSecrets.php` | Dobles `#[When(env: 'test')]` | Nuevo |
| Infraestructura | `src/Library/Infrastructure/Storage/SystemBackupStorageFactory.php` | Elige el almacén y rechaza ubicaciones que se pisan | Nuevo |
| Infraestructura | `src/Library/Infrastructure/Storage/InMemoryMediaStorage.php` | Gana `failDeletes()` | Modificado |
| Persistencia | `src/Library/Infrastructure/Persistence/Doctrine/Type/SystemBackupIdType.php`, `SystemBackupPathType.php` | Tipos Doctrine | Nuevo |
| Persistencia | `…/Doctrine/Mapping/SystemBackup.SystemBackup.orm.xml`, `SystemBackup.SystemBackupFile.orm.xml` | Mappings | Nuevo |
| Persistencia | `…/Doctrine/Repository/DoctrineSystemBackupRepository.php`, `DoctrineSystemBackupFileRepository.php`, `…/InMemory/Repository/InMemorySystemBackup*Repository.php` | Adaptadores de repositorio | Nuevo |
| Consola | `src/Library/Infrastructure/UI/Console/RunSystemBackupCommand.php`, `ExtractSystemBackupCommand.php`, `RestoreSystemBackupFilesCommand.php` | Comandos | Nuevo |
| Aviso | `src/Library/Infrastructure/Notification/SystemBackupFailedNotifier.php`, `templates/library/system-backup/failed.notification.html.twig` | Notificación interna | Nuevo |
| UI Web | `src/Library/Infrastructure/UI/Web/Admin/SystemBackup/ListController.php`, `src/Library/Infrastructure/Symfony/Form/ListSystemBackupsType.php` | Pantalla y filtro | Nuevo |
| Plantillas | `templates/library/admin/system-backups/list.html.twig`, `_status_badge.html.twig`, `templates/library/translations/systemBackupStatus.html.twig` | Listado, badge y claves del enum | Nuevo |
| Configuración | `src/Library/Infrastructure/Symfony/DependencyInjection/services.yaml` (parámetros en 13-26, servicios desde 146, bloque `when@test`) | Cableado | Modificado |
| Configuración | `config/packages/doctrine.yaml`, `.env`, `composer.json` (`symfony/process`, `ext-sodium`), `composer.lock` | Tipos, variables y dependencias | Modificado |
| Shared | `src/Shared/Application/CommandBus/CommandSchedule.php:62-66` | Tarea diaria | Modificado |
| Shared | `src/Shared/Infrastructure/UI/Web/Navigation/NodeLister.php:239-243` | Entrada de menú | Modificado |
| Traducciones | `translations/systemBackupStatus+intl-icu.{es,en}.xlf`, `translations/messages+intl-icu.{es,en}.xlf`, `templates/library/translations/backup.html.twig` | Textos ES y EN | Nuevo / Modificado |
| Icono | `assets/icons/solar/database-line-duotone.svg` | Icono del menú | Nuevo |
| Migración | `migrations/Version20261130133451.php` | Dos tablas nuevas | Nuevo |

## Modelo de dominio

### `SystemBackup`

Campos: `id`, `status`, `startedAt`, `finishedAt`, `dumpPath`, `dumpSize` (bytes del volcado ya cifrado), `dumpChecksum` (SHA-256 del fichero cifrado), `secretsPath`, `filesCopied`, `filesUnchanged`, `filesRemoved`, `filesFailed`, `error` (máximo 1000 caracteres) y `dumpPurgedAt`. El constructor no publica eventos; el alta es `start()` (`SystemBackup.php:37`).

```mermaid
stateDiagram-v2
    [*] --> Running : start()
    Running --> Completed : complete() sin errores
    Running --> CompletedWithErrors : complete() con filesFailed > 0 o error
    Running --> Failed : fail()
    Completed --> CompletedWithErrors : reportPurgeFailure()
    CompletedWithErrors --> CompletedWithErrors : reportPurgeFailure()
```

| Método | Evento | Payload (además de `systemBackupId`) | Guarda |
|---|---|---|---|
| `start()` (:37) | `SystemBackupStarted` | `startedAt` | — |
| `complete()` (:138) | `SystemBackupCompleted` | estado, ruta, tamaño y checksum del volcado, `secretsPath`, contadores, `error`, `finishedAt` | Solo desde `Running` |
| `fail()` (:170) | `SystemBackupFailed` | `error`, contadores, `finishedAt` | Solo desde `Running` |
| `markDumpPurged()` (:191) | `SystemBackupDumpPurged` | `purgedAt` | Con volcado y no purgado |
| `reportPurgeFailure()` (:207) | `SystemBackupPurgeFailed` | `error`, `alreadyReported` | Solo `Completed` o `CompletedWithErrors` |

Las guardas lanzan `\DomainException`. Purgar no cambia el estado. `applySystemBackupPurgeFailed()` conserva el primer error (`??=`). `hasDump()` es `dumpPath !== null && dumpPurgedAt === null`; `isSuccessful()` es `Completed` o `CompletedWithErrors`.

`dumpSize` y `SystemBackupFile::$size` están declarados `int|string` porque DBAL 3 hidrata `bigint` como cadena; los getters devuelven `int`.

### `SystemBackupFile`

Entidad `#[Exclude]` sin eventos, con clave `path` (relativa a la raíz del proyecto, máximo `MAX_PATH_BYTES = 1024`). `needsCopy()` (`SystemBackupFile.php:52`) es verdadero si cambia el tamaño, cambia el `getTimestamp()` de la fecha de modificación o la fila estaba marcada como eliminada. `refresh()` limpia `removedAt`; `markRemoved()` conserva la primera fecha.

### Retención

`SystemBackupRetentionPolicy::purgeable()` (`SystemBackupRetentionPolicy.php:22-37`) conserva un volcado si cumple alguna condición:

1. `startedAt > now − SYSTEM_BACKUP_RETENTION_DAYS días`;
2. es el primer volcado correcto de su mes natural en UTC y `startedAt > now − SYSTEM_BACKUP_MONTHLY_RETENTION_MONTHS meses`;
3. es el último volcado correcto.

Los límites son estrictos. «Primero del mes» y «último» se calculan sobre las copias con `dumpPath`, estén purgadas o no, para que no cambien al purgar. Los límites usan la aritmética de `\DateTimeImmutable::modify()`.

### Rutas en el almacén

`SystemBackupPaths` es el único constructor de rutas. La fecha va en UTC.

```
<plataforma>/database/AAAA/MM/AAAAMMDD-HHMMSS.sql.gz.enc
<plataforma>/database/AAAA/MM/AAAAMMDD-HHMMSS.secrets.enc
<plataforma>/files/<ruta relativa a la raíz>.enc
```

`assertConfigured()` exige `^[a-z0-9-]+$` (`SystemBackupPaths.php:13-18`).

## Flujo de una operación

### Pasada de copia

```mermaid
sequenceDiagram
    participant C as Cron / consola
    participant S as RunSystemBackupService
    participant F as BackupSourceFiles
    participant K as BackupCipher
    participant A as MediaStorage (copia)
    C->>S: RunSystemBackupRequest
    S->>S: SystemBackup::start()
    S->>S: plataforma válida y cifrado de prueba
    S->>F: files()
    S->>K: encrypt(fichero)
    S->>A: write(files/…)
    S->>F: unreadable(), exists() de las filas
    S->>K: encrypt(secretos)
    S->>A: write(….secrets.enc)
    S->>K: encrypt(volcado gzip)
    S->>A: write(….sql.gz.enc)
    S->>S: complete() o fail()
    S->>A: delete() de lo caducado
```

Origen: `ScheduledCommand::dailyAt('library:run-system-backup', …, '04:30')`, despachado por `app:schedule:run` como `DeferredCommand` en prioridad `LOW`. `DeferredMessageHandler::commandAtExecutionTime()` (`src/Shared/Infrastructure/Messenger/DeferredMessageHandler.php:51-58`) sustituye `now` por la hora real de ejecución, que es la que queda en `startedAt` y en el nombre de los ficheros. También se lanza con `library:system-backup:run`.

`RunSystemBackupService::__invoke()` (`Run/RunSystemBackupService.php:71`):

1. Desactivada (`:82`): devuelve `enabled: false` sin crear nada.
2. Crea y persiste el `SystemBackup`.
3. Comprobaciones previas: `assertConfigured()` y cifrar un temporal vacío. Si fallan, `fail()` y termina sin subir nada.
4. `copyFiles()` (`:154`): recorre `files()` en lotes de `batchSize` (200). `copyBatch()` (`:198`) carga las filas del lote, cuenta como sin cambios las que no `needsCopy`, y cifra, sube y guarda el resto. Una ruta de más de 1024 bytes es un fallo de ese fichero. Con `filesFailed >= maxFailures` (20) abandona la fase. Después, cada carpeta de `unreadable()` suma en `filesFailed` y `failures`. `markRemovedFiles()` (`:249`) solo se ejecuta si el recorrido se completó y no hubo carpetas ilegibles. Una excepción general de la fase se anota como `files: …` sin sumar en `filesFailed`.
5. `copySecrets()` (`:276`): un fallo se anota y deja `secretsPath` a `null`, sin impedir el volcado.
6. `dump()` (`:304`): volcado, cifrado, tamaño y SHA-256, subida. Si falla, `fail()` y no hay purga.
7. `complete()` con el primer fallo de la lista como `error`.
8. `purge()` (`:332`), solo con `retentionDays > 0` (`:121`): borra volcado y secretos de lo que devuelve la política y marca `dumpPurged`; después borra las copias y las filas con `removedAt` anterior a `now − meses`. La primera excepción detiene la purga, recarga la copia y llama a `reportPurgeFailure()`.
9. Los temporales (en `sys_get_temp_dir()`) se borran en `finally`.

Tras cada `UnitOfWorkReleaser::release()` el agregado se recarga con `find()` antes de modificarlo.

### Adaptadores

- **`FilesystemBackupSourceFiles`**: descarta entradas vacías, resuelve cada carpeta contra el proyecto y lanza `SystemBackupException` si sale de él o es la propia raíz (`:132-162`); como la excepción salta dentro de `files()`, la pasada queda `CompletedWithErrors` sin ficheros copiados. Ignora las carpetas inexistentes y las que son enlaces simbólicos (`:35`), no sigue enlaces, y excluye `app.media_dir` solo con `MEDIA_BACKUP_ENABLED=true` (`:167-170`). Una carpeta (raíz o subcarpeta) sin permiso de lectura o de acceso se anota en `unreadable()` (`:39`, `:110-121`). `exists()` es falso fuera del alcance; `write()` rechaza destinos fuera de las carpetas configuradas.
- **`MysqldumpDatabaseDumper`**: solo MySQL/MariaDB. Toma las credenciales de `Connection::getParams()` y las escribe en un `--defaults-extra-file` con permisos `0600`. Lanza `mysqldump` con `--single-transaction --quick --routines --triggers --no-tablespaces --default-character-set=utf8mb4`, sin límite de tiempo, y comprime la salida estándar por flujo a gzip nivel 6 (`:104-123`): no queda SQL sin comprimir en disco.
- **`SodiumBackupCipher`**: `crypto_secretstream_xchacha20poly1305` en bloques de 64 KB, cabecera al inicio y etiqueta `FINAL` en el último bloque. La clave es base64 de 32 bytes. `decrypt()` crea la salida con permisos `0600` antes de escribir (`:68`) y la borra si el descifrado no termina.
- **`EnvironmentBackupSecrets`**: una línea `NOMBRE=valor` por variable de `SYSTEM_BACKUP_SECRETS`, leída de `$_SERVER`/`$_ENV`; si falta alguna, falla entero.
- **`SystemBackupStorageFactory::create()`** (`:32`): lanza `\InvalidArgumentException` si el destino coincide con el almacén de la biblioteca o con su copia, si en `local` se solapa con ellos o con el directorio de fallback, o si está dentro de una carpeta de origen. El servicio es `lazy`: el error aparece en el primer acceso al almacén, así que una pasada mal configurada termina `Failed` con ese mensaje.

### Listado

`GET /{_locale}/admin/system-backups` (`admin_system_backups`, bajo `ADMIN_PREFIX`) → `ListController` (`#[IsGranted('ROLE_SUPER_ADMIN')]`, `FilterTrait`) → `ListSystemBackupsService`, que autoriza con una instancia desechable de `SystemBackup` y `Action::List` → `list.html.twig`. Filtro por `status`; orden por `startedAt` (`default`, descendente) o por `status` (valor del enum y después `startedAt DESC`); 10 filas por página. La pantalla no tiene acciones, detalle ni descarga, y no muestra `filesRemoved`. El error de la copia va en el `title` del badge. Las fechas se pintan en la zona horaria del usuario (`RequestTimezoneSetter`).

### Extracción

`ExtractSystemBackupService` (`Extract/ExtractSystemBackupService.php:28`):

| Modo | Origen | Usa almacén | Usa base de datos |
|---|---|---|---|
| `--input=<fichero>` | Fichero local ya descargado | No | No |
| `--path=<ruta>` | Ruta completa del almacén, con la plataforma | Sí | No |
| sin ninguno | `findLatestSuccessful()->dumpPath()` | Sí | Sí |

`--path` e `--input` son excluyentes y nunca se sobrescribe una salida existente. El modo sin opciones depende de que la política conserve siempre el último volcado correcto.

### Restauración de ficheros

`RestoreSystemBackupFilesService` recorre `findNotRemoved()` por clave, filtra por prefijo en PHP, salta los presentes salvo `--overwrite`, cuenta como `missingInBackup` los que no están en el almacén y, fuera de `--dry-run`, descarga, descifra y escribe. Se detiene al acumular 20 fallos.

## Autorización y ámbito

| Operación | Quién |
|---|---|
| Ver el listado y la entrada de menú | `SuperAdmin` (`SystemBackupAuthorizer::canList`, con `userHasRole`, y `IsGranted` en el controlador) |
| Registrar, editar, eliminar | Nadie (`false`) |
| Ejecutar, extraer, restaurar | Sin `Authorizer`: solo consola y `CommandSchedule` |
| Recibir el aviso | Todos los `SuperAdmin` |

`Admin`, `Owner` y `User` no ven la entrada y reciben 403. Al suplantar una cuenta el rol efectivo cambia, por lo que se pierde el acceso mientras dura. La copia es de toda la plataforma: no hay ámbito por cuenta. La activación se controla con `SYSTEM_BACKUP_ENABLED`; desactivada, la pantalla sigue accesible, muestra un aviso y conserva el historial.

Los comandos usan `UserMother::systemUser()` importado de `tests/`.

Todos los eventos publicados quedan en la auditoría (`RecordEventSubscriber`). Ningún payload lleva claves, contraseñas ni valores de secretos.

## Persistencia y migración

`migrations/Version20261130133451.php` crea las dos tablas, equivalentes a `migration.sql` y a los mappings. No hay cambios en tablas existentes ni backfill. Se aplica con `make migrate`.

| Tabla | Columnas | Índices |
|---|---|---|
| `system_backups` | `id` (`system_backup_id`), `status` (30), `started_at`, `finished_at`, `dump_path` (512), `dump_size` (bigint), `dump_checksum` (64), `secrets_path` (512), `files_copied`, `files_unchanged`, `files_removed`, `files_failed` (por defecto 0), `error` (1000), `dump_purged_at` | PK `id`, `started_at`, `status` |
| `system_backup_files` | `path` (`system_backup_path`, 1024), `size` (bigint), `modified_at`, `backed_up_at`, `removed_at` | PK `path`, `removed_at` |

`system_backup_path` es `VARBINARY(1024)` en MySQL/MariaDB y `BLOB` en SQLite, de modo que dos rutas que solo difieren en mayúsculas o acentos son filas distintas. Las filas de `system_backups` no se purgan nunca.

## Configuración y operación

### Variables de entorno (`.env`, bloque `system backup`)

| Variable | Por defecto | Uso |
|---|---|---|
| `SYSTEM_BACKUP_ENABLED` | `false` | Activa la pasada |
| `SYSTEM_BACKUP_PLATFORM` | vacío | Obligatoria con la copia activada, `[a-z0-9-]` |
| `SYSTEM_BACKUP_STORAGE` | `local` | `local`, `ovh` o `google_drive` |
| `SYSTEM_BACKUP_DIR` | `var/backups/system` | Solo `local` |
| `SYSTEM_BACKUP_OVH_BUCKET` | `OVH_S3_BUCKET` | Bucket |
| `SYSTEM_BACKUP_OVH_PREFIX` | `system-backup` | Prefijo |
| `SYSTEM_BACKUP_GOOGLE_DRIVE_FOLDER_ID` | vacío | Carpeta de Drive |
| `SYSTEM_BACKUP_DIRECTORIES` | `var/uploads,var/assessment-reports,var/storage` | Carpetas de origen |
| `SYSTEM_BACKUP_SECRETS` | `APP_SECRET,SIGNATURE_HMAC_SECRET` | Variables guardadas con cada volcado |
| `SYSTEM_BACKUP_ENCRYPTION_KEY` | vacío | `openssl rand -base64 32`; custodiar fuera del servidor |
| `SYSTEM_BACKUP_RETENTION_DAYS` | `14` | `0` desactiva toda la purga, también la de ficheros eliminados |
| `SYSTEM_BACKUP_MONTHLY_RETENTION_MONTHS` | `3` | Volcados mensuales y copias de ficheros eliminados |
| `SYSTEM_BACKUP_MYSQLDUMP_BINARY` | `mysqldump` | `mariadb-dump` en MariaDB |

Las credenciales de OVH y Google Drive son las de los demás almacenes.

### Comandos

| Comando | Opciones | Código de salida |
|---|---|---|
| `make sf c="library:system-backup:run"` | — | `SUCCESS` si está desactivada o queda `Completed`; `FAILURE` en otro caso |
| `make sf c="library:system-backup:extract --output=var/restore/dump.sql.gz"` | `--path`, `--input`, `--output` (obligatoria) | `FAILURE` ante opciones incompatibles o error |
| `make sf c="library:system-backup:restore-files --dry-run"` | `--dry-run`, `--overwrite`, `--path=<prefijo>` | `FAILURE` solo si hay errores; los `no encontrados en la copia` no cuentan |

El contenedor `php` de desarrollo no instala el cliente de MySQL: una pasada real en local termina `Failed` en el volcado.

### Programación y colas

Producción necesita el cron de `app:schedule:run` y un worker de `async_low` (`infra/supervisor/`). La pasada ocupa ese worker mientras dura. Una tarea `dailyAt` recién registrada se ejecuta por primera vez en su siguiente ocurrencia.

### Aviso

`SystemBackupFailedNotifier` escucha `SystemBackupFailed`, `SystemBackupCompleted` con estado `CompletedWithErrors` y `SystemBackupPurgeFailed` con `alreadyReported = false` (`:46-51`): un aviso por pasada. Envía por el canal interno, a través de `SystemNotifier`, el asunto «La copia de seguridad del sistema ha fallado» con estado, número de ficheros sin copiar, mensaje de error y enlace al listado (que activa «Ir al enlace»). No envía email y no hace nada con `INTERNAL_NOTIFICATIONS_ENABLED=false`.

### Activación en un entorno

1. Aplicar la migración.
2. Instalar `mysqldump` o `mariadb-dump` accesible para el usuario del proyecto, con permiso de lectura de rutinas y triggers.
3. Generar la clave y guardarla fuera del servidor.
4. Configurar plataforma, almacén (en un disco o servicio distinto del de los datos) y carpetas propias del proyecto.
5. `SYSTEM_BACKUP_ENABLED=true`, lanzar una pasada a mano y comprobar que un volcado extraído se importa.

## Cómo extenderlo

- **Otra carpeta de datos**: añadirla a `SYSTEM_BACKUP_DIRECTORIES`. Debe estar dentro del proyecto y no ser un enlace simbólico. `var/sqlite` (importaciones) no está por defecto.
- **Otro secreto**: añadir el nombre de la variable a `SYSTEM_BACKUP_SECRETS`.
- **Otro almacén**: 1) implementar `MediaStorage`; 2) registrar la instancia `library.system_backup_storage.<driver>` y añadirla al registro en `services.yaml`; 3) declarar su ubicación en `$primaryLocations`, `$mediaBackupLocations` y `$systemBackupLocations` de `SystemBackupStorageFactory` para que las comprobaciones de solapamiento la cubran.
- **Otro motor de base de datos**: implementar `DatabaseDumper` y cambiar el cableado (`#[When]`).
- **Otra regla de retención**: solo `SystemBackupRetentionPolicy`; el servicio ejecuta lo que devuelve.
- **Un estado o evento nuevo**: método en el agregado con su `apply…`, caso en `SystemBackupStatus` con color, clave en `templates/library/translations/systemBackupStatus.html.twig`, repasar `isSuccessful()` y el notificador.
- **Otro dato en la pantalla**: columna en `list.html.twig` y `make translation`.

### Trampas conocidas

- **No ejecutar una pasada antes de `restore-files`.** Si en una recuperación corre la copia (cron o a mano) con los ficheros todavía sin reponer, `markRemovedFiles()` los marca como eliminados y `restore-files` deja de verlos, porque solo recorre `findNotRemoved()`. Una base de datos restaurada trae además el registro del programador, por lo que la tarea puede estar vencida y lanzarse en el primer tick del cron. Hay que mantener `SYSTEM_BACKUP_ENABLED=false` hasta terminar la restauración. `docs/copia-de-seguridad.md` no lo advierte. Los ficheros afectados siguen en el almacén durante los meses de retención y se recuperan uno a uno con `extract --path`.
- Lo mismo ocurre en operación normal: un fichero que desaparece del disco solo es recuperable con `restore-files` hasta la pasada que lo detecta.
- Un fichero restaurado recibe la fecha del momento (`copy()`), así que la pasada siguiente lo vuelve a subir.
- Un volcado restaurado incluye la fila de su propia pasada en `Running` y los mensajes pendientes de Messenger. Los volcados cuya ruta no consta en la base de datos restaurada no se purgan solos.
- Cambiar `SYSTEM_BACKUP_PLATFORM` con copias hechas deja los ficheros bajo el identificador antiguo; no se vuelven a subir porque constan como copiados.
- Sin la clave de cifrado las copias son irrecuperables. Rotarla exige conservar la anterior.
- Los documentos de firma guardan rutas absolutas: restaurar en la misma ruta de proyecto.
- `OvhMediaStorage` sube con una sola petición: un volcado cifrado de más de 5 GB falla en OVH.
- No hay bloqueo entre pasadas simultáneas. Una pasada cuyo proceso muere queda `Running` para siempre.
- Un fichero reescrito con el mismo tamaño y fecha no se detecta como cambiado. No hay versiones.
- Un fallo transitorio al abrir una carpeta que sí tiene permisos lo absorbe `CATCH_GET_CHILD` sin anotarse (`review.md`, verificación de B2).

## Tests

### Unitarios (`tests/Unit/Library/`)

| Área | Ficheros | Cubre |
|---|---|---|
| Dominio | `Domain/Model/SystemBackup/SystemBackupTest`, `SystemBackupFileTest`, `SystemBackupRepositoryTest`, `SystemBackupFileRepositoryTest` | Transiciones, eventos, `needsCopy`, consultas |
| Aplicación | `Application/SystemBackup/Run/`, `Extract/`, `RestoreFiles/`, `List/`, `SystemBackupAuthorizerTest`, `SystemBackupPathsTest`, `SystemBackupRetentionPolicyTest` | Pasada completa y sus fallos, extracción, restauración, permisos, rutas, retención |
| Infraestructura | `Infrastructure/SystemBackup/`, `Infrastructure/Storage/SystemBackupStorageFactoryTest`, `InMemoryMediaStorageTest`, `Infrastructure/Notification/SystemBackupFailedNotifierTest`, `Infrastructure/Persistence/` | Cifrado, recorrido de carpetas, secretos, ubicaciones, aviso, repositorios |

Mothers: `SystemBackupMother`, `SystemBackupFileMother`, `SystemBackupAuthorizerMother`. Auxiliares: `RecordingMediaStorage`, `SystemBackupTemporaryDirectory`.

### Aceptación (`tests/Acceptance/Library/`)

`system-backup-run.feature` (pasada, segunda pasada, almacén caído, volcado fallido, purga fallida, retención), `system-backup-restore.feature` (restauración, `--dry-run`, `extract`, `--input`, opciones incompatibles) y `system-backup-list.feature` (listado, filtro, menú, 403). Pasos en `LibraryContext`.

```bash
make test-unit options="--filter SystemBackup"
make test-acceptance options="tests/Acceptance/Library/system-backup-run.feature"
make test-acceptance options="tests/Acceptance/Library/system-backup-restore.feature"
make test-acceptance options="tests/Acceptance/Library/system-backup-list.feature"
```

### Huecos

- `MysqldumpDatabaseDumper` no tiene tests (no hay `mysqldump` en el contenedor y los tests usan el doble). Queda pendiente la prueba manual contra un MySQL real, incluida la importación del volcado.
- Los cuatro tests de permisos de `FilesystemBackupSourceFilesTest` se saltan cuando se ejecutan como root.
- `DoctrineSystemBackupRepository` no tiene test sobre SQLite.

## Desviaciones y deuda

Declaradas en `## Implementación` de `plan.md`:

- `SystemBackupFile::$size` y `SystemBackup::$dumpSize` como `int|string`; contadores del mapping con `default 0`.
- `ExtractSystemBackupRequest` recibe `outputPath` como primer argumento; un `--input` inexistente lanza `SystemBackupException`.
- Clave del asunto del aviso en `templates/library/translations/backup.html.twig`.
- Paso de Behat adicional para descargar el volcado y escenario de purga con antigüedades fijas.
- Deuda: los tres comandos importan `UserMother` de `tests/`; `SystemBackupStorageFactory::normalize()` duplica la de `MediaBackupStorageFactory`.

Posteriores a la implementación (`review.md`), sin reflejar en el cuerpo de `plan.md`:

- `MysqldumpDatabaseDumper` comprime la salida estándar por flujo en lugar de usar `--result-file` (B1).
- El puerto `BackupSourceFiles` tiene `unreadable()` y las carpetas ilegibles cuentan como fallo sin marcar desaparecidos (M1, B2).
- La salida descifrada se crea con permisos `0600` y la guía descifra en `var/restore/` (M2).
