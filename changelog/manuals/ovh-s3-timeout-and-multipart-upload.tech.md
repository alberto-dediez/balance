# Subidas a OVH sin cortes por tiempo y por partes para los ficheros grandes — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-02 · **Bounded Contexts:** `Shared` (cliente S3 de OVH), `Library` (`OvhMediaStorage`)

## Qué hace y por qué

La copia de seguridad del sistema fallaba al subir a OVH un fichero de unos 900 MB con `Idle timeout reached`. Había dos causas: el cliente S3 no tenía cliente HTTP propio, así que su límite de tiempo era el `default_socket_timeout` de cada proceso PHP, y todo fichero se enviaba con un único `PutObject`.

La solución tiene dos partes:

1. `OvhS3ClientFactory` construye su propio cliente HTTP con un tiempo configurable (`OVH_S3_TIMEOUT`, **600 s** por defecto) y conserva los reintentos que async-aws aplicaba por su cuenta.
2. `OvhMediaStorage::write()` sube por partes (multipart upload de S3) los ficheros de **más de 100 MiB**, en trozos de **64 MiB**.

No cambian el puerto `MediaStorage`, el esquema de base de datos ni ninguna pantalla.

El valor por defecto del tiempo (600 s, no 300 s), su significado y la forma de cerrar la subida por partes difieren de `plan.md`: se corrigieron tras la revisión (`review.md`, M1 y A1). Este manual describe el código.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/Shared/Infrastructure/Storage/Ovh/OvhS3ClientFactory.php` | Tiempo propio, validación y cliente HTTP con reintentos | modificado |
| `src/Shared/Infrastructure/Symfony/DependencyInjection/services.yaml` | Parámetro `ovh.s3.timeout` (`:24`) y argumento `$timeout` (`:168`) | modificado |
| `.env` | `OVH_S3_TIMEOUT=600` (`:178-179`) | modificado |
| `src/Library/Infrastructure/Storage/OvhMediaStorage.php` | Elección entre `PutObject` y subida por partes | modificado |
| `docs/copia-de-seguridad.md` | Subida por partes, subidas incompletas y `OVH_S3_TIMEOUT` (`:43-44`) | modificado |
| `tests/Unit/Shared/Infrastructure/Storage/Ovh/OvhS3ClientFactoryTest.php` | Timeout no válido y envoltorio de reintentos | modificado |
| `tests/Unit/Library/Infrastructure/Storage/OvhMediaStorageTest.php` | Subida por partes, fallos y aborto | modificado |

## A quién afecta

`OvhMediaStorage` está registrado tres veces en `src/Library/Infrastructure/Symfony/DependencyInjection/services.yaml`, con distinto bucket y prefijo, y las tres instancias comparten el servicio `AsyncAws\S3\S3Client`:

| Servicio | Uso | Quién escribe |
|---|---|---|
| `OvhMediaStorage` | Biblioteca (`MEDIA_STORAGE=ovh`) | `UploadMediaService` (`store()`), `SyncMediaStorageService` y `library:storage:migrate` (vía `MediaStorageFileCopier`) |
| `library.media_storage.backup_ovh` | Copia de la biblioteca (`MEDIA_BACKUP_STORAGE=ovh`) | `RunMediaBackupService` (vía `MediaStorageFileCopier`) |
| `library.system_backup_storage.ovh` | Copia del sistema (`SYSTEM_BACKUP_STORAGE=ovh`) | `RunSystemBackupService`: ficheros, secretos y volcado |

El tiempo afecta a **todas** las operaciones contra OVH (`read`, `delete`, `exists` y escrituras). La subida por partes solo a `write()` y, por tanto, a `store()`, que delega en él (`OvhMediaStorage.php:32-39`).

`OvhMediaStorage` solo existe en `dev` y `prod` (`#[When]`, `OvhMediaStorage.php:17-18`). `GoogleDriveMediaStorage` y `LocalMediaStorage` no cambian.

## Cliente S3

`OvhS3ClientFactory` (`src/Shared/Infrastructure/Storage/Ovh/OvhS3ClientFactory.php`):

- `int $timeout = 600` es el último argumento del constructor (`:22`).
- `create()` valida las cuatro variables de OVH (`:27-29`) y después el tiempo: un valor menor que 1 lanza `\InvalidArgumentException('OVH_S3_TIMEOUT must be at least 1 second')` (`:31-33`). El servicio `S3Client` es `lazy`, así que el error aparece en la primera operación contra OVH, no al arrancar.
- `httpClient()` (`:48-59`) devuelve el cliente inyectado si lo hay (los tests); si no, `RetryableHttpClient(HttpClient::create(['timeout' => …]), AwsRetryStrategy, 3)`.

