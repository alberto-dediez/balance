# Reintentar las subidas a OVH cortadas por «RequestTimeout» — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-04 · **Bounded Contexts:** `Shared` (cliente S3 de OVH), `Library` (`OvhMediaStorage`)

## Qué hace y por qué

OVH puede cerrar una subida con `HTTP 400`, `Code: RequestTimeout` cuando deja de recibir datos durante un rato. Es un error transitorio, pero `AwsRetryStrategy` de async-aws no lo reintenta. En una subida por partes, además, el primer fallo de una parte abortaba el fichero entero (caso de origen: un `.mdb` de unos 900 MB en la copia del sistema; ver «Objetivo» en `plan.md`).

La solución tiene dos niveles que se suman:

1. **HTTP** (`OvhRetryStrategy`): `RequestTimeout` y `RequestTimeoutException` pasan a ser reintentables en el cliente S3 de OVH.
2. **Parte** (`OvhMediaStorage::uploadPart()`): cada parte de una subida multipart se reenvía hasta 3 veces ante cualquier error del cliente S3 o una respuesta sin `ETag`.

No hay pantallas, configuración, variables de entorno, eventos ni migración nuevos. El puerto `MediaStorage` y los adaptadores `local`, `google_drive` e `InMemory` no cambian. Las decisiones están en la tabla «Decisiones tomadas» de `plan.md`.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Shared / Infraestructura | `src/Shared/Infrastructure/Storage/Ovh/OvhRetryStrategy.php` | `AwsRetryStrategy` más los códigos `RequestTimeout`/`RequestTimeoutException` en respuestas 400 | nuevo |
| Shared / Infraestructura | `src/Shared/Infrastructure/Storage/Ovh/OvhS3ClientFactory.php` | Monta el `RetryableHttpClient` con la nueva estrategia | modificado |
| Library / Infraestructura | `src/Library/Infrastructure/Storage/OvhMediaStorage.php` | Reintento por parte | modificado |
| Tests | `tests/Unit/Shared/Infrastructure/Storage/Ovh/OvhRetryStrategyTest.php` | Estrategia con un `S3Client` real sobre `MockHttpClient` | nuevo |
| Tests | `tests/Unit/Shared/Infrastructure/Storage/Ovh/OvhS3ClientFactoryTest.php` | Comprueba que la estrategia montada es `OvhRetryStrategy` | modificado |
| Tests | `tests/Unit/Library/Infrastructure/Storage/OvhMediaStorageTest.php` | Casos de reintento por parte | modificado |
| Documentación | `docs/copia-de-seguridad.md` | Nota «Subidas a OVH por partes» | modificado |
| Documentación | `.claude/ARCHITECTURE.md` | Filas de almacenamiento | modificado |

## Nivel HTTP: `OvhRetryStrategy`

`OvhS3ClientFactory::httpClient()` (`OvhS3ClientFactory.php:47-58`) crea:

```php
new RetryableHttpClient(
    HttpClient::create(['timeout' => $this->timeout]),
    new OvhRetryStrategy(OvhRetryStrategy::DEFAULT_RETRY_STATUS_CODES, 1000, 2.0, 0, 0.1, new XmlAwsErrorFactory()),
    3,
);
```

`shouldRetry()` (`OvhRetryStrategy.php:32-51`) decide en este orden:

1. Pregunta al padre. Si devuelve `true` (código HTTP reintentable, error de transporte o código de limitación en un 400/403) o `null` (400/403 sin cuerpo todavía), lo propaga tal cual (`:34-38`). El `null` es necesario: hace que `RetryableHttpClient` vuelva a llamar con el cuerpo.
2. Solo si el padre dice `false` y el estado es `400` con cuerpo, parsea el XML y devuelve `true` si el código está en `RETRYABLE_ERROR_CODES` (`:13`).
3. Un cuerpo que no se puede parsear (`UnparsableResponse`) no se reintenta (`:44-48`).

La clase guarda su propia referencia a la factoría de errores porque la del padre es privada.

