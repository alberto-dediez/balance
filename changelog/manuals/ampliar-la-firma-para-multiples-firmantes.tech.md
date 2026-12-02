# Solicitudes de firma con varios firmantes en línea y documento de evidencias — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-11-27 · **Bounded Contexts:** `Security` (más el menú y la tarea programada en `Shared`)
- **Revisión:** `review.md` (4 revisiones, sin hallazgos abiertos)

## Qué hace y por qué

`SignatureRequest` solo admite un firmante y añade sus evidencias como páginas al PDF. El flujo nuevo, `SignatureEnvelope`, pide la firma de un mismo PDF a entre 1 y 10 personas **en línea**: solo el firmante del turno tiene enlace activo y el siguiente se avisa cuando firma el anterior. El PDF se entrega sin modificar y las evidencias van en un PDF aparte (*documento de evidencias*), sellado con HMAC y, opcionalmente, con sellos de tiempo RFC 3161 de un tercero.

Es un agregado nuevo e independiente, con tablas, servicios, pantallas y enlaces públicos propios (decisión "Flujo aparte" de `plan.md`). La administración registra siempre con el flujo nuevo; las solicitudes antiguas quedan en "Solicitudes anteriores", sin alta, y sus enlaces públicos siguen funcionando.

Del dominio antiguo se reutilizan `Signer`, `Token`, `OtpChallenge`, `DocumentReference`, `NotificationChannel`, `SignatureTokenInvalidException`, `SmsChannelNotEnabledException` y `WhatsAppChannelNotEnabledException`.

Las correcciones de la revisión tocaron también el flujo antiguo, en contra de la restricción inicial del plan (ver *Desviaciones y deuda*).

## Mapa de piezas

Rutas relativas a la raíz del proyecto. "N" = nuevo, "M" = modificado, "E" = eliminado.

### Dominio

| Fichero | Rol | |
|---|---|---|
| `src/Security/Domain/Model/SignatureEnvelope/SignatureEnvelope.php` | Agregado | N |
| `…/SignatureEnvelope/EnvelopeSigner.php` | Entidad hija: turno, token, código, firma, sellos, texto sellado | N |
| `…/SignatureEnvelope/EnvelopeEvidence.php` | Entrada inmutable de la cronología | N |
| `…/SignatureEnvelope/{SignatureEnvelopeStatus,EnvelopeSignerStatus,EnvelopeEvidenceType}.php` | Enums | N |
| `…/SignatureEnvelope/{Seal,SigningContext,ContactMasker,EnvelopeVerification}.php` | Value objects y resultado de verificación | N |
| `…/SignatureEnvelope/SignatureEnvelope{Registered,SignerNotified,Viewed,OtpRequested,OtpFailed,OtpVerified,SignerSigned,Timestamped,TimestampFailed,Completed,Cancelled,Expired}.php` | Doce eventos | N |
| `…/SignatureEnvelope/{InvalidSigners,SignatureEnvelopeNotActive,SignerAlreadySigned,DocumentModified,TimestampUnavailable}Exception.php` | Excepciones | N |
| `…/SignatureEnvelope/{SignatureEnvelopeRepository,SignatureEnvelopeFilter,AuditTrailGenerator,EnvelopeFileStorage,TimestampAuthority}.php` | Puertos y filtro | N |
| `src/Security/Domain/Model/SignatureRequest/DocumentModifiedException.php` | Documento modificado en el flujo antiguo (409) | N |

### Aplicación

| Fichero | Rol | |
|---|---|---|
| `src/Security/Application/SignatureEnvelope/SignatureEnvelopeAuthorizer.php` | Autorización | N |
| `…/SignatureEnvelope/{Register,List,Cancel,Expire}/` | Casos de uso con usuario (`Register`, `Cancel` y `Expire` son `CommandHandler`) | N |
| `…/SignatureEnvelope/{View,SendOtp,VerifyOtp,Sign,Verify,Download}/` | Casos de uso públicos, sin usuario | N |
| `…/SignatureEnvelope/Assistant/ListSignatureEnvelopesTool.php` | Herramienta de lectura `list_signature_envelopes` | N |
| `src/Security/Application/Signature/OtpChannelResolver.php` | Canal efectivo del código y destino enmascarado; común a los dos flujos | N |
| `src/Security/Application/SignatureRequest/{SendOtp/SendOtpService,VerifyOtp/VerifyOtpService,Sign/SignDocumentService}.php` | Correcciones del flujo antiguo | M |