El envoltorio es obligatorio: async-aws solo lo añade cuando **no** recibe un cliente (`vendor/async-aws/core/src/AbstractApi.php`). Con la lista de códigos de `AwsRetryStrategy`, se reintentan hasta 3 veces los errores de transporte (incluido el corte por tiempo), los 423, 425, 429, 500, 502, 503, 504, 507 y 510, y los 400/403 cuyo código de error sea de limitación de ritmo (`SlowDown`, `Throttling`, …). La espera entre intentos empieza en 1 s y se duplica.

### Qué mide realmente `OVH_S3_TIMEOUT`

Es la opción `timeout` de Symfony HttpClient, que solo se reinicia con actividad de la **respuesta**. Enviar el cuerpo de la petición no la reinicia. En la práctica:

- En una subida es el tiempo máximo para enviar la petición entera y recibir el primer byte de la respuesta.
- Debe cubrir lo que tarda en subirse una parte de 64 MiB, o un fichero de hasta 100 MiB por `PutObject`. Con 600 s hacen falta ≈110 KB/s y ≈175 KB/s sostenidos.
- En una descarga, cada dato recibido sí reinicia el contador.
- `max_duration` no se fija.

Como cada intento tiene su propio plazo, una petición que siempre caduca puede tardar unas cuatro veces el valor configurado en fallar.

## Subida por partes

`OvhMediaStorage` recibe `multipartThreshold` (104 857 600) y `partSize` (67 108 864) como argumentos de constructor con valor por defecto (`:21-30`). No son variables de entorno; existen para que los tests usen tamaños pequeños.

`write()` (`:41-70`) usa la subida por partes solo si el tamaño es **estrictamente mayor** que el umbral. En otro caso hace un único `PutObject` con el stream como cuerpo, igual que antes.

```mermaid
sequenceDiagram
    participant W as write()
    participant S3 as OVH
    W->>S3: CreateMultipartUpload (Content-Type)
    S3-->>W: UploadId
    loop cada parte de 64 MiB
        W->>S3: UploadPart (PartNumber, UploadId)
        S3-->>W: ETag
    end
    W->>S3: CompleteMultipartUpload (partes y ETag)
    S3-->>W: ETag del objeto
    Note over W,S3: ante cualquier fallo tras crear la subida: AbortMultipartUpload
```

`putInParts()` (`:125-178`):

1. `createMultipartUpload` con el `ContentType`, que en S3 se fija al iniciar. Un `UploadId` nulo o vacío lanza `NotStoredMediaException` sin abortar (`:133-135`).
2. Por cada parte, `readPart()` (`:183-198`) acumula `fread` en un `string` hasta completar `partSize` o llegar al final; una cadena vacía termina el bucle. El `max(1, …)` es una exigencia de tipos de PHPStan.
3. `uploadPart` con ese `string` como `Body`. Un ETag nulo es un error (`:151-153`). El ETag se reenvía tal cual, con sus comillas.
4. `completeMultipartUpload(...)->getEtag()` (`:159-168`). Un ETag nulo o vacío es un error.

**No sustituyas `getEtag()` por `resolve()` en el paso 4.** S3 puede responder `200 OK` y devolver un `<Error>` en el cuerpo si el ensamblado falla; `resolve()` solo mira el código de estado y daría el fichero por guardado.

**No pases el stream del fichero como `Body` de `uploadPart`**: se leería hasta el final, no solo la parte. Con un `string`, además, cada parte se firma y se reintenta sin rebobinar nada. El coste es memoria: unos 64 MiB por subida en curso más el cálculo de la firma.

### Fallos

| Dónde falla | Aborta | Excepción |
|---|---|---|
| Abrir el fichero local | No | `NotStoredMediaException` sin causa |
| `PutObject` (≤ 100 MiB) | No aplica | `NotStoredMediaException` con la causa |
| `CreateMultipartUpload` | No | `NotStoredMediaException` con la causa |
| Respuesta sin `UploadId` | No | `NotStoredMediaException` sin causa |
| Lectura, una parte o el cierre | Sí | `NotStoredMediaException`; si la causa no lo era ya, va como `previous` |

El mensaje es `Unable to store media file at "<ruta>"`, salvo el fallo de lectura (`Unable to read the local file`). `abort()` (`:200-210`) traga las excepciones de async-aws para no tapar la causa original, y un abort fallido tampoco se registra en el log.

