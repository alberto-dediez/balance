# Excluir carpetas de la copia de seguridad del sistema — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-02 · **Bounded Contexts:** `Library`

## Qué hace y por qué

La copia de seguridad del sistema sube cifrados los ficheros de `SYSTEM_BACKUP_DIRECTORIES`. Algunos proyectos guardan ahí datos temporales o regenerables (por ejemplo bajo `var/uploads`). Sustituir `var/uploads` por una lista de subcarpetas obliga a acordarse de añadir cada carpeta nueva; en su lugar se añade `SYSTEM_BACKUP_EXCLUDED_DIRECTORIES`, una lista (csv, vacía por defecto) de carpetas que se saltan dentro de las de origen. Lo nuevo se sigue copiando por defecto.

Las exclusiones configuradas se suman a la que ya existía para la biblioteca (`mediaDir` cuando `MEDIA_BACKUP_ENABLED=true`). Las decisiones (rechazar exclusiones que cubren una carpeta de origen, purga inmediata, saltar en la restauración) están en la tabla «Decisiones tomadas» de `plan.md`.

Efectos observables:

- El recorrido no entra en las carpetas excluidas.
- Los ficheros excluidos que ya estaban en el almacén se borran del almacén y de `system_backup_files` en la primera pasada con la exclusión (con `SYSTEM_BACKUP_RETENTION_DAYS=0` solo se marcan como eliminados).
- `library:system-backup:restore-files` no los repone y los cuenta aparte.
- Cambio colateral: un fichero de la biblioteca que sale del alcance al activar `MEDIA_BACKUP_ENABLED` también se purga en la misma pasada (antes esperaba `SYSTEM_BACKUP_MONTHLY_RETENTION_MONTHS`), porque usa el mismo camino.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Dominio | `src/Library/Domain/Model/SystemBackup/BackupSourceFiles.php:21` | Puerto: `isExcluded(string $path): bool` | modificado |
| Aplicación | `src/Library/Application/SystemBackup/Run/RunSystemBackupService.php` | Purga inmediata de excluidos (`markRemovedFiles()`, `purgeExcluded()`) | modificado |
| Aplicación | `src/Library/Application/SystemBackup/RestoreFiles/RestoreSystemBackupFilesService.php` | Salta rutas excluidas y las cuenta | modificado |
| Aplicación | `src/Library/Application/SystemBackup/RestoreFiles/RestoreSystemBackupFilesResponse.php` | Contador `excluded` | modificado |
| Infraestructura | `src/Library/Infrastructure/SystemBackup/FilesystemBackupSourceFiles.php` | Resolución y validación de exclusiones, poda del recorrido, `isExcluded()`, `write()` | modificado |
| Infraestructura | `src/Library/Infrastructure/UI/Console/RestoreSystemBackupFilesCommand.php:64` | Fila «excluidos de la copia» | modificado |
| Infraestructura | `src/Library/Infrastructure/Storage/InMemoryMediaStorage.php:41` | `allowDeletes()` (doble de test) | modificado |
| Configuración | `src/Library/Infrastructure/Symfony/DependencyInjection/services.yaml:23,218,352` | Parámetro, argumento y valor de test | modificado |
| Configuración | `.env` (bloque `system backup`) | `SYSTEM_BACKUP_EXCLUDED_DIRECTORIES=` | modificado |
| Docs | `docs/copia-de-seguridad.md` | Variable, advertencias y tabla de `restore-files` | modificado |

No hay ficheros nuevos, ni cambios de esquema ni migración. `SystemBackupStorageFactory` no se toca: sigue rechazando un destino local dentro de una carpeta de origen aunque esté excluido.

## Modelo de dominio

Sin cambios en `SystemBackup` ni `SystemBackupFile`. El único cambio de dominio es el puerto `BackupSourceFiles::isExcluded()`: `true` si la ruta (relativa a la raíz del proyecto) está dentro de una carpeta de origen **y** de una excluida; lanza `SystemBackupException` si la configuración es inválida. Es necesario porque `exists()` devuelve `false` tanto para un fichero borrado del disco como para uno excluido, y el servicio debe distinguirlos.

## Flujo de una operación

### Pasada de copia (`library:system-backup:run`)