### Infraestructura

| Fichero | Rol | |
|---|---|---|
| `src/Security/Infrastructure/Persistence/Doctrine/Mapping/SignatureEnvelope.{SignatureEnvelope,EnvelopeSigner,EnvelopeEvidence}.orm.xml` | Mappings | N |
| `…/Persistence/Doctrine/Type/SignatureEnvelopeIdType.php` · `…/Doctrine/Repository/DoctrineSignatureEnvelopeRepository.php` · `…/InMemory/Repository/InMemorySignatureEnvelopeRepository.php` | Persistencia | N |
| `src/Security/Infrastructure/Pdf/TcpdfAuditTrailGenerator.php` | Documento de evidencias | N |
| `src/Security/Infrastructure/FileStorage/LocalEnvelopeFileStorage.php` | Ficheros en disco | N |
| `src/Security/Infrastructure/Timestamp/{Rfc3161TimestampAuthority,InMemoryTimestampAuthority}.php` | Sellado de tiempo | N |
| `src/Security/Infrastructure/Notification/SignatureEnvelopeNotifier.php` | Enlaces y códigos por email, SMS o WhatsApp | N |
| `src/Security/Infrastructure/Symfony/Form/{RegisterSignatureEnvelopeType,EnvelopeSignerType,ListSignatureEnvelopesType}.php` · `Form/Type/SignatureEnvelopeStatusType.php` | Formularios | N |
| `src/Security/Infrastructure/UI/Web/Admin/SignatureEnvelope/` | Ocho controladores y un trait | N |
| `src/Security/Infrastructure/UI/Web/Public/SignatureEnvelope/` | Siete controladores públicos | N |
| `src/Security/Infrastructure/UI/Web/Public/SignatureRequest/SignDocumentController.php` | Pantalla de documento modificado en el flujo antiguo | M |
| `src/Security/Infrastructure/UI/Web/Admin/SignatureRequest/RegisterController.php` · `Infrastructure/Symfony/Form/RegisterSignatureRequestType.php` · `templates/security/admin/signature-requests/register.html.twig` | Alta antigua | E |
| `src/Security/Infrastructure/Symfony/DependencyInjection/services.yaml` | Alias, argumentos, limitador | M |

### Interfaz, `Shared` y configuración

| Fichero | Rol | |
|---|---|---|
| `templates/security/admin/signature-envelopes/` | `list`, `register`, `show`, `_signer_row`, `_status_badge`, `_signer_status_badge` | N |
| `templates/security/public/signing/` | `view`, `otp`, `success`, `already-signed`, `invalid`, `document-modified`, `documents`, `verify`, `completed.email` | N |
| `templates/security/admin/events/detail/security.signatureEnvelope*.html.twig` | Doce frases del histórico | N |
| `templates/security/translations/{signatureEnvelopeStatus,envelopeSignerStatus,envelopeEvidenceType,signatureEnvelopeSigners}.html.twig` | Claves de traducción | N |
| `templates/components/List/Action/Cancel.html.twig` | Acción de fila "Cancelar" con token `cancel` | N |
| `assets/controllers/form_collection_controller.js` | Filas añadibles de firmantes | N |
| `assets/styles/components/_signing-viewer.scss` (+ `app.scss`) | Visor del PDF | N / M |
| `templates/security/admin/signature-requests/list.html.twig` · `templates/security/public/sign/otp.html.twig` | "Anteriores" sin alta; WhatsApp como teléfono | M |
| `src/Shared/Infrastructure/UI/Web/Navigation/NodeLister.php` | "Firma de documentos" apunta a `admin_signature_envelopes` | M |
| `src/Shared/Application/CommandBus/CommandSchedule.php` | Caducidad diaria | M |
| `config/packages/doctrine.yaml` · `config/packages/csrf.yaml` · `.env` | Tipo, token `cancel`, variables TSA | M |
| `migrations/Version20261127121529.php` | Tres tablas | N |