### Qué hace cada llamante ante el fallo

- **Biblioteca con fallback** (`MEDIA_STORAGE_FALLBACK_ENABLED=true`): `FallbackMediaStorage::write()` guarda en disco local y encola un `StorageSyncTask`.
- **Biblioteca sin fallback**: `RegisterTrait` convierte la excepción en el aviso `Error inesperado` de la pantalla de subida.
- **Copia del sistema**: un fichero fallido suma en «Con error» y no se guarda su fila, así que se reintenta en la pasada siguiente; con 20 fallos (`RunSystemBackupRequest`) deja de copiar ficheros. Si falla el volcado, la copia queda `Failed`.
- **Copia de la biblioteca**: publica `MediaBackupFailed` y el archivo sigue pendiente.

No hay reanudación: la siguiente vez el fichero empieza desde cero.

## Persistencia y migración

Ninguna.

## Configuración y operación

| Variable | Por defecto | Significado |
|---|---|---|
| `OVH_S3_TIMEOUT` | `600` en `.env` y en el constructor | Segundos por petición, con la semántica de arriba; mínimo 1 |

- La variable se lee con `%env(int:OVH_S3_TIMEOUT)%`. Debe existir en el entorno de cada despliegue: está en `.env`, y `.env.test` no cambia.
- **Subidas incompletas**: si el proceso muere a mitad (kill, falta de memoria) o el abort falla, quedan partes ocupando espacio en el bucket. Se limpian con una regla de ciclo de vida del bucket («abort incomplete multipart uploads») o desde el panel de OVH. No está automatizado.
- **Límite por fichero**: con partes de 64 MiB y el máximo de 10 000 partes de S3, unos 640 GB. El código no comprueba ese máximo de antemano.
- **Pendiente tras desplegar**: comprobar a mano que la copia del `.mdb` de 900 MB de dediez-erp termina en **Completada**. Confirmar también el ancho de banda de subida de ese servidor (`review.md`, Q1).
- Comandos que ejercitan la escritura: `make sf c="library:system-backup:run"`, `make sf c="library:backup:run"`, `make sf c="library:storage:sync"`.

## Cómo extenderlo

- **Cambiar umbral o tamaño de parte en una instancia**: añadir `$multipartThreshold` y `$partSize` a su definición en `services.yaml` de `Library`. S3 exige al menos 5 MiB en todas las partes menos la última; el constructor no lo valida. Al bajar el tamaño de parte baja el ancho de banda mínimo y el límite por fichero.
- **Otro contexto que use OVH**: inyectar `AsyncAws\S3\S3Client` y hereda tiempo y reintentos. Si sube ficheros grandes, tiene que usar `MediaStorage` o implementar su propia subida por partes.
- **Inyectar otro cliente HTTP** en la fábrica anula el tiempo configurado y los reintentos: quien lo inyecta debe ponerlos.

## Tests

- `OvhS3ClientFactoryTest`: configuración incompleta, `testInvalidTimeout` (0 y -1) y `testCreateWithoutHttpClient`, que comprueba por reflexión que el cliente es un `RetryableHttpClient`.
- `OvhMediaStorageTest`: `PutObject` en el umbral exacto, secuencia completa por partes, fallo de una parte, fallo del cierre con 500 y con `200` más `<Error>`, abort fallido y respuesta sin `UploadId`. Usa umbral 10 y parte 8 bytes sobre `MockHttpClient`, sin reintentos.

```bash
make test-unit options="--filter OvhMediaStorageTest"
make test-unit options="--filter OvhS3ClientFactoryTest"
```

No hay escenarios Behat: no cambia ninguna pantalla y el entorno de test no usa OVH.

Huecos de cobertura: el valor por defecto de 600 s y el número de reintentos no se verifican de forma directa, y nada se prueba contra OVH real.

## Desviaciones y deuda

Ver `## Implementación` en [`plan.md`](plan.md) y [`review.md`](review.md). No quedan hallazgos abiertos.

- Tiempo por defecto 600 s en lugar de 300 s, y no es un tiempo «sin actividad» al subir (M1, decisión del usuario). `plan.md` sigue diciendo lo anterior.
- El cierre usa `getEtag()` en lugar de `resolve()` (A1). `plan.md` sigue diciendo lo anterior.
- Aplazado: confirmar el ancho de banda de subida de dediez-erp (Q1).
- Fuera de alcance: subida por partes en Google Drive, reanudación entre pasadas, subida de partes en paralelo y limpieza automática de subidas incompletas.