1. `FilesystemBackupSourceFiles::files()` (`:40`) calcula `excludedDirectories()` y recorre cada origen con un `RecursiveCallbackFilterIterator` cuyo filtro `skipDirectory()` (`:129`) devuelve `false` para los directorios excluidos: no se descienden y no se informan como ilegibles aunque no tengan permisos. Como red de seguridad, cada fichero se vuelve a comprobar con `isInsideAny($absolutePath, $this->excluded)` (`:73`).
2. `RunSystemBackupService::copyFiles()` (`:157`) captura cualquier excepción del recorrido como fallo `files`. Con una configuración inválida (ver más abajo), la copia queda `CompletedWithErrors`, se notifica a los `SuperAdmin`, se sigue haciendo el volcado y no se marca ni purga ningún fichero (`markRemovedFiles()` solo corre si la fase terminó sin carpetas ilegibles, `:191`).
3. `markRemovedFiles()` (`:252`) recorre `findNotRemoved()` por lotes. Para cada fila cuyo fichero ya no está en el alcance (`exists() === false`):
   - Si `retentionDays > 0` e `isExcluded()` (`:270`): `purgeExcluded()` (`:289`) borra el `.enc` del almacén (`backup->delete(paths->file(...))`), luego la fila (`files->remove`) y suma `filesPurged`. Mismo orden que la purga normal.
   - Si no: `markRemoved($now)`, `filesRemoved++` como antes (fichero borrado, o exclusión con retención 0).
4. Tope de fallos: el primer fallo de `purgeExcluded()` activa `excludedPurgeFailed` (`:296`, reiniciado en `__invoke`, `:81`) y el resto de filas excluidas de esa pasada se saltan sin marcar ni borrar (`:271-273`). Se registra un único `recordFailure(<ruta>, ...)`, la copia queda `CompletedWithErrors` y la pasada siguiente reintenta todas. No suma a `filesFailed`. Este tope proviene de la review (M1) y es más estricto que la decisión «fila a fila» del plan.
5. El borrado de un objeto inexistente no lanza en los adaptadores (`Local` comprueba `is_file`, `GoogleDrive` no encuentra el id, `Ovh` es idempotente, `InMemory` hace `unset`, `Fallback` delega), por eso `purgeExcluded()` no comprueba `exists()` antes.
6. Las filas ya marcadas como eliminadas antes de configurar la exclusión no se tocan: siguen la regla normal de los 3 meses.

### Validación de la configuración (`FilesystemBackupSourceFiles`)

- `resolveDirectory()` (`:215`) normaliza (relativa a la raíz o absoluta), ignora entradas vacías y lanza `SystemBackupException` si queda fuera del proyecto o es la raíz. Lo comparten las carpetas de origen y las excluidas.
- `excludedDirectories()` (`:187`) parte de `[mediaDir]` si `mediaBackupEnabled`, añade las configuradas y lanza `The system backup excluded directory "%s" covers the whole source directory "%s"` si una exclusión es igual a una carpeta de origen o la contiene (`:203-207`).
- Una exclusión que no está dentro de ningún origen se acepta y no tiene efecto (`isExcluded()` exige estar dentro de un origen, `:106`).
- Los prefijos de texto no cuentan: `isInside()` (`:257`) compara con `/` final, así que `var/uploads/tmp` no excluye `var/uploads/tmpfile`.
- Las dos listas se memorizan en `resolvedDirectories` / `resolvedExcludedDirectories` solo tras resolverse sin excepción (review B1): una configuración inválida lanza en cada llamada.
- `isInScope()` (`:148`) = dentro de un origen y fuera de las excluidas; lo usan `exists()` y `write()`. `write()` lanza `SystemBackupException` sobre una ruta excluida (`:114-116`).

### Restauración (`library:system-backup:restore-files`)

`RestoreSystemBackupFilesService` (`:63`), dentro del `try` y tras el filtro `pathPrefix`, pregunta `isExcluded($path)`: si es `true` suma a `excluded` y salta (también con `--overwrite`). Va dentro del `try` para que una configuración inválida cuente como fallo de la fila. El comando muestra la fila `excluidos de la copia` (`RestoreSystemBackupFilesCommand.php:64`).

## Autorización y ámbito

No hay Authorizer: son comandos de consola y tareas programadas. La pantalla «Copias de seguridad» (solo `SuperAdmin`) no cambia y no muestra las exclusiones.

## Persistencia y migración

Ninguna. Se reutilizan `system_backups` y `system_backup_files`; las filas excluidas se eliminan con `SystemBackupFileRepository::remove()`.

## Configuración y operación

| Variable | Valor | Efecto |
|---|---|---|
| `SYSTEM_BACKUP_EXCLUDED_DIRECTORIES` | csv, vacía por defecto | Carpetas saltadas dentro de `SYSTEM_BACKUP_DIRECTORIES`. Parámetro `app.system_backup_excluded_directories` (`%env(csv:...)%`) inyectado como `$excludedDirectories` en `FilesystemBackupSourceFiles`. |