## Modelo de dominio

### Agregado y entidades

- **`SignatureEnvelope`** (`AggregateRoot`): `documentToSign` y `auditTrail` (`DocumentReference`), `auditTrailSeal`, `auditTrailTimestampSha256`, `status`, `accountId`, `requestedBy`, `otpRequired`, `signers`, `evidences`, `registeredAt`, `expiresAt`, `completedAt`, `cancelledAt`, `cancelledBy`. Constantes `MAX_SIGNERS = 10` y `EXPIRATION_TIME = '+14 DAYS'`.
- **`EnvelopeSigner`**: `position` 1..N, `signer`, `status`, `tokenHash`, `otpChallenge`, `notifiedAt` / `viewedAt` / `signedAt`, `signedIp` / `signedUserAgent` / `signedAcceptLanguage`, `acceptanceTextSha256`, `seal`, `timestampSha256`, `downloadTokenHash`.
- **`EnvelopeEvidence`**: `signerPosition` (nullable), `type`, `occurredAt`, `ip`, `userAgent`, `detail` (recortado a 255).

`detail` según el tipo (métodos `apply*`, `SignatureEnvelope.php:551-702`): nombre del documento (registro), `Canal: destino enmascarado` (enlace y código), intentos restantes (código incorrecto), sello (firma), SHA-256 del `.tsr` (sello de tiempo), motivo (fallo de sellado), SHA-256 del documento de evidencias (completada), id de usuario (cancelación).

### Estados

```mermaid
stateDiagram-v2
    [*] --> Pending
    Pending --> Viewed: abre el primer firmante
    Pending --> PartiallySigned: firma
    Viewed --> PartiallySigned: firma
    PartiallySigned --> PartiallySigned: firma intermedia
    PartiallySigned --> Signed: complete()
    Pending --> Cancelled
    Viewed --> Cancelled
    PartiallySigned --> Cancelled
    Pending --> Expired
    Viewed --> Expired
    PartiallySigned --> Expired
```

La última firma deja la solicitud en `PartiallySigned`; `Signed` solo lo fija `applySignatureEnvelopeCompleted` (`SignatureEnvelope.php:671`). Firmante: `Waiting → Pending → Viewed → Signed`. Cancelar o expirar no cambia el estado de los firmantes.

### Invariantes

| Regla | Dónde |
|---|---|
| Entre 1 y 10 firmantes; contacto no repetido (email en canal Email, teléfono en SMS / WhatsApp, sin distinguir mayúsculas) | `register()`, `SignatureEnvelope.php:281-311` → `InvalidSignersException` |
| Los comandos por token exigen: token conocido, firmante no firmado, solicitud activa y turno actual | `activeSigner()`, `SignatureEnvelope.php:709-730` |
| La caducidad (`expiresAt < NOW`) la comprueban los servicios públicos y `StreamDocumentController`, no el agregado | `View`, `SendOtp`, `VerifyOtp`, `Sign` |
| Firmar quedando turnos sin `$nextToken` es un error de programación (`\LogicException`) | `sign()`, `:422` |
| `complete()` exige todas las firmas, estado `PartiallySigned` y un token de descarga por firmante | `:491-502` |
| Solo se cancela una solicitud activa | `cancel()`, `:522` |
| `expire()` no hace nada sobre una solicitud no activa | `:537` |
| La cronología solo crece; no hay borrado de solicitudes (el repositorio no tiene `remove`) | puerto y `addEvidence()` |

### Sellos