Resultado: hasta **3 reintentos** (4 peticiones) por operación. La espera la calcula `GenericRetryStrategy::getDelay()`: 1, 2 y 4 s con un 10 % de variación; si la respuesta trae `Retry-After`, `RetryableHttpClient` usa ese valor.

Alcance: hay un único `AsyncAws\S3\S3Client` (`src/Shared/Infrastructure/Symfony/DependencyInjection/services.yaml`, servicio `lazy` creado por la factoría), así que la estrategia afecta a todo lo que lo use: biblioteca, copia de la biblioteca y copia del sistema, en `PutObject`, inicio, partes y cierre del multipart, lecturas y borrados.

**Límite:** el código de error viaja en el cuerpo XML. Una respuesta 400 sin cuerpo legible (como la de una petición `HEAD`, la que usa `OvhMediaStorage::exists()`) no se reconoce como `RequestTimeout` y no se reintenta por esta vía.

**Cuerpos en stream:** el `PutObject` de un fichero pequeño envía un recurso (`OvhMediaStorage.php:62-68`). En un reintento, el `ResourceStream` de async-aws vuelve a la posición 0 antes de leer, así que se reenvía completo (`testRetriesRequestTimeoutWithAStreamBody`). Esto depende de que no se active la opción `sendChunkedBody` del cliente S3, que hoy la factoría no establece; si se activa, hay que volver a comprobar que los reintentos siguen funcionando.

Si se inyecta un `HttpClientInterface` en la factoría, se devuelve **sin envolver** (`OvhS3ClientFactory.php:48-50`). Es lo que usan los tests de `OvhMediaStorage` para ver cada petición.

## Nivel parte: `OvhMediaStorage`

`write()` (`OvhMediaStorage.php:45-79`) sube en un solo `PutObject` los ficheros de hasta 100 MiB y usa `putInParts()` (`:117-171`) por encima, con partes de 64 MiB.

`uploadPart()` (`:173-206`):

- `max(1, $partAttempts)` intentos; por defecto 3 (`:23`, `:32`).
- Antes del intento `n > 1` espera `retryDelayMilliseconds × 2^(n−2)`: 1 s y 2 s (`:179-181`).
- Reintenta ante cualquier `AsyncAws\Core\Exception\Exception` (4xx, 5xx o red, también los no transitorios como un 403) y ante un `ETag` nulo o vacío.
- `getEtag()` se resuelve **dentro** del `try` (`:183-195`): el resultado de async-aws es perezoso y lanza al resolverse.
- Reenvía el mismo `$body` con el mismo `PartNumber`; S3 sustituye la parte, así que es idempotente.
- Agotados los intentos lanza `NotStoredMediaException('Unable to store media file at "…"')` con la última excepción como `previous`, o sin `previous` si el último intento acabó sin `ETag` (`:197-205`).

El `catch (\Throwable)` de `putInParts()` aborta la subida multipart y relanza (`:162-170`).

**No se reintentan en este nivel:** abrir o leer el fichero local, `createMultipartUpload`, `completeMultipartUpload`, `abortMultipartUpload` ni el `PutObject` de los ficheros pequeños. Las llamadas a OVH de esa lista solo tienen el reintento HTTP.

## Flujo de una parte

```mermaid
sequenceDiagram
    participant S as OvhMediaStorage
    participant H as RetryableHttpClient
    participant O as OVH
    S->>H: uploadPart(n)
    H->>O: PUT partNumber=n
    O-->>H: 400 RequestTimeout
    Note over H: OvhRetryStrategy = reintentar (hasta 3 veces)
    H->>O: PUT partNumber=n
    O-->>H: 200 + ETag
    H-->>S: ETag
    Note over S: si H se rinde: espera 1 s / 2 s y repite (3 intentos); después abort + NotStoredMediaException
```

En el peor caso una parte genera 3 × 4 = **12 peticiones** de 64 MiB, y cada petición está sujeta a `OVH_S3_TIMEOUT`.

## Qué pasa cuando se agotan los reintentos

Los consumidores no cambian:

| Consumidor | Efecto |
|---|---|
| `FallbackMediaStorage::write()` (`src/Library/Infrastructure/Storage/FallbackMediaStorage.php:42-56`) | Guarda en disco local y encola la sincronización; el reintento ocurre antes, así que el paso al respaldo puede tardar más |
| `RunSystemBackupService` (`src/Library/Application/SystemBackup/Run/RunSystemBackupService.php`) | Un fichero fallido suma en `filesFailed` y la pasada termina `CompletedWithErrors`; no se guarda su fila, así que se reintenta en la siguiente. Si falla la escritura del volcado, la pasada queda `Failed` (`:103-107`). Con 20 fallos deja de copiar ficheros |
| `RunMediaBackupService` (`src/Library/Application/Media/RunBackup/RunMediaBackupService.php`) | Registra el fallo y el archivo se reintenta en la siguiente pasada |

## Autorización y ámbito

No aplica: es infraestructura, sin `Authorizer`, rutas ni roles. Solo tiene efecto donde el driver es `ovh` (`MEDIA_STORAGE`, `MEDIA_BACKUP_STORAGE`, `SYSTEM_BACKUP_STORAGE`).

## Persistencia y migración

Ninguna.

## Configuración y operación

- Sin variables ni cambios en `services.yaml`: `partAttempts` y `retryDelayMilliseconds` son argumentos de constructor con valor por defecto.
- `OVH_S3_TIMEOUT` (600 s) sigue siendo el límite por petición.
- **Despliegue:** reiniciar los workers de Messenger para que las copias programadas carguen el código nuevo: `make sf c="messenger:stop-workers"` (el gestor de procesos debe volver a levantarlos).
- Los reintentos **no se registran en el log**: `OvhMediaStorage` no tiene logger y `RetryableHttpClient` se crea sin él. Solo se ve el error final.
- Una subida multipart interrumpida puede dejar restos en el bucket; ver la regla de ciclo de vida en `docs/copia-de-seguridad.md`.

## Cómo extenderlo

- **Otro código de error S3 transitorio en un 400:** añadirlo a `OvhRetryStrategy::RETRYABLE_ERROR_CODES` y un caso en `OvhRetryStrategyTest`. No pasarlo como `statusCodes` (`[400 => [...]]`): `GenericRetryStrategy` interpreta ese array como métodos HTTP.
- **Cambiar intentos o espera de las partes:** argumentos `$partAttempts` y `$retryDelayMilliseconds` en el servicio correspondiente (hay tres definiciones de `OvhMediaStorage` en `src/Library/Infrastructure/Symfony/DependencyInjection/services.yaml`: la clase, `library.media_storage.backup_ovh` y `library.system_backup_storage.ovh`).
- **Otro contexto que use OVH:** inyectar el `S3Client` compartido; hereda el reintento HTTP sin hacer nada.
- **Trampas:** en tests de `OvhMediaStorage` usar `retryDelayMilliseconds: 0`; para probar un fallo de parte sin reintentos, `partAttempts: 1`.

## Tests

- `OvhRetryStrategyTest`: `RequestTimeout`, `RequestTimeoutException`, cuerpo en stream completo en el reintento, `InvalidArgument` sin reintento, `400 Throttling`, `503 SlowDown`, `500` y abandono tras 4 peticiones.
- `OvhMediaStorageTest`: parte reintentada tras error o sin `ETag`, abandono tras 3 intentos (con y sin `previous`), inicio sin reintento, y los casos previos de cierre y abort.
- `OvhS3ClientFactoryTest`: estrategia montada.

```bash
make test-unit options="--filter 'OvhRetryStrategyTest|OvhMediaStorageTest|OvhS3ClientFactoryTest'"
```

No hay tests de aceptación: en `test` el almacén OVH se sustituye por `InMemoryMediaStorage`. Tampoco hay prueba contra OVH real ni de los dos niveles de reintento combinados.

## Desviaciones y deuda

- `testAbortFailureStillThrowsNotStoredMediaException` pasa `partAttempts: 1` (sección «Implementación» de `plan.md`).
- `testStillRetriesThrottling` usa `400 Throttling` en lugar del `503 SlowDown` del plan, que se conserva en `testStillRetriesSlowDownServiceUnavailable` (hallazgo B1 de `review.md`, corregido).
- `review.md` no tiene hallazgos abiertos.