- Cambiar la variable requiere reiniciar o `make cc` si la caché de contenedor la compila; en producción se define en `.env.local`.
- Advertencia operativa: una exclusión demasiado amplia (p. ej. una subcarpeta con datos reales) borra esas copias del almacén en la pasada siguiente, sin los 3 meses de margen. Quitar la exclusión hace que los ficheros se vuelvan a subir.
- Con `SYSTEM_BACKUP_RETENTION_DAYS=0` (purga desactivada) los excluidos solo se marcan como eliminados.
- En `when@test` la exclusión es `%app.uploads_dir%/system-backup-excluded` (`services.yaml:352`).
- Comandos: `make sf c="library:system-backup:run"` y `make sf c="library:system-backup:restore-files --dry-run"`.

## Cómo extenderlo

- Solo existen exclusiones por carpeta. Para patrones glob o por extensión habría que cambiar `excludedDirectories()` y `isInsideAny()`, y mantener la coherencia entre `files()`, `exists()`, `isExcluded()` y `write()`, que deben compartir la misma noción de «alcance».
- Cualquier adaptador nuevo de `BackupSourceFiles` debe implementar `isExcluded()` con la misma semántica (`exists() === false` y `isExcluded() === true` para un excluido).
- Trampa: si se hace público un doble de `BackupSourceFiles` en tests, debe delegar `isExcluded()` (como la clase anónima de `sourceFilesWith()` en `RunSystemBackupServiceTest`).

## Tests

Unitarios (`make test-unit options="--filter SystemBackup"`):

- `tests/Unit/Library/Infrastructure/SystemBackup/FilesystemBackupSourceFilesTest.php`: `testSkipsTheExcludedDirectories`, `testExcludedDirectoriesAddToTheLibraryExclusion`, `testAcceptsAbsoluteExcludedDirectoriesInsideTheProject`, `testIgnoresExcludedDirectoriesOutsideEverySource`, `testRejectsExcludedDirectoriesOutsideTheProject`, `testRejectsAnExcludedDirectoryEqualToASource`, `testRejectsAnExcludedDirectoryContainingASource`, `testAnInvalidConfigurationFailsOnEveryCall`, `testIsExcluded`, `testExistsIsFalseForExcludedFiles`, `testWriteIntoAnExcludedDirectoryIsRejected`, `testDoesNotReportAnUnreadableExcludedDirectory`.
- `tests/Unit/Library/Application/SystemBackup/Run/RunSystemBackupServiceTest.php`: `testLibraryFilesThatLeaveTheScopeArePurgedAtOnce` (sustituye al antiguo `testFileThatLeavesTheScopeIsMarkedAsRemoved`), `testExcludedFileIsPurgedAtOnce`, `testExcludedFileIsOnlyMarkedAsRemovedWithoutRetention`, `testExcludedFileDeletionFailureKeepsTheRow` (dos excluidos, un único fallo, reintento con `allowDeletes()`), `testInvalidExclusionCompletesWithErrorsWithoutTouchingFiles`.
- `tests/Unit/Library/Application/SystemBackup/RestoreFiles/RestoreSystemBackupFilesServiceTest.php`: `testSkipsTheExcludedFiles`.

Aceptación (`make test-acceptance options="tests/Acceptance/Library/system-backup-run.feature"`): escenario «The system backup skips the excluded directories» con el paso nuevo `the system backup storage does not contain file :path` (`LibraryContext.php`). La purga inmediata y la restauración de excluidos solo están cubiertas en unitarios, porque en Behat no se puede cambiar la exclusión entre dos pasadas.

Hueco: `testDoesNotReportAnUnreadableExcludedDirectory` se salta cuando los tests corren como root (5 saltados en la validación), así que la poda de directorios ilegibles excluidos no se ejercita en el contenedor.

## Desviaciones y deuda

- Los ficheros de prueba de `var/uploads/tmp/**` se crean con un helper privado solo en los tests nuevos, no en `setUp` (alternativa preferida del plan). `purgeExcluded()` no comprueba `exists()` antes de `delete()`. Ver `## Implementación` en `plan.md`.
- Contradice el plan: el tope de fallos de la purga de excluidos (primer fallo corta, `review.md` M1), frente a la decisión «fila a fila» del plan; pendiente de reflejarse en una iteración del plan.
- `review.md`: 3 hallazgos (M1, B1, B2), todos corregidos; ninguno abierto.