- `Seal::of()` es HMAC-SHA256 con clave HKDF (`envelope-seal`) derivada de `SIGNATURE_HMAC_SECRET`.
- Texto sellado de la firma `n` (`EnvelopeSigner::buildSealPayload()`, `EnvelopeSigner.php:32-58`), campos unidos con `|`: `id | n | sha256 documento | nombre | email | teléfono | signedAt UTC (ATOM) | ip | userAgent | acceptLanguage | sha256 texto aceptado | sello n-1`. Los nulos van vacíos.
- `SigningContext` recorta IP (45), navegador (512) e idioma (255) a la longitud de columna para que el sello recalculado coincida tras persistir.
- `verifySeals()` (`SignatureEnvelope.php:244`) arrastra la invalidez: un sello roto invalida los siguientes.
- Sello del documento de evidencias: `id | sha256 documento | sha256 evidencias | sello del último firmante` (`:268`).
- Huella enviada a la autoridad de sellado: SHA-256 del texto sellado (firmas) y SHA-256 del fichero (evidencias).

### Eventos y datos que no se persisten

Todos extienden `App\Security\Domain\DomainEvent`. Viajan solo en memoria, fuera del `payload()`: el `Token` en claro de `SignerNotified`, el `OtpChallenge` y el destino real de `OtpRequested`, y los destinatarios con su token de descarga (y `documentFilename`) de `Completed`. Un evento reconstruido desde el registro no permite reenviar nada.

## Flujo de una operación

### Alta

`GET|POST /{_locale}/admin/signatures/register` → `RegisterController` (`#[IsGranted('ROLE_ADMIN')]` + `Action::Register`) → el controlador sube el PDF con `FileUploader`, toma la cuenta de `LoggedAccount` y llama a `RegisterSignatureEnvelopeService`: autoriza (`:42`), comprueba que los canales estén habilitados, genera el `Token` del primer turno, `DocumentReference::fromPath()`, `register()` y `add()`. `register()` publica `Registered` y `SignerNotified` de la posición 1. `InvalidSignersException` se traduce y se coloca en el campo `signers`.

`RegisterSignatureEnvelopeType` valida el fichero (`NotNull`, `File(mimeTypes: ['application/pdf'])`), limita la colección con `Count(1..10)` y reindexa las filas con un `CallbackTransformer` (las borradas en el navegador dejan huecos). `EnvelopeSignerType` valida canal ↔ email / teléfono en `POST_SUBMIT`; el campo `phone` solo existe con SMS o WhatsApp habilitados.

### Firma pública

```mermaid
sequenceDiagram
    participant F as Firmante
    participant V as ViewController
    participant O as OtpController
    participant S as SignController
    participant SV as SignSignatureEnvelopeService
    F->>V: GET /signing/{token}
    V->>V: sin marca en sesión: SendEnvelopeOtpService
    V-->>F: redirección a /signing/{token}/otp
    F->>O: POST código
    O-->>F: marca de sesión y redirección
    F->>V: GET /signing/{token}
    V-->>F: visor + aceptación (recordView)
    F->>S: POST /signing/{token}
    S->>SV: comprueba hash, sign(), sello de tiempo, complete()
    SV-->>S: add()
    S-->>F: success.html.twig
```

1. **`ViewController`** (`:46-57`): si la sesión no tiene `signing_otp_verified_<sha256(token)>`, llama a `SendEnvelopeOtpService`. Con `alreadyVerified` (firmante ya firmado u `otpRequired = false`) marca la sesión; si no, redirige al código. Después `ViewSignatureEnvelopeService` registra la vista (una evidencia por apertura) o devuelve `alreadySigned`.
2. **`SendEnvelopeOtpService`**: genera código nuevo solo si no hay uno vigente (inexistente, caducado, bloqueado o **ya verificado**, `:50-54`). La verificación vale únicamente para la sesión que la hizo.
3. **`VerifyEnvelopeOtpService`** → `verifyOtp()`: `OtpVerified` u `OtpFailed`. `OtpChallenge`: 6 dígitos, 15 minutos, 3 intentos.
4. **`StreamDocumentController`**: exige la marca de sesión, resuelve el token contra el repositorio y sirve `documentToSign.path` con `no-store` y `no-referrer`. No registra vista.
5. **`SignController`**: marca de sesión, CSRF `signing_<token>` y `SignSignatureEnvelopeService`:
   - firmante firmado → `SignerAlreadySignedException` (redirige a la vista); no activa, caducada o fuera de turno → `SignatureTokenInvalidException` (404);
   - SHA-256 del fichero distinto → `DocumentModifiedException` (409, `document-modified.html.twig`);
   - `sign()` con el token del siguiente turno, que renueva `expiresAt`;
   - si la autoridad está habilitada, sello de tiempo de la firma;
   - si `allSigned()`: genera el documento de evidencias, un token de descarga por firmante, `complete()` y sello de tiempo del documento (`:86-110`).

Un `TimestampUnavailableException` se convierte en `recordTimestampFailure()` y la firma sigue. No hay reintento.

El documento de evidencias se genera **antes** de `complete()`: su cronología llega hasta la última firma (y su sello de tiempo) y no incluye "Solicitud completada" ni el sello de tiempo del propio documento.

### Notificaciones

`SignatureEnvelopeNotifier` (suscriptor síncrono; en web los eventos se liberan en `KernelResponseListener`, después del `flush`):

| Evento | Canal | Contenido |
|---|---|---|
| `SignerNotified` | el declarado del firmante, en su idioma | `public_signing_view`; plantilla `@security/public/sign/request.email.html.twig` |
| `Completed` | el declarado de cada firmante, en su idioma | `public_signing_documents`; `@security/public/signing/completed.email.html.twig` |
| `OtpRequested` | el **efectivo** (`OtpChannelResolver`) | código; `@security/public/sign/otp-email.html.twig` |

Canal efectivo: SMS y WhatsApp se respetan; un firmante de canal Email **con teléfono** recibe el código por SMS si está habilitado, si no por WhatsApp si está habilitado, y si no por email. No hay avisos al solicitante, ni de cancelación, caducidad o firma ajena.

### Verificación y descargas

- `VerifySignatureEnvelopeService` devuelve `EnvelopeVerification`: documento íntegro, sello de cada firma, documento de evidencias (`null` si no está `Signed`; fichero + hash + sello) y cada `.tsr` (`null` sin sello; `true` solo si el fichero existe, su SHA-256 coincide y contiene los bytes de la huella). No valida la firma criptográfica de la autoridad. `isValid()` ignora la ausencia de sellos de tiempo.
- La usan `ShowController` y la ruta pública `GET /{_locale}/signing/verify/{signatureEnvelopeId}` (`VerifyController`, sin limitador).
- `GetSignedDocumentsService` autentica por token de descarga y exige `Signed`. No pide código ni registra evidencias; el enlace no caduca.

### Rutas

Administración (prefijo `%app.admin_prefix%/{_locale}`):

| Ruta (nombre) | Control |
|---|---|
| `/admin/signatures` (`admin_signature_envelopes`) | servicio, `Action::List` |
| `/admin/signatures/register` (`…_register`) | `ROLE_ADMIN` + `Action::Register` |
| `/admin/signatures/{id}` (`…_show`) | `Action::View` |
| `…/{id}/history` (`…_history`) | `Action::History` |
| `…/{id}/document` (`…_document`) | `Action::View` |
| `…/{id}/audit-trail`, `?timestamp=1` (`…_audit_trail`) | `Action::View`; 404 si no está `Signed` o sin sello |
| `…/{id}/signers/{position}/timestamp` (`…_signature_timestamp`) | `Action::View`; 404 sin sello |
| `…/{id}/cancel` (`…_cancel`), GET con `#[CsrfProtected('cancel')]` | servicio, `Action::Remove` |

Públicas (importación `security-public-sign`; `PUBLIC_ACCESS` por la regla `^%app.admin_prefix%/[a-z]{2}/sign` de `config/packages/security.yaml`):

| Ruta (nombre) | Limitador |
|---|---|
| GET `/signing/{token}` (`public_signing_view`) | sí |
| GET / POST `/signing/{token}/otp` (`public_signing_otp`, `…_post`) | sí |
| GET `/signing/{token}/document` (`public_signing_document`) | sí |
| POST `/signing/{token}` (`public_signing_sign`) | sí |
| GET `/signing/verify/{signatureEnvelopeId}` (`public_signing_verify`) | no |
| GET `/signing/documents/{token}` (`public_signing_documents`) | sí |
| GET `/signing/documents/{token}/{file}` (`…_download`), `file` = `document`, `evidence`, `timestamp`, `timestamp-<n>` | sí |

El limitador es `limiter.signature_token` por IP (10 peticiones por minuto, `config/packages/rate_limiter.yaml`); cada petición, incluida cada descarga, consume una.

No hay API ni comandos de consola propios.

## Autorización y ámbito

`SignatureEnvelopeAuthorizer` usa `userHasRole()` y `currentAccountId()`.

| Acción | Regla |
|---|---|
| `List`, `View` | `Admin` o `SuperAdmin` |
| `Register` | lo anterior o usuario con cuenta actual |
| `Edit` | nunca |
| `Remove` (cancelar) | solicitud cancelable **y** (solicitante o administrador) |
| `History` | la de `AbstractAuthorizer` (administrador) |

- En la interfaz solo registran administradores (`IsGranted` en el controlador y menú solo en `toAdmins()`). La regla amplia de `Register` sirve a quien invoque el servicio desde otro contexto.
- Suplantando una cuenta, los roles efectivos son `Owner` y `User`: desaparece la entrada de menú y `List`, `View` e `History` se deniegan.
- La cuenta de la solicitud es la de quien la registra; no se elige en el formulario. El listado no se limita por cuenta (`SignatureEnvelopeFilter::$accountId` solo lo usa la herramienta del asistente).
- `ListSignatureEnvelopesTool` está disponible para quien puede listar.
- Sin feature flag.

## Persistencia y migración

Migración: `migrations/Version20261127121529.php` (generada con Doctrine; la revisión la dio por coherente con los mappings). `migration.sql` de esta carpeta es el borrador previo, con nombres de índice provisionales: la referencia es la migración. Solo crea tablas; no hay backfill ni cambios en `signature_requests`. Aplicar con `make migrate`.

| Tabla | Claves e índices |
|---|---|
| `signature_envelopes` (embebidos `doc_*`, `audit_trail_*`) | `idx_signature_envelope_status_expires (status, expires_at)`, `idx_signature_envelope_account (account_id)` |
| `signature_envelope_signers` (embebidos `signer_*`, `otp_*`) | únicos `(envelope_id, position)`, `token_hash`, `download_token_hash`; FK `ON DELETE CASCADE` |
| `signature_envelope_evidences` | `(envelope_id, occurred_at)`; FK `ON DELETE CASCADE` |

Un embebido con todas las columnas a `NULL` puede hidratarse como objeto vacío: preguntar por `status`, `isSigned()` o `isOtpVerified()`, no por nulidad.

Ficheros en disco: el PDF original lo guarda `FileUploader`; el resto en `<app.uploads_dir>/signature-envelopes/<id>/` (`audit-trail.pdf`, `signature-<n>.tsr`, `audit-trail.tsr`). La verificación depende de ellos: deben entrar en las copias del servidor y ser compartidos si hay varios nodos web.

## Configuración y operación

| Variable | Efecto |
|---|---|
| `SIGNATURE_TSA_URL` | Vacía (por defecto): no se sella ni se avisa de nada. Con valor: sello por firma y del documento de evidencias (`N + 1`) |
| `SIGNATURE_TSA_USERNAME`, `SIGNATURE_TSA_PASSWORD` | Autenticación básica, solo si hay usuario |
| `SIGNATURE_HMAC_SECRET` (existente) | Tokens, códigos y sellos. Rotarlo invalida enlaces y verificaciones |
| `SIGNATURE_SMS_ENABLED`, `SIGNATURE_WHATSAPP_ENABLED` (existentes) | Canales ofrecidos y canal efectivo del código |

- `Rfc3161TimestampAuthority` compone a mano la petición DER (`:84`), con `certReq`, nonce y 10 s de tiempo máximo; exige HTTP 200, `application/timestamp-reply`, estado 0 o 1 y que la respuesta contenga la huella. Cada firma hace una llamada síncrona; la última, dos. Solo cubre URL abierta o autenticación básica.
- Validación externa de un sello: `openssl ts -verify -digest <huella> -in <fichero.tsr> -CAfile <certificado de la autoridad>`. El documento de evidencias publica la huella sellada de cada firma, los campos que la componen y estas instrucciones.
- Tarea programada `security:expire-signature-envelopes`, diaria a las 02:10 UTC, `DeferredCommand` de prioridad `LOW`. Requiere el cron `make sf c="app:schedule:run <username>"` (usuario `Admin` o `SuperAdmin`) y un worker de la cola baja (`make queues-low`). Hasta que corre, un enlace vencido ya se rechaza aunque el estado siga activo.
- El documento de evidencias se escribe en el idioma por defecto (`LocaleGetter::default()`), con fechas UTC.
- Estilos: `make develop` tras desplegar `_signing-viewer.scss`.

## Cómo extenderlo

- **Nuevo evento o evidencia:** 1) clase en el dominio con `payload()` / `rebuildFromPayload()`; 2) comando y `apply*` en el agregado, que llama a `addEvidence()`; 3) caso en `EnvelopeEvidenceType` y su clave en `templates/security/translations/envelopeEvidenceType.html.twig`; 4) plantilla `security.<eventName>.html.twig` y alta en `HistoryController::allowedEventNames()`; 5) `make translation`.
- **Añadir un dato a la firma:** tocarlo en `buildSealPayload()`, en `sign()`, en el `apply`, en el mapping, en `TcpdfAuditTrailGenerator` (detalle del firmante y texto del pie) y en la migración. Cambiar la composición invalida los sellos ya emitidos: hace falta versionarla.
- **Otra autoridad de sellado u otra autenticación:** implementar `TimestampAuthority` y cambiar el alias en `services.yaml`.
- **Otro almacén de ficheros:** implementar `EnvelopeFileStorage`. `VerifySignatureEnvelopeService` y los controladores leen rutas locales (`hash_file`, `BinaryFileResponse`), así que un almacén remoto exige cambiar también el puerto.
- **Pedir firmas desde otro contexto:** invocar `RegisterSignatureEnvelopeService`, nunca instanciar el agregado; suscribirse a `SignatureEnvelopeCompleted`, `…Expired` o `…Cancelled`.

### Trampas conocidas

Comportamientos del código actual que no recoge `review.md`:

- **Reenviar el código.** Con un código vigente, `SendEnvelopeOtpService` no genera ni envía nada (`:50-59`), pero `OtpController.php:69-85` muestra "Se ha enviado un nuevo código.". El flujo antiguo marca igual `resent`.
- **Bloqueo.** La pantalla dice "El enlace ha quedado bloqueado", pero al volver a abrir el enlace se genera un código nuevo (`isLocked()` en `:53`). El límite real es de 3 intentos por código más el limitador por IP.
- **"UTC" en la verificación pública.** `templates/security/public/signing/verify.html.twig:44` añade " UTC" a una fecha que `RequestTimezoneSetter` convierte a la zona de la cookie `timezone`. El mismo patrón está en `templates/security/public/sign/verify.html.twig:35`.
- **"Firma válida" sin firmas.** `isValid()` solo mide integridad: una solicitud pendiente, cancelada o expirada con el documento intacto se muestra válida, junto a "Este documento aún no ha sido firmado por todas las partes.". La caja de resultado pública solo explica los fallos de documento y de evidencias; los de sellos se ven en la tabla.
- **Errores de contacto del firmante.** `EnvelopeSignerType.php:68,74` crea `FormError` con claves del dominio `validators` sin traducir, y el tema de formulario pinta `error.message` tal cual (comprobado en las plantillas, no en pantalla).
- **Limitador y descargas.** Con muchos firmantes y sellos de tiempo, descargar todos los ficheros supera las 10 peticiones por minuto.
- **Asistente.** La etiqueta, los textos y el enlace de `ListSignatureEnvelopesTool` no están en `templates/security/translations/assistant.html.twig` ni en los catálogos.
- **Concurrencia.** Sin bloqueo optimista: dos envíos simultáneos de la misma firma no están protegidos entre peticiones.

## Tests

| Ámbito | Ficheros |
|---|---|
| Dominio y repositorio | `tests/Unit/Security/Domain/Model/SignatureEnvelope/` (`SignatureEnvelopeTest`, `…TimestampTest`, `…OtpTest`, `…SealTest`, `…EventsPayloadTest`, `SealTest`, `ContactMaskerTest`, repositorio; `SignatureEnvelopeMother`, `SpyAuditTrailGenerator`) |
| Aplicación | `tests/Unit/Security/Application/SignatureEnvelope/`, `tests/Unit/Security/Application/Signature/OtpChannelResolverTest.php` |
| Infraestructura | `DoctrineSignatureEnvelopeRepositoryTest`, `TcpdfAuditTrailGeneratorTest`, `LocalEnvelopeFileStorageTest`, `Rfc3161TimestampAuthorityTest`, `SignatureEnvelopeNotifierTest` |
| Aceptación | `tests/Acceptance/Security/signature-envelope-{list,register,show,cancel,download,history,signing,otp,documents,verify}.feature` |

```
make test-unit options="--filter SignatureEnvelope"
make test-acceptance options="tests/Acceptance/Security/signature-envelope-signing.feature"
make test-parallel
```

El filtro no alcanza a `OtpChannelResolverTest`, `TcpdfAuditTrailGeneratorTest`, `LocalEnvelopeFileStorageTest` ni `Rfc3161TimestampAuthorityTest`.

- En test la autoridad es `InMemoryTimestampAuthority`, deshabilitada. El paso `completed signature envelope … and signature timestamps exists` sella con ella sin habilitar el servicio.
- Los eventos publicados en los `Given` no llegan al registro: el escenario del histórico firma antes por HTTP.
- `.env.test` activa SMS y WhatsApp, pero no están en `TEST_CONT` (ver `CLAUDE.md`).
- Huecos: no hay escenario que complete desde el navegador una solicitud de varios firmantes hasta la entrega, ni prueba contra una autoridad de sellado real.

## Desviaciones y deuda

De `plan.md`, sección `## Implementación`:

- `TcpdfAuditTrailGenerator` inyecta `UrlGeneratorInterface` y no `LocaleGetter`; `VerifySignatureEnvelopeService` recibe `EnvelopeFileStorage`; `StreamDocumentController` resuelve el token contra el repositorio.
- Añadidos: `buildSealPayload()` estático, `hasDownloadTokenHash()`, `InvalidSignersException::parameters()`, recorte en `SigningContext`, transformador de la colección, target `removeButton`.
- La deuda que declara sobre `style=` en el visor, el canal WhatsApp y el error 500 por documento modificado quedó corregida en la revisión (B5, B2, B1). Sigue la del `catch (\Exception)` de `RegisterTrait`; según `review.md`, no se alcanza desde el formulario.

De `review.md` (decisiones del usuario posteriores al plan, que dejan desfasado `plan.md`):

- **M1:** un código ya verificado no da acceso a otra sesión, en los dos flujos.
- **B7:** el flujo antiguo lanza `DocumentModifiedException` y usa el canal efectivo.
- **M2:** descarga de cada `.tsr` de firma y, en el documento de evidencias, email, teléfono, navegador, idioma, hash del texto aceptado y huella sellada.
- **B3, B4, B9:** validación del PDF y tests añadidos.
- **B6 (descartado):** se conservan las traducciones nuevas de `validators`.
- **B8 (aceptado):** `OtpChannelResolver` depende de `ContactMasker`, del dominio del flujo nuevo, así que el flujo antiguo depende indirectamente de él.

Fuera de alcance (ver `plan.md`): firma en paralelo, rechazo, cambio de firmantes, reenvíos y recordatorios, PAdES, validación criptográfica del sello de tiempo, reintentos de sellado y migración de las solicitudes antiguas.
